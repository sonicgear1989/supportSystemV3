<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class JobAcceptanceRequestedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $jobNumber,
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
            ->subject("{$this->jobNumber} is ready for acceptance")
            ->greeting('Acceptance review needed')
            ->line("{$this->actorName} requested internal acceptance for {$this->customerName}.")
            ->action('Review job sheet', url($this->url))
            ->line('The readiness checks passed before this request was created.');
    }

    /** @return array<string, string> */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'job_acceptance_requested',
            'title' => "{$this->jobNumber} needs acceptance",
            'detail' => $this->customerName,
            'url' => $this->url,
        ];
    }
}
