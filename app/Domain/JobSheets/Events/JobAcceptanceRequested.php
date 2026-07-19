<?php

namespace App\Domain\JobSheets\Events;

use App\Models\JobSheet;
use App\Models\User;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

final class JobAcceptanceRequested implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public JobSheet $job, public User $actor) {}
}
