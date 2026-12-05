<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Enums\TicketState;
use App\Models\Project;
use App\Models\Ticket;
use App\Models\User;

class TicketPolicy
{
    /**
     * Whether the user can see a list of their own tickets.
     */
    public function viewAny(User $user): bool
    {
        return $user->can(PermissionName::ViewOwnTickets);
    }

    /**
     * Admins see all tickets; project leaders see tickets of projects they lead;
     * customers see only tickets they reported.
     */
    public function view(User $user, Ticket $ticket): bool
    {
        if ($user->hasRole(RoleName::Admin)) {
            return true;
        }

        if ($user->can(PermissionName::ViewAllTickets) && $this->leadsTicketProject($user, $ticket)) {
            return true;
        }

        return $ticket->created_by === $user->id && $user->can(PermissionName::ViewOwnTickets);
    }

    public function create(User $user): bool
    {
        return $user->can(PermissionName::CreateTickets);
    }

    /**
     * A customer may only create a ticket in a project they belong to.
     */
    public function createForProject(User $user, Project $project): bool
    {
        return $this->create($user) && $project->hasCustomer($user);
    }

    /**
     * IT staff can log a ticket for another person, e.g. after a phone call or walk-in.
     */
    public function createOnBehalf(User $user): bool
    {
        return $this->create($user) && $user->can(PermissionName::ViewAllTickets);
    }

    /**
     * Replies are allowed until the ticket is closed.
     */
    public function comment(User $user, Ticket $ticket): bool
    {
        return $this->view($user, $ticket)
            && $user->can(PermissionName::AddComments)
            && $ticket->state() !== TicketState::Closed;
    }

    /**
     * Whether the user can see internal notes.
     */
    public function viewInternalNotes(User $user, Ticket $ticket): bool
    {
        return $user->can(PermissionName::AddInternalNotes) && $this->view($user, $ticket);
    }

    /**
     * The requester confirms a resolved ticket is fixed.
     */
    public function close(User $user, Ticket $ticket): bool
    {
        return $this->isRequesterOfResolvedTicket($user, $ticket);
    }

    /**
     * The requester says a resolved ticket isn't actually fixed.
     */
    public function reopen(User $user, Ticket $ticket): bool
    {
        return $this->isRequesterOfResolvedTicket($user, $ticket);
    }

    protected function isRequesterOfResolvedTicket(User $user, Ticket $ticket): bool
    {
        return $ticket->created_by === $user->id && $ticket->state() === TicketState::Resolved;
    }

    /**
     * Whether the user can open the support ticket queue.
     * Non-admin project leaders only see tickets in projects they lead.
     */
    public function viewQueue(User $user): bool
    {
        return $user->can(PermissionName::ViewAllTickets);
    }

    /**
     * Starting work, or pausing to ask the requester something, is up to the project's leader.
     */
    public function changeStatus(User $user, Ticket $ticket, TicketState $to): bool
    {
        return $this->leadsTicketProject($user, $ticket)
            && $ticket->assigned_to === $user->id
            && $user->can(PermissionName::ChangeTicketStatus)
            && $ticket->state()->canTransitionTo($to);
    }

    /**
     * The project's leader resolves the ticket with a solution.
     */
    public function resolve(User $user, Ticket $ticket): bool
    {
        return $this->leadsTicketProject($user, $ticket)
            && $ticket->assigned_to === $user->id
            && $user->can(PermissionName::ResolveTickets)
            && $ticket->state()->canTransitionTo(TicketState::Resolved);
    }

    /**
     * The project's leader or an admin can correct the category or priority while active.
     */
    public function triage(User $user, Ticket $ticket): bool
    {
        return ($user->hasRole(RoleName::Admin) || $this->leadsTicketProject($user, $ticket))
            && $user->can(PermissionName::ChangeTicketStatus)
            && $ticket->isActive();
    }

    /**
     * Internal notes can be added by the project's leader or an admin until the ticket is closed.
     */
    public function addInternalNote(User $user, Ticket $ticket): bool
    {
        return $this->viewInternalNotes($user, $ticket) && $ticket->state() !== TicketState::Closed;
    }

    protected function leadsTicketProject(User $user, Ticket $ticket): bool
    {
        if ($ticket->relationLoaded('project')) {
            return $ticket->project?->project_leader_id === $user->id;
        }

        return Project::query()
            ->whereKey($ticket->project_id)
            ->where('project_leader_id', $user->id)
            ->exists();
    }
}
