<?php

namespace Tests\Feature\Admin;

use App\Enums\TicketState;
use App\Models\Project;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesTicketUsers;
use Tests\TestCase;

class ProjectsTest extends TestCase
{
    use CreatesTicketUsers, RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->setUpTicketReferenceData();
        $this->admin = $this->admin();
    }

    public function test_only_admins_can_manage_projects(): void
    {
        $leader = $this->supportAgent();
        $customer = $this->employee();
        $project = Project::factory()->ledBy($leader)->create();

        foreach ([$customer, $leader] as $user) {
            $this->actingAs($user)->get(route('admin.projects.index'))->assertForbidden();
            $this->actingAs($user)->get(route('admin.projects.create'))->assertForbidden();
            $this->actingAs($user)->post(route('admin.projects.store'), [])->assertForbidden();
            $this->actingAs($user)->get(route('admin.projects.edit', $project))->assertForbidden();
            $this->actingAs($user)->put(route('admin.projects.update', $project), [])->assertForbidden();
            $this->actingAs($user)->delete(route('admin.projects.destroy', $project))->assertForbidden();
        }
    }

    public function test_admins_can_create_a_project_with_a_leader_and_customers(): void
    {
        $leader = $this->supportAgent();
        $customerA = $this->employee();
        $customerB = $this->employee();

        $this->actingAs($this->admin)
            ->post(route('admin.projects.store'), [
                'name' => 'Customer Portal',
                'description' => 'Self-service customer portal.',
                'project_leader_id' => $leader->id,
                'customers' => [$customerA->id, $customerB->id],
            ])
            ->assertRedirect(route('admin.projects.index'))
            ->assertSessionHas('success');

        $project = Project::query()->where('name', 'Customer Portal')->sole();
        $this->assertTrue($project->leader->is($leader));
        $this->assertEqualsCanonicalizing([$customerA->id, $customerB->id], $project->customers()->pluck('users.id')->all());
    }

    public function test_project_requires_a_name_leader_and_at_least_one_customer(): void
    {
        $customer = $this->employee();
        $leader = $this->supportAgent();

        $this->actingAs($this->admin)
            ->post(route('admin.projects.store'), [])
            ->assertSessionHasErrors(['name', 'project_leader_id', 'customers']);

        $this->actingAs($this->admin)
            ->post(route('admin.projects.store'), [
                'name' => 'Invalid Leader Project',
                'project_leader_id' => $customer->id,
                'customers' => [$leader->id],
            ])
            ->assertSessionHasErrors(['project_leader_id', 'customers.0']);

        $this->assertSame(0, Project::query()->count());
    }

    public function test_admins_can_edit_a_project_and_reassigning_leader_updates_active_tickets(): void
    {
        $leaderA = $this->supportAgent();
        $leaderB = $this->supportAgent();
        $customerA = $this->employee();
        $customerB = $this->employee();

        $project = Project::factory()->ledBy($leaderA)->create(['name' => 'Alpha']);
        $project->customers()->attach($customerA->id);

        $activeTicket = Ticket::factory()->for($project)->for($customerA, 'creator')->inState(TicketState::Open, $leaderA)->create();
        $resolvedTicket = Ticket::factory()->for($project)->for($customerA, 'creator')->inState(TicketState::Resolved, $leaderA)->create();

        // Removing all customers is rejected.
        $this->actingAs($this->admin)
            ->put(route('admin.projects.update', $project), [
                'name' => 'Alpha Updated',
                'project_leader_id' => $leaderB->id,
                'customers' => [],
            ])
            ->assertSessionHasErrors('customers');

        $this->actingAs($this->admin)
            ->put(route('admin.projects.update', $project), [
                'name' => 'Alpha Updated',
                'description' => 'Updated scope',
                'project_leader_id' => $leaderB->id,
                'customers' => [$customerB->id],
            ])
            ->assertRedirect(route('admin.projects.index'))
            ->assertSessionHas('success');

        $project->refresh();
        $this->assertSame('Alpha Updated', $project->name);
        $this->assertTrue($project->leader->is($leaderB));
        $this->assertSame([$customerB->id], $project->customers()->pluck('users.id')->all());
        $this->assertSame($leaderB->id, $activeTicket->fresh()->assigned_to);
        $this->assertSame($leaderA->id, $resolvedTicket->fresh()->assigned_to);
    }

    public function test_a_customer_can_join_multiple_projects_and_a_leader_can_lead_multiple_projects(): void
    {
        $leader = $this->supportAgent();
        $customer = $this->employee();

        $projectOne = Project::factory()->ledBy($leader)->create();
        $projectTwo = Project::factory()->ledBy($leader)->create();
        $projectOne->customers()->attach($customer->id);
        $projectTwo->customers()->attach($customer->id);

        $this->assertSame(2, $leader->ledProjects()->count());
        $this->assertSame(2, $customer->projects()->count());
    }

    public function test_projects_with_tickets_cannot_be_deleted_but_empty_projects_can(): void
    {
        $emptyProject = Project::factory()->create();
        $busyProject = Project::factory()->create();
        Ticket::factory()->for($busyProject)->create();

        $this->actingAs($this->admin)
            ->delete(route('admin.projects.destroy', $busyProject))
            ->assertSessionHas('error');
        $this->assertDatabaseHas('projects', ['id' => $busyProject->id]);

        $this->actingAs($this->admin)
            ->delete(route('admin.projects.destroy', $emptyProject))
            ->assertRedirect(route('admin.projects.index'))
            ->assertSessionHas('success');
        $this->assertDatabaseMissing('projects', ['id' => $emptyProject->id]);
    }
}
