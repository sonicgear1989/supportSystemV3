<?php

namespace App\Domain\JobSheets\Actions;

use App\Domain\Cases\Enums\ActivityAudience;
use App\Domain\Cases\Enums\ActivityType;
use App\Domain\Cases\Enums\CaseStatus;
use App\Domain\JobSheets\Enums\JobStatus;
use App\Domain\JobSheets\Events\JobAccepted;
use App\Domain\JobSheets\Exceptions\JobInvariantViolation;
use App\Domain\JobSheets\State\EvaluateAcceptanceReadiness;
use App\Domain\JobSheets\State\JobMutation;
use App\Domain\JobSheets\State\JobStateMachine;
use App\Domain\Platform\Audit\RecordAudit;
use App\Models\CaseActivity;
use App\Models\CaseRecord;
use App\Models\CaseTransition;
use App\Models\JobSheet;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class AcceptJob
{
    public function __construct(
        private readonly JobStateMachine $stateMachine,
        private readonly JobMutation $mutation,
        private readonly RecordAudit $recordAudit,
        private readonly EvaluateAcceptanceReadiness $readiness,
    ) {}

    public function __invoke(User $actor, JobSheet $job, int $expectedJobVersion): JobSheet
    {
        Gate::forUser($actor)->authorize('accept', $job);

        return DB::transaction(function () use ($actor, $job, $expectedJobVersion): JobSheet {
            $lockedJob = $this->mutation->lock($job, $expectedJobVersion);
            Gate::forUser($actor)->authorize('accept', $lockedJob);
            $this->stateMachine->assertCanTransition($lockedJob->status, JobStatus::Accepted);

            $caseIds = $lockedJob->activeCaseLinks()->lockForUpdate()->pluck('case_record_id');
            $cases = CaseRecord::query()->whereKey($caseIds)->lockForUpdate()->get();
            $lockedJob->timeLogs()->lockForUpdate()->get();

            $readiness = ($this->readiness)($lockedJob);
            if (! $readiness->isReady()) {
                throw new JobInvariantViolation(
                    'Acceptance readiness changed after review. '.implode(' ', $readiness->blockers)
                );
            }

            foreach ($cases as $case) {
                if ($case->status !== CaseStatus::Complete) {
                    continue;
                }

                $case->forceFill([
                    'status' => CaseStatus::Closed,
                    'closed_at' => now(),
                    'lock_version' => $case->lock_version + 1,
                    'updated_by' => $actor->getKey(),
                ])->save();
                CaseTransition::query()->create([
                    'case_id' => $case->getKey(),
                    'from_status' => CaseStatus::Complete,
                    'to_status' => CaseStatus::Closed,
                    'actor_id' => $actor->getKey(),
                    'reason' => "Job sheet {$lockedJob->job_number} accepted.",
                    'context' => ['job_sheet_id' => $lockedJob->getKey()],
                ]);
                CaseActivity::query()->create([
                    'case_id' => $case->getKey(),
                    'type' => ActivityType::System,
                    'audience' => ActivityAudience::Internal,
                    'body' => "Closed when job sheet {$lockedJob->job_number} was accepted.",
                    'is_system' => true,
                    'created_by' => $actor->getKey(),
                ]);
                ($this->recordAudit)(
                    $actor,
                    'case.closed_by_job_acceptance',
                    $case,
                    ['status' => CaseStatus::Complete->value],
                    ['status' => CaseStatus::Closed->value, 'closed_at' => $case->closed_at?->toIso8601String()],
                    ['job_sheet_id' => $lockedJob->getKey()],
                );
            }

            $from = $lockedJob->status;
            $this->mutation->update($lockedJob, $actor, [
                'status' => JobStatus::Accepted,
                'accepted_at' => now(),
                'accepted_by' => $actor->getKey(),
            ]);
            $lockedJob->caseLinks()->update(['active_case_record_id' => null]);
            $this->mutation->transition(
                $lockedJob,
                $actor,
                $from,
                JobStatus::Accepted,
                'job.accepted',
                metadata: ['closed_case_ids' => $cases->where('status', CaseStatus::Closed)->modelKeys()],
            );

            JobAccepted::dispatch($lockedJob, $actor);

            return $lockedJob->fresh() ?? $lockedJob;
        });
    }
}
