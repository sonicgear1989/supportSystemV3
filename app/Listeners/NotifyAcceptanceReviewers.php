<?php

namespace App\Listeners;

use App\Domain\Identity\Enums\Role;
use App\Domain\JobSheets\Events\JobAcceptanceRequested;
use App\Models\User;
use App\Notifications\JobAcceptanceRequestedNotification;
use Illuminate\Support\Facades\Notification;

class NotifyAcceptanceReviewers
{
    public function handle(JobAcceptanceRequested $event): void
    {
        $reviewers = User::query()
            ->active()
            ->whereIn('role', [Role::Admin->value, Role::Manager->value])
            ->whereKeyNot($event->actor->getKey())
            ->get();

        Notification::send($reviewers, new JobAcceptanceRequestedNotification(
            $event->job->job_number,
            $event->job->customer_name,
            $event->actor->name,
            route('jobs.show', $event->job, false),
        ));
    }
}
