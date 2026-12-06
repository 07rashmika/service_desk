<?php

namespace App\Listeners;

use App\Events\TicketCreated;
use App\Notifications\Tickets\TicketLoggedForYou;
use App\Notifications\Tickets\TicketRoutedToLeader;

class SendTicketCreatedNotifications
{
    /**
     * Notify the project's leader about the new ticket, and let the requester know
     * if staff logged it on their behalf.
     */
    public function handle(TicketCreated $event): void
    {
        $ticket = $event->ticket->loadMissing(['project.leader', 'creator', 'loggedBy', 'priority']);

        if ($ticket->logged_by !== null) {
            $ticket->creator->notify(new TicketLoggedForYou($ticket));
        }

        $leader = $ticket->project->leader;
        $actorId = $ticket->logged_by ?? $ticket->created_by;

        if ($leader && $leader->id !== $actorId) {
            $leader->notify(new TicketRoutedToLeader($ticket));
        }
    }
}
