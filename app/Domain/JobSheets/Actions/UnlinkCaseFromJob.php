<?php

namespace App\Domain\JobSheets\Actions;

use App\Domain\Cases\Enums\ActivityAudience;
use App\Domain\Cases\Enums\ActivityType;
use App\Domain\Cases\Enums\CaseStatus;
use App\Domain\JobSheets\Exceptions\JobInvariantViolation;
use App\Domain\JobSheets\State\JobMutation;
use App\Domain\JobSheets\State\JobStateMachine;
use App\Domain\Platform\Audit\RecordAudit;
use App\Models\CaseActivity;
use App\Models\CaseRecord;
use App\Models\CaseTransition;
use App\Models\JobCaseLink;
use App\Models\JobSheet;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class UnlinkCaseFromJob
{
    public function __construct(
        private readonly JobStateMachine $stateMachine,
        private readonly JobMutation $mutation,
        private readonly RecordAudit $recordAudit,
    ) {}

    public function __invoke(
        User $actor,
        JobSheet $job,
        CaseRecord $case,
        int $expectedJobVersion,
    ): JobCaseLink {
        Gate::forUser($actor)->authorize('linkCases', $job);
        Gate::forUser($actor)->authorize('transition', $case);

        return DB::transaction(function () use ($actor, $job, $case, $expectedJobVersion): JobCaseLink {
            $lockedJob = $this->mutation->lock($job, $expectedJobVersion);
            Gate::forUser($actor)->authorize('linkCases', $lockedJob);
            $this->stateMachine->assertEditable($lockedJob->status);

            /** @var JobCaseLink|null $link */
            $link = JobCaseLink::query()
                ->where('job_sheet_id', $lockedJob->getKey())
                ->where('case_record_id', $case->getKey())
                ->whereNull('unlinked_at')
                ->lockForUpdate()
                ->first();

            if ($link === null) {
                throw new JobInvariantViolation('This case is not linked to the job.');
            }

            /** @var CaseRecord $lockedCase */
            $lockedCase = CaseRecord::query()->lockForUpdate()->findOrFail($case->getKey());
            Gate::forUser($actor)->authorize('transition', $lockedCase);
            $currentStatus = $lockedCase->status;

            if ($currentStatus === CaseStatus::Closed) {
                throw new JobInvariantViolation('A closed case cannot be silently reopened by unlinking it.');
            }

            $link->forceFill([
                'active_case_record_id' => null,
                'unlinked_by' => $actor->getKey(),
                'unlinked_at' => now(),
            ])->save();

            $hasAnotherCurrentJob = JobCaseLink::query()
                ->where('case_record_id', $lockedCase->getKey())
                ->whereKeyNot($link->getKey())
                ->whereNull('unlinked_at')
                ->whereHas('jobSheet', fn ($jobs) => $jobs->whereIn('status', ['D', 'P']))
                ->lockForUpdate()
                ->exists();

            if (! $hasAnotherCurrentJob && $currentStatus !== $link->previous_status) {
                $lockedCase->forceFill([
                    'status' => $link->previous_status,
                    'lock_version' => $lockedCase->lock_version + 1,
                    'updated_by' => $actor->getKey(),
                ])->save();

                CaseTransition::query()->create([
                    'case_id' => $lockedCase->getKey(),
                    'from_status' => $currentStatus,
                    'to_status' => $link->previous_status,
                    'actor_id' => $actor->getKey(),
                    'reason' => "Unlinked from {$lockedJob->job_number}; previous status restored.",
                    'context' => ['job_sheet_id' => $lockedJob->getKey()],
                ]);
            }

            CaseActivity::query()->create([
                'case_id' => $lockedCase->getKey(),
                'type' => ActivityType::System,
                'audience' => ActivityAudience::Internal,
                'body' => "Unlinked from job sheet {$lockedJob->job_number}.",
                'is_system' => true,
                'created_by' => $actor->getKey(),
            ]);

            $this->mutation->update($lockedJob, $actor, []);
            $this->mutation->audit(
                $actor,
                'job.case_unlinked',
                $lockedJob,
                ['case_id' => $lockedCase->getKey()],
                ['lock_version' => $lockedJob->lock_version],
            );
            ($this->recordAudit)(
                $actor,
                'case.unlinked_from_job',
                $lockedCase,
                ['status' => $currentStatus->value],
                [
                    'status' => $hasAnotherCurrentJob ? $currentStatus->value : $link->previous_status->value,
                    'lock_version' => $lockedCase->lock_version,
                ],
                ['job_sheet_id' => $lockedJob->getKey(), 'another_active_job_remains' => $hasAnotherCurrentJob],
            );

            return $link->fresh() ?? $link;
        });
    }
}
