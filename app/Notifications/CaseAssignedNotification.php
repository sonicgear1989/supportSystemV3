<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CaseAssignedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $caseNumber,
        public readonly string $title,
        public readonly string $customerName,
        public readonly string $actorName,
        public readonly string $url,
    ) {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return filled($notifiable->email ?? null) ? ['database', 'mail'] : ['database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("{$this->caseNumber} was assigned to you")
            ->greeting('New case assignment')
            ->line("{$this->actorName} assigned {$this->caseNumber} for {$this->customerName} to you.")
            ->line($this->title)
            ->action('Open case', url($this->url));
    }

    /** @return array<string, string> */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'case_assigned',
            'title' => "{$this->caseNumber} assigned to you",
            'detail' => $this->title,
            'url' => $this->url,
        ];
    }
}
