<?php

namespace App\Domain\Cases\Events;

use App\Models\CaseActivity;
use App\Models\CaseRecord;
use App\Models\User;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class CustomerReplyRecorded implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public CaseRecord $case, public CaseActivity $activity, public User $actor) {}
}
