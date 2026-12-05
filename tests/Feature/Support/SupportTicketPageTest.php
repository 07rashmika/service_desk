<?php

namespace Tests\Feature\Support;

use App\Enums\RoleName;
use App\Enums\TicketState;
use App\Models\Project;
use App\Models\Ticket;
use App\Models\TicketAttachment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesTicketUsers;
use Tests\TestCase;

class SupportTicketPageTest extends TestCase
{
    use CreatesTicketUsers, RefreshDatabase;

    protected User $technician;

    protected Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->setUpTicketReferenceData();
        Storage::fake('local');
        $this->technician = $this->supportAgent();
        $this->project = Project::factory()->ledBy($this->technician)->create(['name' => 'Support Portal']);
    }

    public function test_open_tickets_offer_start_progress_to_the_project_leader(): void
    {
        $ticket = Ticket::factory()->for($this->project)->inState(TicketState::Open, $this->technician)->create();

        $this->actingAs($this->technician)
            ->get(route('support.tickets.show', $ticket))
            ->assertOk()
            ->assertSee('Support Portal')
            ->assertSee('Start progress')
            ->assertDontSee('Take ticket')
            ->assertDontSee('Mark as resolved');
    }

    public function test_the_assigned_project_leader_sees_the_next_workflow_steps(): void
    {
        $ticket = Ticket::factory()->for($this->project)->inState(TicketState::InProgress, $this->technician)->create(['resolved_at' => null]);

        $this->actingAs($this->technician)
            ->get(route('support.tickets.show', $ticket))
            ->assertSee('Ask requester')
            ->assertSee('Mark as resolved')
            ->assertDontSee('Start progress');
    }

    public function test_admins_see_which_project_leader_is_leading_the_ticket(): void
    {
        $colleague = User::factory()->withRole(RoleName::ProjectLeader)->create(['name' => 'Elena Rostova']);
        $project = Project::factory()->ledBy($colleague)->create();
        $ticket = Ticket::factory()->for($project)->inState(TicketState::InProgress, $colleague)->create();

        $this->actingAs($this->admin())
            ->get(route('support.tickets.show', $ticket))
            ->assertOk()
            ->assertSee('Elena Rostova is leading this ticket.')
            ->assertDontSee('Mark as resolved');
    }

    public function test_the_page_shows_the_requesters_contact_details(): void
    {
        $requester = $this->employee();
        $requester->update(['phone' => '+94 77 123 4567']);
        $ticket = Ticket::factory()->for($this->project)->for($requester, 'creator')->create();

        $this->actingAs($this->technician)
            ->get(route('support.tickets.show', $ticket))
            ->assertSee($requester->email)
            ->assertSee('+94 77 123 4567');
    }

    public function test_project_leaders_can_view_ticket_images_and_resources_on_first_open(): void
    {
        $requester = $this->employee();
        $ticket = Ticket::factory()->for($this->project)->for($requester, 'creator')->create();
        $image = TicketAttachment::factory()->for($ticket)->create([
            'user_id' => $requester->id,
            'original_name' => 'error-screen.png',
        ]);
        $document = TicketAttachment::factory()->for($ticket)->create([
            'user_id' => $requester->id,
            'original_name' => 'setup-guide.pdf',
            'mime_type' => 'application/pdf',
            'path' => 'attachments/setup-guide.pdf',
        ]);

        Storage::disk('local')->put($image->path, 'fake image contents');
        Storage::disk('local')->put($document->path, 'fake pdf contents');

        $this->actingAs($this->technician)
            ->get(route('support.tickets.show', $ticket))
            ->assertOk()
            ->assertSee('Attachments')
            ->assertSee('error-screen.png')
            ->assertSee(route('attachments.show', [$image, 'inline' => 1]), false)
            ->assertSee('setup-guide.pdf')
            ->assertSee(route('attachments.show', $document), false);

        $this->actingAs($this->technician)
            ->get(route('attachments.show', [$image, 'inline' => 1]))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');

        $this->actingAs($this->technician)
            ->get(route('attachments.show', $document))
            ->assertOk()
            ->assertDownload('setup-guide.pdf');
    }

    public function test_employees_cannot_open_the_support_view(): void
    {
        $employee = $this->employee();
        $ticket = Ticket::factory()->for($this->project)->for($employee, 'creator')->create();

        $this->actingAs($employee)
            ->get(route('support.tickets.show', $ticket))
            ->assertForbidden();
    }
}
