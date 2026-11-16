<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class OwnerRecoveryNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $url, public bool $activation = false)
    {
        $this->onQueue('owner-portal')->afterCommit();
    }

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject($this->activation ? 'Activate your Diamond Land owner account' : 'Reset your Diamond Land password')->greeting('Hello, unit owner')->line($this->activation ? 'Management has invited you to your owner portal.' : 'We received a password reset request for your owner account.')->action($this->activation ? 'Activate account' : 'Reset password', $this->url)->line('This link can be used once. If you did not expect this message, contact management.');
    }
}
