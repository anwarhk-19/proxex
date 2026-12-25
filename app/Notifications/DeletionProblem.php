<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Counts only. Which shop and order it concerns is on the page, behind a sign-in. */
class DeletionProblem extends Notification
{
    public function __construct(public int $files, public bool $queueIsStalled) {}

    /** @return list<string> */
    public function via(): array
    {
        return ['mail'];
    }

    public function toMail(): MailMessage
    {
        $mail = (new MailMessage)->error()->subject('Customer documents are not being deleted properly');

        if ($this->files > 0) {
            $mail->line($this->files === 1
                ? 'One customer document should have been deleted and is still on the server.'
                : "{$this->files} customer documents should have been deleted and are still on the server.")
                ->line('Nobody can open them, and deletion is still being retried.');
        }

        if ($this->queueIsStalled) {
            $mail->line('The queue worker missed deletions, so the scheduler is doing them a few minutes late. Check that the worker is running.');
        }

        return $mail->action('See what is wrong', route('admin.deletions.index'))
            ->line('You get this email every hour until it is solved.');
    }
}
