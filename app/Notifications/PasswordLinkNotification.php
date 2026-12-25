<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Queued, so response time does not reveal whether an address has an account.
 * Encrypted, so the link's token is not readable in Redis or failed_jobs.
 */
abstract class PasswordLinkNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    // Not readonly: the queue restores this from a subclass, which PHP 8.3 forbids for readonly properties.
    public function __construct(protected string $token) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    abstract public function toMail(object $notifiable): MailMessage;
}
