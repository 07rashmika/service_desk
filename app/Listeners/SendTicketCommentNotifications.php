<?php

namespace App\Listeners;

use App\Events\TicketCommentAdded;
use App\Models\User;
use App\Notifications\Tickets\TicketReplyAdded;

class SendTicketCommentNotifications
{
    /**
     * Replies go to the other side of the conversation: the requester and the
     * project's leader, never the author. Internal notes only go to the leader.
     */
    public function handle(TicketCommentAdded $event): void
    {
        $comment = $event->comment->loadMissing(['user', 'ticket.creator', 'ticket.assignee', 'ticket.project.leader']);
        $ticket = $comment->ticket;

        $recipients = collect([
            $comment->is_internal ? null : $ticket->creator,
            $ticket->assignee ?? $ticket->project?->leader,
        ])
            ->filter()
            ->reject(fn (User $user): bool => $user->id === $comment->user_id)
            ->unique('id');

        foreach ($recipients as $recipient) {
            $recipient->notify(new TicketReplyAdded($comment));
        }
    }
}
