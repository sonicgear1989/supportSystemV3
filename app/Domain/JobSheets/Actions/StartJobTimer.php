<?php

namespace App\Domain\JobSheets\Actions;

use App\Domain\JobSheets\Exceptions\JobInvariantViolation;
use App\Domain\JobSheets\State\JobMutation;
use App\Domain\JobSheets\State\JobStateMachine;
use App\Models\JobSheet;
use App\Models\TimeLog;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class StartJobTimer
{
    public function __construct(
        private readonly JobStateMachine $stateMachine,
        private readonly JobMutation $mutation,
    ) {}

    public function __invoke(
        User $actor,
        JobSheet $job,
        int $expectedJobVersion,
        ?CarbonInterface $startedAt = null,
    ): TimeLog {
        Gate::forUser($actor)->authorize('manageTimer', $job);

        return DB::transaction(function () use ($actor, $job, $expectedJobVersion, $startedAt): TimeLog {
            $lockedJob = $this->mutation->lock($job, $expectedJobVersion);
            Gate::forUser($actor)->authorize('manageTimer', $lockedJob);
            $this->stateMachine->assertEditable($lockedJob->status);

            /** @var TimeLog|null $running */
            $running = TimeLog::query()
                ->where('running_user_id', $actor->getKey())
                ->lockForUpdate()
                ->first();

            if ($running !== null) {
                if ($running->job_sheet_id === $lockedJob->getKey()) {
                    return $running;
                }

                $otherJob = JobSheet::query()->find($running->job_sheet_id);
                throw new JobInvariantViolation('Stop the timer on '.($otherJob ? $otherJob->job_number : 'the other job').' first.');
            }

            $start = $startedAt?->copy()->utc() ?? now()->utc();
            if ($start->isFuture()) {
                throw new JobInvariantViolation('A timer cannot start in the future.');
            }

            $log = TimeLog::query()->create([
                'job_sheet_id' => $lockedJob->getKey(),
                'user_id' => $actor->getKey(),
                'running_user_id' => $actor->getKey(),
                'started_at' => $start,
                'created_by' => $actor->getKey(),
                'updated_by' => $actor->getKey(),
            ]);

            $this->mutation->update($lockedJob, $actor, []);
            $this->mutation->audit(
                $actor,
                'job.timer_started',
                $lockedJob,
                [],
                ['lock_version' => $lockedJob->lock_version],
                ['time_log_id' => $log->getKey(), 'started_at' => $start->toIso8601String()],
            );

            return $log;
        });
    }
}
