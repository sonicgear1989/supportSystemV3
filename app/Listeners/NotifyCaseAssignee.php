<?php

namespace App\Listeners;

use App\Domain\Cases\Events\CaseAssigned;
use App\Notifications\CaseAssignedNotification;

class NotifyCaseAssignee
{
    public function handle(CaseAssigned $event): void
    {
        $handler = $event->case->handler;
        if (! $handler || $handler->is($event->actor) || ! $handler->isActive()) {
            return;
        }

        $handler->notify(new CaseAssignedNotification(
            $event->case->case_number,
            $event->case->title,
            $event->case->customer_name,
            $event->actor->name,
            route('cases.show', $event->case, false),
        ));
    }
}
