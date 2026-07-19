<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CustomerCaseReplyNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $caseNumber,
        public readonly string $title,
        public readonly string $message,
        public readonly string $actorName,
    ) {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Update on {$this->caseNumber}: {$this->title}")
            ->greeting('Service case update')
            ->line($this->message)
            ->line("Updated by {$this->actorName}.")
            ->salutation('Support Operations');
    }
}
