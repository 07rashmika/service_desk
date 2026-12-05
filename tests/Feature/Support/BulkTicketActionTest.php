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

class BulkTicketActionTest extends TestCase
{
    use CreatesTicketUsers, RefreshDatabase;

    protected User $technician;

    protected Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpTicketReferenceData();
        $this->technician = $this->supportAgent();
        $this->project = Project::factory()->ledBy($this->technician)->create();
    }

    public function test_project_leaders_can_change_the_priority_of_several_tickets_in_their_projects_and_skip_others(): void
    {
        $high = TicketPriority::factory()->create();
        $tickets = Ticket::factory()->for($this->project)->count(2)->create();
        $otherProjectTicket = Ticket::factory()->create();

        $this->actingAs($this->technician)
            ->post(route('support.tickets.bulk'), [
                'action' => 'priority',
                'priority_id' => $high->id,
                'tickets' => [...$tickets->pluck('id'), $otherProjectTicket->id],
            ])
            ->assertSessionHas('success', 'Updated the priority of 2 tickets. 1 skipped because it wasn\'t eligible.');

        $this->assertSame(2, Ticket::where('priority_id', $high->id)->count());
        $this->assertNotSame($high->id, $otherProjectTicket->fresh()->priority_id);
    }

    public function test_a_selection_and_a_priority_are_required(): void
    {
        $this->actingAs($this->technician)
            ->post(route('support.tickets.bulk'), ['action' => 'priority', 'tickets' => []])
            ->assertSessionHasErrors(['tickets', 'priority_id']);
    }

    public function test_employees_cannot_use_bulk_actions(): void
    {
        $ticket = Ticket::factory()->for($this->project)->create();

        $this->actingAs($this->employee())
            ->post(route('support.tickets.bulk'), ['action' => 'priority', 'priority_id' => TicketPriority::factory()->create()->id, 'tickets' => [$ticket->id]])
            ->assertForbidden();
    }

    public function test_closed_tickets_are_skipped_by_bulk_priority_updates(): void
    {
        $high = TicketPriority::factory()->create();
        $closed = Ticket::factory()->for($this->project)->inState(TicketState::Closed, $this->technician)->create();

        $this->actingAs($this->technician)
            ->post(route('support.tickets.bulk'), [
                'action' => 'priority',
                'priority_id' => $high->id,
                'tickets' => [$closed->id],
            ])
            ->assertSessionHas('error');
    }
}
