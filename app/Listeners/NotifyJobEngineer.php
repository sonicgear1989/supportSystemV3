<?php

namespace App\Listeners;

use App\Domain\JobSheets\Events\JobAccepted;
use App\Domain\JobSheets\Events\JobCancelled;
use App\Notifications\JobAcceptedNotification;
use App\Notifications\JobCancelledNotification;

class NotifyJobEngineer
{
    public function handle(JobAccepted|JobCancelled $event): void
    {
        $engineer = $event->job->engineer;
        if (! $engineer || $engineer->is($event->actor) || ! $engineer->isActive()) {
            return;
        }

        $arguments = [
            $event->job->job_number,
            $event->job->customer_name,
            $event->actor->name,
            route('jobs.show', $event->job, false),
        ];

        $engineer->notify($event instanceof JobAccepted
            ? new JobAcceptedNotification(...$arguments)
            : new JobCancelledNotification(...$arguments));
    }
}
