<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class JobTimerForceStoppedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $jobNumber,
        public readonly string $actorName,
        public readonly string $reason,
        public readonly string $url,
    ) {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, string> */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'job_timer_force_stopped',
            'title' => "Your timer on {$this->jobNumber} was stopped",
            'detail' => "{$this->actorName}: {$this->reason}",
            'url' => $this->url,
        ];
    }
}
