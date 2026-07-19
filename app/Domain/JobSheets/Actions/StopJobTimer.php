<?php

namespace App\Domain\JobSheets\Actions;

use App\Domain\JobSheets\Billing\BillingCalculator;
use App\Domain\JobSheets\Exceptions\JobInvariantViolation;
use App\Domain\JobSheets\State\JobMutation;
use App\Domain\JobSheets\State\JobStateMachine;
use App\Models\JobSheet;
use App\Models\TimeLog;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class StopJobTimer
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
        ?CarbonInterface $endedAt = null,
        ?string $remark = null,
    ): TimeLog {
        Gate::forUser($actor)->authorize('manageTimer', $job);

        return DB::transaction(function () use ($actor, $job, $expectedJobVersion, $endedAt, $remark): TimeLog {
            $lockedJob = $this->mutation->lock($job, $expectedJobVersion);
            Gate::forUser($actor)->authorize('manageTimer', $lockedJob);
            $this->stateMachine->assertEditable($lockedJob->status);

            /** @var TimeLog|null $log */
            $log = TimeLog::query()
                ->where('job_sheet_id', $lockedJob->getKey())
                ->where('running_user_id', $actor->getKey())
                ->lockForUpdate()
                ->first();

            if ($log === null) {
                throw new JobInvariantViolation('There is no running timer for you on this job.');
            }

            $end = $endedAt?->copy()->utc() ?? now()->utc();
            if ($end->lessThanOrEqualTo($log->started_at)) {
                throw new JobInvariantViolation('The stop time must be after the timer start.');
            }

            $duration = (int) floor($log->started_at->diffInSeconds($end) / 60);
            $log->forceFill([
                'running_user_id' => null,
                'ended_at' => $end,
                'duration_minutes' => $duration,
                'remark' => filled($remark) ? trim((string) $remark) : null,
                'updated_by' => $actor->getKey(),
            ])->save();

            $actualMinutes = (int) TimeLog::query()
                ->where('job_sheet_id', $lockedJob->getKey())
                ->whereNotNull('ended_at')
                ->sum('duration_minutes');
            $summary = $this->billing->calculate(
                $lockedJob->service_type,
                $actualMinutes,
                $lockedJob->discount_minutes,
                $lockedJob->discount_reason,
            );

            $this->mutation->update($lockedJob, $actor, [
                'actual_minutes' => $summary->actualMinutes,
                'billable_minutes' => $summary->billableMinutes,
            ]);
            $this->mutation->audit(
                $actor,
                'job.timer_stopped',
                $lockedJob,
                [],
                [
                    'actual_minutes' => $summary->actualMinutes,
                    'billable_minutes' => $summary->billableMinutes,
                    'lock_version' => $lockedJob->lock_version,
                ],
                ['time_log_id' => $log->getKey(), 'duration_minutes' => $duration],
            );

            return $log->fresh() ?? $log;
        });
    }
}
