<?php

namespace App\Domain\Cases\Actions;

use App\Domain\Platform\Audit\RecordAudit;
use App\Models\CaseFollower;
use App\Models\CaseRecord;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ToggleCaseFollower
{
    public function __construct(private readonly RecordAudit $recordAudit) {}

    public function __invoke(User $actor, CaseRecord $case, ?User $follower = null): bool
    {
        Gate::forUser($actor)->authorize('follow', $case);
        $follower ??= $actor;

        return DB::transaction(function () use ($actor, $case, $follower): bool {
            $record = CaseFollower::query()
                ->where('case_id', $case->getKey())
                ->where('user_id', $follower->getKey())
                ->first();

            if ($record !== null) {
                $record->delete();
                $following = false;
            } else {
                CaseFollower::query()->create([
                    'case_id' => $case->getKey(),
                    'user_id' => $follower->getKey(),
                    'followed_by' => $actor->getKey(),
                    'last_seen_at' => now(),
                ]);
                $following = true;
            }

            ($this->recordAudit)(
                $actor,
                $following ? 'case.followed' : 'case.unfollowed',
                $case,
                [],
                ['user_id' => $follower->getKey()],
            );

            return $following;
        });
    }
}
