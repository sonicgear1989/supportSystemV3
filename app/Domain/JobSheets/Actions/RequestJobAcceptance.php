<?php

namespace App\Domain\JobSheets\Actions;

use App\Domain\JobSheets\Billing\BillingCalculator;
use App\Domain\JobSheets\Enums\JobStatus;
use App\Domain\JobSheets\Events\JobAcceptanceRequested;
use App\Domain\JobSheets\Exceptions\JobInvariantViolation;
use App\Domain\JobSheets\State\EvaluateAcceptanceReadiness;
use App\Domain\JobSheets\State\JobMutation;
use App\Domain\JobSheets\State\JobStateMachine;
use App\Models\CaseRecord;
use App\Models\JobSheet;
use App\Models\TimeLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class RequestJobAcceptance
{
    public function __construct(
        private readonly JobStateMachine $stateMachine,
        private readonly JobMutation $mutation,
        private readonly EvaluateAcceptanceReadiness $readiness,
        private readonly BillingCalculator $billing,
    ) {}

    public function __invoke(User $actor, JobSheet $job, int $expectedJobVersion): JobSheet
    {
        Gate::forUser($actor)->authorize('requestAcceptance', $job);

        return DB::transaction(function () use ($actor, $job, $expectedJobVersion): JobSheet {
            $lockedJob = $this->mutation->lock($job, $expectedJobVersion);
            Gate::forUser($actor)->authorize('requestAcceptance', $lockedJob);
            $this->stateMachine->assertCanTransition($lockedJob->status, JobStatus::PendingAcceptance);

            $caseIds = $lockedJob->activeCaseLinks()->lockForUpdate()->pluck('case_record_id');
            CaseRecord::query()->whereKey($caseIds)->lockForUpdate()->get();
            TimeLog::query()->where('job_sheet_id', $lockedJob->getKey())->lockForUpdate()->get();

            $readiness = ($this->readiness)($lockedJob);
            if (! $readiness->isReady()) {
                throw new JobInvariantViolation(implode(' ', $readiness->blockers));
            }

            $summary = $this->billing->calculate(
                $lockedJob->service_type,
                $lockedJob->actual_minutes,
                $lockedJob->discount_minutes,
                $lockedJob->discount_reason,
            );
            $from = $lockedJob->status;
            $this->mutation->update($lockedJob, $actor, [
                'status' => JobStatus::PendingAcceptance,
                'actual_minutes' => $summary->actualMinutes,
                'billable_minutes' => $summary->billableMinutes,
                'acceptance_requested_at' => now(),
                'acceptance_requested_by' => $actor->getKey(),
            ]);
            $this->mutation->transition(
                $lockedJob,
                $actor,
                $from,
                JobStatus::PendingAcceptance,
                'job.acceptance_requested',
                metadata: ['billable_minutes' => $summary->billableMinutes],
            );

            JobAcceptanceRequested::dispatch($lockedJob, $actor);

            return $lockedJob->fresh() ?? $lockedJob;
        });
    }
}
