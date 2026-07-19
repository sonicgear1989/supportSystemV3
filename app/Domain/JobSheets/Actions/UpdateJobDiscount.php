<?php

namespace App\Domain\JobSheets\Actions;

use App\Domain\JobSheets\Billing\BillingCalculator;
use App\Domain\JobSheets\State\JobMutation;
use App\Domain\JobSheets\State\JobStateMachine;
use App\Models\JobSheet;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class UpdateJobDiscount
{
    public function __construct(
        private readonly JobStateMachine $stateMachine,
        private readonly JobMutation $mutation,
        private readonly BillingCalculator $billing,
    ) {}

    public function __invoke(
        User $actor,
        JobSheet $job,
        int $expectedJobVersion,
        int $discountMinutes,
        ?string $reason,
    ): JobSheet {
        Gate::forUser($actor)->authorize('update', $job);

        return DB::transaction(function () use ($actor, $job, $expectedJobVersion, $discountMinutes, $reason): JobSheet {
            $lockedJob = $this->mutation->lock($job, $expectedJobVersion);
            Gate::forUser($actor)->authorize('update', $lockedJob);
            $this->stateMachine->assertEditable($lockedJob->status);
            $normalizedReason = $discountMinutes > 0 ? trim((string) $reason) : null;
            $summary = $this->billing->calculate(
                $lockedJob->service_type,
                $lockedJob->actual_minutes,
                $discountMinutes,
                $normalizedReason,
            );

            $old = [
                'discount_minutes' => $lockedJob->discount_minutes,
                'discount_reason' => $lockedJob->discount_reason,
                'billable_minutes' => $lockedJob->billable_minutes,
            ];
            $this->mutation->update($lockedJob, $actor, [
                'discount_minutes' => $summary->discountMinutes,
                'discount_reason' => $normalizedReason,
                'billable_minutes' => $summary->billableMinutes,
            ]);
            $this->mutation->audit($actor, 'job.discount_updated', $lockedJob, $old, [
                'discount_minutes' => $summary->discountMinutes,
                'discount_reason' => $normalizedReason,
                'billable_minutes' => $summary->billableMinutes,
                'lock_version' => $lockedJob->lock_version,
            ]);

            return $lockedJob->fresh() ?? $lockedJob;
        });
    }
}
