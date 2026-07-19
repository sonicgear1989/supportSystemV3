<?php

namespace App\Domain\JobSheets\Actions;

use App\Domain\JobSheets\Enums\JobStatus;
use App\Domain\JobSheets\Events\JobCancelled;
use App\Domain\JobSheets\Exceptions\JobInvariantViolation;
use App\Domain\JobSheets\State\JobMutation;
use App\Domain\JobSheets\State\JobStateMachine;
use App\Models\JobSheet;
use App\Models\TimeLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class CancelJob
{
    public function __construct(
        private readonly JobStateMachine $stateMachine,
        private readonly JobMutation $mutation,
    ) {}

    public function __invoke(
        User $actor,
        JobSheet $job,
        int $expectedJobVersion,
        string $reason,
    ): JobSheet {
        Gate::forUser($actor)->authorize('cancel', $job);

        return DB::transaction(function () use ($actor, $job, $expectedJobVersion, $reason): JobSheet {
            $lockedJob = $this->mutation->lock($job, $expectedJobVersion);
            Gate::forUser($actor)->authorize('cancel', $lockedJob);
            $this->stateMachine->assertCanTransition($lockedJob->status, JobStatus::Cancelled);

            if (blank($reason)) {
                throw new JobInvariantViolation('A cancellation reason is required.');
            }

            if ($lockedJob->activeCaseLinks()->lockForUpdate()->exists()) {
                throw new JobInvariantViolation('Unlink every case before cancelling this job.');
            }

            if (TimeLog::query()->where('job_sheet_id', $lockedJob->getKey())->whereNull('ended_at')->lockForUpdate()->exists()) {
                throw new JobInvariantViolation('Stop the running timer explicitly before cancelling this job.');
            }

            $from = $lockedJob->status;
            $this->mutation->update($lockedJob, $actor, [
                'status' => JobStatus::Cancelled,
                'cancelled_at' => now(),
                'cancelled_by' => $actor->getKey(),
                'cancellation_reason' => trim($reason),
            ]);
            $this->mutation->transition(
                $lockedJob,
                $actor,
                $from,
                JobStatus::Cancelled,
                'job.cancelled',
                reason: trim($reason),
            );

            JobCancelled::dispatch($lockedJob, $actor);

            return $lockedJob->fresh() ?? $lockedJob;
        });
    }
}
