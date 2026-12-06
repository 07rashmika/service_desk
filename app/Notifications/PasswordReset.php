<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

class PasswordReset extends ResetPassword
{
    public function toMail($notifiable): MailMessage
    {
        $url = $this->resetUrl($notifiable);

        if (app()->isLocal()) {
            error_log('[Local] Password reset link for '.$notifiable->getEmailForPasswordReset().': '.$url);
        }

        return parent::toMail($notifiable);
    }
}
