<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SuspiciousLoginActivityNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $ipAddress,
        public readonly string $attemptedUsername,
        public readonly int $failureCount,
        public readonly int $windowMinutes,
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
            ->subject("Suspicious sign-in activity from {$this->ipAddress}")
            ->greeting('Login security alert')
            ->line("{$this->failureCount} failed sign-in attempts were recorded from {$this->ipAddress} within {$this->windowMinutes} minutes.")
            ->line("Latest attempted username: {$this->attemptedUsername}")
            ->action('Review login security', url($this->url))
            ->line('The IP will be blocked automatically if the configured failure threshold is reached.');
    }

    /** @return array<string, int|string> */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'suspicious_login_activity',
            'title' => "Suspicious login from {$this->ipAddress}",
            'detail' => "{$this->failureCount} failed attempts for {$this->attemptedUsername}",
            'failure_count' => $this->failureCount,
            'url' => $this->url,
        ];
    }
}
