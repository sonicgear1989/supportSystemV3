<?php

namespace App\Listeners;

use App\Domain\Cases\Events\CustomerReplyRecorded;
use App\Notifications\CustomerCaseReplyNotification;
use Illuminate\Support\Facades\Notification;

class EmailCustomerCaseReply
{
    public function handle(CustomerReplyRecorded $event): void
    {
        if (! filter_var($event->case->email, FILTER_VALIDATE_EMAIL)) {
            return;
        }

        Notification::route('mail', [$event->case->email => $event->case->contact_name ?? $event->case->customer_name])
            ->notify(new CustomerCaseReplyNotification(
                $event->case->case_number,
                $event->case->title,
                $event->activity->body,
                $event->actor->name,
            ));
    }
}
