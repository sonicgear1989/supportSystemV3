<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class JobCancelledNotification extends Notification implements ShouldQueue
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
            ->subject("{$this->jobNumber} was cancelled")
            ->greeting('Job sheet cancelled')
            ->line("{$this->actorName} cancelled {$this->jobNumber} for {$this->customerName}.")
            ->action('Open job sheet', url($this->url));
    }

    /** @return array<string, string> */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'job_cancelled',
            'title' => "{$this->jobNumber} was cancelled",
            'detail' => $this->customerName,
            'url' => $this->url,
        ];
    }
}
