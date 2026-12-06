<?php

namespace Tests\Feature\Tickets;

use App\Enums\TicketState;
use App\Models\Project;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\TicketPriority;
use App\Notifications\Tickets\TicketRoutedToLeader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesTicketUsers;
use Tests\TestCase;

class ProjectRoutingTest extends TestCase
{
    use CreatesTicketUsers, RefreshDatabase;

    protected TicketCategory $category;

    protected TicketPriority $priority;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->setUpTicketReferenceData();

        $this->category = TicketCategory::factory()->create();
        $this->priority = TicketPriority::factory()->create();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function ticketPayload(array $overrides = []): array
    {
        return [
            'title' => 'Cannot access staging environment',
            'description' => 'Getting a 502 bad gateway error since the deployment this morning.',
            'category_id' => $this->category->id,
            'priority_id' => $this->priority->id,
            ...$overrides,
        ];
    }

    public function test_customer_with_no_projects_is_blocked_from_creating_tickets(): void
    {
        $customer = $this->employee();

        $this->actingAs($customer)
            ->get(route('tickets.create'))
            ->assertOk()
            ->assertSee('No project assigned')
            ->assertSee('contact a system administrator');

        $this->actingAs($customer)
            ->post(route('tickets.store'), $this->ticketPayload())
            ->assertSessionHasErrors('project_id');

        $this->assertSame(0, Ticket::query()->count());
    }

    public function test_customer_with_one_project_skips_selector_and_routes_directly_to_leader(): void
    {
        Notification::fake();

        $leader = $this->supportAgent();
        $customer = $this->employee();
        $project = Project::factory()->ledBy($leader)->create(['name' => 'Single Project']);
        $project->customers()->attach($customer->id);

        $this->actingAs($customer)
            ->get(route('tickets.create'))
            ->assertOk()
            ->assertDontSee('name="project_id"', false)
            ->assertDontSee('x-bind:disabled', false)
            ->assertDontSee('@js(', false);

        $this->actingAs($customer)
            ->post(route('tickets.store'), $this->ticketPayload())
            ->assertRedirect();

        $ticket = Ticket::sole();
        $this->assertSame($project->id, $ticket->project_id);
        $this->assertSame($leader->id, $ticket->assigned_to);
        $this->assertSame(TicketState::Open, $ticket->state());

        Notification::assertSentTo($leader, TicketRoutedToLeader::class);
    }

    public function test_customer_with_multiple_projects_must_choose_a_project(): void
    {
        $leaderA = $this->supportAgent();
        $leaderB = $this->supportAgent();
        $customer = $this->employee();

        $projectA = Project::factory()->ledBy($leaderA)->create(['name' => 'Portal Alpha']);
        $projectB = Project::factory()->ledBy($leaderB)->create(['name' => 'Mobile Beta']);
        $unrelated = Project::factory()->create(['name' => 'Secret Gamma']);

        $projectA->customers()->attach($customer->id);
        $projectB->customers()->attach($customer->id);

        $this->actingAs($customer)
            ->get(route('tickets.create'))
            ->assertOk()
            ->assertSee('name="project_id"', false)
            ->assertSee('Portal Alpha')
            ->assertSee('Mobile Beta')
            ->assertDontSee('Secret Gamma');

        $this->actingAs($customer)
            ->post(route('tickets.store'), $this->ticketPayload())
            ->assertSessionHasErrors('project_id');

        $this->actingAs($customer)
            ->post(route('tickets.store'), $this->ticketPayload(['project_id' => $projectB->id]))
            ->assertRedirect();

        $ticket = Ticket::sole();
        $this->assertSame($projectB->id, $ticket->project_id);
        $this->assertSame($leaderB->id, $ticket->assigned_to);
    }

    public function test_customer_cannot_create_a_ticket_for_a_project_they_do_not_belong_to(): void
    {
        $customer = $this->employee();
        $ownProject = Project::factory()->create();
        $otherProject = Project::factory()->create();
        $ownProject->customers()->attach($customer->id);

        $this->actingAs($customer)
            ->post(route('tickets.store'), $this->ticketPayload(['project_id' => $otherProject->id]))
            ->assertSessionHasErrors('project_id');

        Sanctum::actingAs($customer);
        $this->postJson(route('api.v1.tickets.store'), $this->ticketPayload(['project_id' => $otherProject->id]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('project_id');

        $this->assertSame(0, Ticket::query()->count());
    }

    public function test_project_leaders_only_see_and_act_on_tickets_in_projects_they_lead(): void
    {
        $leaderA = $this->supportAgent();
        $leaderB = $this->supportAgent();
        $customer = $this->employee();

        $projectA = Project::factory()->ledBy($leaderA)->create(['name' => 'Project A']);
        $projectB = Project::factory()->ledBy($leaderB)->create(['name' => 'Project B']);

        $ticketA = Ticket::factory()->for($projectA)->for($customer, 'creator')->create(['title' => 'Ticket in Project A']);
        $ticketB = Ticket::factory()->for($projectB)->for($customer, 'creator')->create(['title' => 'Ticket in Project B']);

        // Leader A sees Ticket A on queue & dashboard, never Ticket B.
        $this->actingAs($leaderA)
            ->get(route('support.tickets.index'))
            ->assertOk()
            ->assertSee('Ticket in Project A')
            ->assertDontSee('Ticket in Project B');

        $this->actingAs($leaderA)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Project A')
            ->assertDontSee('Project B');

        // Leader A can open and start work directly from Open on Ticket A.
        $this->actingAs($leaderA)->get(route('support.tickets.show', $ticketA))->assertOk()->assertSee('Start progress');
        $this->actingAs($leaderA)->post(route('support.tickets.start', $ticketA))->assertRedirect();
        $this->assertSame(TicketState::InProgress, $ticketA->fresh()->state());

        // Leader A is forbidden from viewing, commenting, triaging, or resolving Ticket B.
        $this->actingAs($leaderA)->get(route('support.tickets.show', $ticketB))->assertForbidden();
        $this->actingAs($leaderA)->get(route('tickets.show', $ticketB))->assertForbidden();
        $this->actingAs($leaderA)->post(route('tickets.comments.store', $ticketB), ['body' => 'Trying to reply'])->assertForbidden();
        $this->actingAs($leaderA)->post(route('support.tickets.start', $ticketB))->assertForbidden();
        $this->actingAs($leaderA)->patch(route('support.tickets.triage', $ticketB), ['category_id' => $this->category->id, 'priority_id' => $this->priority->id])->assertForbidden();

        // API enforces the same scoping.
        Sanctum::actingAs($leaderA);
        $this->getJson(route('api.v1.tickets.index', ['scope' => 'all']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $ticketA->id);
        $this->getJson(route('api.v1.tickets.show', $ticketB))->assertForbidden();
    }

    public function test_admins_can_view_tickets_across_all_projects(): void
    {
        $admin = $this->admin();
        $projectA = Project::factory()->create(['name' => 'Project A']);
        $projectB = Project::factory()->create(['name' => 'Project B']);

        $ticketA = Ticket::factory()->for($projectA)->create(['title' => 'Alpha Ticket']);
        $ticketB = Ticket::factory()->for($projectB)->create(['title' => 'Beta Ticket']);

        $this->actingAs($admin)
            ->get(route('support.tickets.index'))
            ->assertOk()
            ->assertSee('Alpha Ticket')
            ->assertSee('Beta Ticket');

        $this->actingAs($admin)->get(route('support.tickets.show', $ticketA))->assertOk();
        $this->actingAs($admin)->get(route('support.tickets.show', $ticketB))->assertOk();
    }

    public function test_customers_only_see_their_own_tickets_within_a_shared_project(): void
    {
        $customerOne = $this->employee();
        $customerTwo = $this->employee();
        $project = Project::factory()->create();
        $project->customers()->attach([$customerOne->id, $customerTwo->id]);

        $ticketOne = Ticket::factory()->for($project)->for($customerOne, 'creator')->create(['title' => 'Customer One Ticket']);
        $ticketTwo = Ticket::factory()->for($project)->for($customerTwo, 'creator')->create(['title' => 'Customer Two Ticket']);

        $this->actingAs($customerOne)
            ->get(route('tickets.index'))
            ->assertOk()
            ->assertSee('Customer One Ticket')
            ->assertDontSee('Customer Two Ticket');

        $this->actingAs($customerOne)->get(route('tickets.show', $ticketTwo))->assertForbidden();
        $this->actingAs($customerOne)->post(route('tickets.comments.store', $ticketTwo), ['body' => 'Hello'])->assertForbidden();
    }
}
