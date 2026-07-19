<?php

namespace App\Domain\JobSheets\Actions;

use App\Domain\JobSheets\Billing\BillingCalculator;
use App\Domain\JobSheets\Exceptions\JobInvariantViolation;
use App\Domain\JobSheets\State\JobMutation;
use App\Models\JobSheet;
use App\Models\TimeLog;
use App\Models\User;
use App\Notifications\JobTimerForceStoppedNotification;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

final class ForceStopJobTimer
{
    public function __construct(
        private readonly JobMutation $mutation,
        private readonly BillingCalculator $billing,
    ) {}

    public function __invoke(
        User $actor,
        JobSheet $job,
        TimeLog $timeLog,
        int $expectedJobVersion,
        string $reason,
        ?CarbonInterface $endedAt = null,
    ): TimeLog {
        Gate::forUser($actor)->authorize('forceStopTimer', $job);

        $data = Validator::make(['reason' => $reason], [
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
        ])->validate();

        return DB::transaction(function () use ($actor, $job, $timeLog, $expectedJobVersion, $data, $endedAt): TimeLog {
            $lockedJob = $this->mutation->lock($job, $expectedJobVersion);
            Gate::forUser($actor)->authorize('forceStopTimer', $lockedJob);

            /** @var TimeLog $lockedLog */
            $lockedLog = TimeLog::query()->lockForUpdate()->findOrFail($timeLog->getKey());
            if ($lockedLog->job_sheet_id !== $lockedJob->getKey()) {
                throw new JobInvariantViolation('The selected timer does not belong to this job.');
            }

            if (! $lockedLog->isRunning() || $lockedLog->running_user_id === null) {
                throw new JobInvariantViolation('This timer has already stopped.');
            }

            $end = $endedAt?->copy()->utc() ?? now()->utc();
            if ($end->lessThanOrEqualTo($lockedLog->started_at)) {
                throw new JobInvariantViolation('The stop time must be after the timer start.');
            }

            $ownerId = $lockedLog->user_id;
            $duration = (int) floor($lockedLog->started_at->diffInSeconds($end) / 60);
            $reason = trim((string) $data['reason']);
            $lockedLog->forceFill([
                'running_user_id' => null,
                'ended_at' => $end,
                'duration_minutes' => $duration,
                'remark' => filled($lockedLog->remark)
                    ? trim((string) $lockedLog->remark)."\n\nForce stopped: {$reason}"
                    : "Force stopped: {$reason}",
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
                'job.timer_force_stopped',
                $lockedJob,
                [],
                [
                    'actual_minutes' => $summary->actualMinutes,
                    'billable_minutes' => $summary->billableMinutes,
                    'lock_version' => $lockedJob->lock_version,
                ],
                [
                    'time_log_id' => $lockedLog->getKey(),
                    'timer_owner_id' => $ownerId,
                    'duration_minutes' => $duration,
                    'reason' => $reason,
                ],
            );

            $owner = User::query()->find($ownerId);
            if ($owner?->isActive() && ! $owner->is($actor)) {
                $owner->notify(new JobTimerForceStoppedNotification(
                    $lockedJob->job_number,
                    $actor->name,
                    $reason,
                    route('jobs.show', $lockedJob, false),
                ));
            }

            return $lockedLog->fresh() ?? $lockedLog;
        });
    }
}
