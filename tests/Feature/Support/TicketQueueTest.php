<?php

namespace Tests\Feature\Support;

use App\Enums\TicketState;
use App\Models\Project;
use App\Models\Ticket;
use App\Models\TicketPriority;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesTicketUsers;
use Tests\TestCase;

class TicketQueueTest extends TestCase
{
    use CreatesTicketUsers, RefreshDatabase;

    protected User $technician;

    protected Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->setUpTicketReferenceData();
        $this->technician = $this->supportAgent();
        $this->project = Project::factory()->ledBy($this->technician)->create(['name' => 'Alpha Portal']);
    }

    public function test_the_queue_shows_every_active_ticket_in_the_leaders_projects_by_default(): void
    {
        $otherProject = Project::factory()->create(['name' => 'Other Project']);

        Ticket::factory()->for($this->project)->create(['title' => 'Open printer problem']);
        Ticket::factory()->for($this->project)->inState(TicketState::InProgress, $this->technician)->create(['title' => 'Fixing the VPN']);
        Ticket::factory()->for($this->project)->inState(TicketState::Closed, $this->technician)->create(['title' => 'Old closed ticket']);
        Ticket::factory()->for($otherProject)->create(['title' => 'Someone elses project ticket']);

        $this->actingAs($this->technician)
            ->get(route('support.tickets.index'))
            ->assertOk()
            ->assertSee('Open printer problem')
            ->assertSee('Fixing the VPN')
            ->assertDontSee('Old closed ticket')
            ->assertDontSee('Someone elses project ticket');
    }

    public function test_tabs_split_the_queue(): void
    {
        Ticket::factory()->for($this->project)->inState(TicketState::InProgress, $this->technician)->create(['title' => 'Mine in progress']);
        Ticket::factory()->for($this->project)->inState(TicketState::Resolved, $this->technician)->create(['title' => 'Already resolved']);
        Ticket::factory()->for($this->project)->inState(TicketState::Closed, $this->technician)->create(['title' => 'Already closed']);

        $this->actingAs($this->technician)->get(route('support.tickets.index', ['tab' => 'open']))
            ->assertSee('Mine in progress')->assertDontSee('Already resolved');

        $this->actingAs($this->technician)->get(route('support.tickets.index', ['tab' => 'resolved']))
            ->assertSee('Already resolved')->assertDontSee('Mine in progress');

        $this->actingAs($this->technician)->get(route('support.tickets.index', ['tab' => 'closed']))
            ->assertSee('Already closed')->assertDontSee('Mine in progress');
    }

    public function test_the_overdue_tab_leaves_out_tickets_waiting_on_the_requester(): void
    {
        Ticket::factory()->for($this->project)->inState(TicketState::InProgress, $this->technician)->create(['title' => 'Late and still being worked on', 'due_at' => now()->subHour()]);
        Ticket::factory()->for($this->project)->inState(TicketState::WaitingForUser, $this->technician)->create(['title' => 'Late but paused', 'due_at' => now()->subHour()]);
        Ticket::factory()->for($this->project)->inState(TicketState::InProgress, $this->technician)->create(['title' => 'Still on time', 'due_at' => now()->addHour()]);

        $this->actingAs($this->technician)
            ->get(route('support.tickets.index', ['tab' => 'overdue']))
            ->assertSee('Late and still being worked on')
            ->assertDontSee('Late but paused')
            ->assertDontSee('Still on time');
    }

    public function test_the_queue_can_be_filtered_by_project_and_priority(): void
    {
        $secondProject = Project::factory()->ledBy($this->technician)->create(['name' => 'Beta App']);
        $critical = TicketPriority::factory()->create(['name' => 'Critical']);

        Ticket::factory()->for($this->project)->inState(TicketState::Open, $this->technician)->for($critical, 'priority')->create(['title' => 'Critical in Alpha']);
        Ticket::factory()->for($this->project)->inState(TicketState::Open, $this->technician)->create(['title' => 'Routine in Alpha']);
        Ticket::factory()->for($secondProject)->inState(TicketState::Open, $this->technician)->for($critical, 'priority')->create(['title' => 'Critical in Beta']);

        $this->actingAs($this->technician)
            ->get(route('support.tickets.index', ['project' => $this->project->id, 'priority' => $critical->id]))
            ->assertSee('Critical in Alpha')
            ->assertDontSee('Routine in Alpha')
            ->assertDontSee('Critical in Beta');
    }

    public function test_the_queue_is_sorted_by_the_most_urgent_deadline_first(): void
    {
        Ticket::factory()->for($this->project)->create(['title' => 'Due tomorrow', 'due_at' => now()->addDay()]);
        Ticket::factory()->for($this->project)->create(['title' => 'Due in an hour', 'due_at' => now()->addHour()]);

        $this->actingAs($this->technician)
            ->get(route('support.tickets.index'))
            ->assertSeeInOrder(['Due in an hour', 'Due tomorrow']);
    }

    public function test_the_global_search_finds_tickets_in_any_state(): void
    {
        $closed = Ticket::factory()->for($this->project)->inState(TicketState::Closed, $this->technician)->create(['title' => 'Projector bulb replaced last month']);

        $this->actingAs($this->technician)
            ->get(route('support.tickets.index', ['tab' => 'all', 'search' => $closed->reference]))
            ->assertSee('Projector bulb replaced last month');
    }

    public function test_employees_cannot_open_the_queue(): void
    {
        $this->actingAs($this->employee())
            ->get(route('support.tickets.index'))
            ->assertForbidden();
    }
}
