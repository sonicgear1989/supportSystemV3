<?php

namespace App\Domain\Cases\Actions;

use App\Models\CaseFollower;
use App\Models\CaseRecord;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

final class MarkFollowedCaseSeen
{
    public function __invoke(User $actor, CaseRecord $case): void
    {
        Gate::forUser($actor)->authorize('view', $case);

        CaseFollower::query()
            ->where('case_id', $case->getKey())
            ->where('user_id', $actor->getKey())
            ->update(['last_seen_at' => now()]);
    }
}
