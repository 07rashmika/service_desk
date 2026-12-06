<?php

namespace App\Notifications\Tickets;

use App\Enums\NotificationPreference;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Sent to a project's leader when a new ticket is submitted in their project.
 */
class TicketRoutedToLeader extends TicketNotification
{
    protected function preference(): ?NotificationPreference
    {
        return NotificationPreference::Assignments;
    }

    public function message(User $notifiable): string
    {
        $this->ticket->loadMissing(['creator', 'project']);

        return "{$this->ticket->creator->name} submitted {$this->ticket->reference} in {$this->ticket->project->name}: {$this->ticket->title}";
    }

    protected function icon(): string
    {
        return 'inbox';
    }

    protected function color(): string
    {
        return 'violet';
    }

    protected function withMailDetails(MailMessage $mail, User $notifiable): MailMessage
    {
        $this->ticket->loadMissing(['project', 'priority']);

        return $mail
            ->line("Project: {$this->ticket->project->name}")
            ->line("Priority: {$this->ticket->priority->name}. Due by {$this->ticket->due_at?->format('M j, g:i A')}.");
    }
}
