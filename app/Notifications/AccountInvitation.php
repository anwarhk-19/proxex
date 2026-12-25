<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;

class AccountInvitation extends PasswordLinkNotification
{
    public function __construct(string $token, private readonly string $shopName)
    {
        parent::__construct($token);
    }

    public function toMail(object $notifiable): MailMessage
    {
        /** @var User $notifiable */
        return (new MailMessage)
            ->subject("Join {$this->shopName} on ".config('app.name'))
            ->line("{$this->shopName} has created an account for you. Choose a password to start using it.")
            ->action('Set your password', route('invitation.show', ['token' => $this->token, 'email' => $notifiable->email]))
            ->line('The link works for '.intdiv((int) config('auth.passwords.invitations.expire'), 60).' hours.')
            ->line('If you were not expecting this, ignore this email.');
    }
}
