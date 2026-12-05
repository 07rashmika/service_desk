<?php

namespace Tests\Feature\Api;

use App\Enums\TicketState;
use App\Models\Project;
use App\Models\Ticket;
use App\Models\TicketPriority;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesTicketUsers;
use Tests\TestCase;

class ApiWorkflowTest extends TestCase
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

    public function test_a_project_leader_can_work_a_ticket_from_open_to_resolved(): void
    {
        $requester = $this->employee();
        $ticket = Ticket::factory()->for($this->project)->for($requester, 'creator')->inState(TicketState::Open, $this->technician)->create();
        Sanctum::actingAs($this->technician);

        $this->postJson(route('api.v1.tickets.start', $ticket))->assertOk()->assertJsonPath('data.status.slug', 'in_progress');
        $this->postJson(route('api.v1.tickets.ask', $ticket), ['question' => 'Can you send a screenshot?'])
            ->assertOk()
            ->assertJsonPath('data.status.slug', 'waiting_for_user')
            ->assertJsonPath('data.sla.paused', true);
        $this->postJson(route('api.v1.tickets.resolve', $ticket), ['solution' => 'Reinstalled the Wi-Fi driver.'])
            ->assertOk()
            ->assertJsonPath('data.status.slug', 'resolved')
            ->assertJsonPath('data.solution', 'Reinstalled the Wi-Fi driver.');

        Sanctum::actingAs($requester);
        $this->postJson(route('api.v1.tickets.close', $ticket))->assertOk()->assertJsonPath('data.status.slug', 'closed');
    }

    public function test_requesters_can_reopen_a_resolved_ticket_with_a_reason(): void
    {
        $requester = $this->employee();
        $ticket = Ticket::factory()->for($this->project)->for($requester, 'creator')->inState(TicketState::Resolved, $this->technician)->create();
        Sanctum::actingAs($requester);

        $this->postJson(route('api.v1.tickets.reopen', $ticket), [])->assertJsonValidationErrors('reason');
        $this->postJson(route('api.v1.tickets.reopen', $ticket), ['reason' => 'Broken again'])
            ->assertOk()
            ->assertJsonPath('data.status.slug', 'in_progress');
    }

    public function test_another_project_leader_cannot_act_on_another_projects_ticket(): void
    {
        $otherProject = Project::factory()->create();
        $ticket = Ticket::factory()->for($otherProject)->inState(TicketState::Open)->create();
        Sanctum::actingAs($this->technician);

        $this->postJson(route('api.v1.tickets.start', $ticket))->assertForbidden();
        $this->patchJson(route('api.v1.tickets.triage', $ticket), [
            'category_id' => $ticket->category_id,
            'priority_id' => TicketPriority::factory()->create()->id,
        ])->assertForbidden();
    }

    public function test_triage_updates_priority(): void
    {
        $ticket = Ticket::factory()->for($this->project)->inState(TicketState::Open, $this->technician)->create();
        $critical = TicketPriority::factory()->create(['name' => 'Critical']);
        Sanctum::actingAs($this->technician);

        $this->patchJson(route('api.v1.tickets.triage', $ticket), ['category_id' => $ticket->category_id, 'priority_id' => $critical->id])
            ->assertOk()
            ->assertJsonPath('data.priority.name', 'Critical');
    }

    public function test_employees_cannot_use_staff_workflow_actions(): void
    {
        $employee = $this->employee();
        $ticket = Ticket::factory()->for($this->project)->for($employee, 'creator')->create();
        Sanctum::actingAs($employee);

        $this->postJson(route('api.v1.tickets.start', $ticket))->assertForbidden();
        $this->postJson(route('api.v1.tickets.resolve', $ticket), ['solution' => 'Fixed it myself somehow.'])->assertForbidden();
        $this->patchJson(route('api.v1.tickets.triage', $ticket), ['category_id' => 1, 'priority_id' => 1])->assertForbidden();
    }
}
