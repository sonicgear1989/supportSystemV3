<?php

namespace App\Domain\Cases\Actions;

use App\Domain\Cases\CaseStateMachine;
use App\Domain\Cases\Enums\ActivityAudience;
use App\Domain\Cases\Enums\ActivityType;
use App\Domain\Cases\Enums\CaseStatus;
use App\Domain\Cases\Exceptions\InvalidCaseTransition;
use App\Domain\Cases\Exceptions\StaleCaseVersion;
use App\Domain\Platform\Audit\RecordAudit;
use App\Models\CaseActivity;
use App\Models\CaseRecord;
use App\Models\CaseTransition;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class TransitionCaseStatus
{
    public function __construct(
        private readonly CaseStateMachine $stateMachine,
        private readonly RecordAudit $recordAudit,
    ) {}

    /** @param array<string, mixed> $context */
    public function __invoke(
        User $actor,
        CaseRecord $case,
        CaseStatus $target,
        int $expectedVersion,
        ?string $reason = null,
        array $context = [],
    ): CaseRecord {
        Gate::forUser($actor)->authorize('transition', $case);

        return DB::transaction(function () use ($actor, $case, $target, $expectedVersion, $reason, $context): CaseRecord {
            /** @var CaseRecord $locked */
            $locked = CaseRecord::query()->lockForUpdate()->findOrFail($case->getKey());
            Gate::forUser($actor)->authorize('transition', $locked);

            if ($locked->lock_version !== $expectedVersion) {
                throw new StaleCaseVersion;
            }

            $from = $locked->status;

            if (! $this->stateMachine->allows($from, $target)) {
                throw new InvalidCaseTransition("Cannot move a case from {$from->label()} to {$target->label()}.");
            }

            if ($this->stateMachine->requiresReason($from, $target) && blank($reason)) {
                throw new InvalidCaseTransition('A reason is required for this status change.');
            }

            $locked->forceFill([
                'status' => $target,
                'acknowledged_at' => $target === CaseStatus::Acknowledged && $locked->acknowledged_at === null
                    ? now()
                    : $locked->acknowledged_at,
                'closed_at' => $target === CaseStatus::Closed ? now() : null,
                'lock_version' => $locked->lock_version + 1,
                'updated_by' => $actor->getKey(),
            ])->save();

            CaseTransition::query()->create([
                'case_id' => $locked->getKey(),
                'from_status' => $from,
                'to_status' => $target,
                'actor_id' => $actor->getKey(),
                'reason' => $reason,
                'context' => $context,
            ]);

            CaseActivity::query()->create([
                'case_id' => $locked->getKey(),
                'type' => ActivityType::System,
                'audience' => ActivityAudience::Internal,
                'body' => $this->activityMessage($from, $target, $reason),
                'is_system' => true,
                'created_by' => $actor->getKey(),
            ]);

            ($this->recordAudit)(
                $actor,
                'case.status_changed',
                $locked,
                ['status' => $from->value, 'lock_version' => $expectedVersion],
                ['status' => $target->value, 'lock_version' => $locked->lock_version],
                ['reason' => $reason, ...$context],
            );

            return $locked->fresh() ?? $locked;
        });
    }

    private function activityMessage(CaseStatus $from, CaseStatus $target, ?string $reason): string
    {
        $message = "Status changed from {$from->label()} to {$target->label()}.";

        return filled($reason) ? "{$message} Reason: {$reason}" : $message;
    }
}
