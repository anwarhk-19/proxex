<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;

class ResetPassword extends PasswordLinkNotification
{
    public function toMail(object $notifiable): MailMessage
    {
        /** @var User $notifiable */
        return (new MailMessage)
            ->subject('Reset your password')
            ->line('Use this button to choose a new password for your '.config('app.name').' account.')
            ->action('Reset password', route('password.reset', ['token' => $this->token, 'email' => $notifiable->email]))
            ->line('The link works for '.config('auth.passwords.users.expire').' minutes.')
            ->line('If you did not ask for this, ignore this email. Your password stays the same.');
    }
}
