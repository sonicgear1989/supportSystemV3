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

final class LinkCaseToJob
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

            /** @var CaseRecord $lockedCase */
            $lockedCase = CaseRecord::query()->lockForUpdate()->findOrFail($case->getKey());
            Gate::forUser($actor)->authorize('transition', $lockedCase);

            if ($lockedCase->customer_id !== $lockedJob->customer_id) {
                throw new JobInvariantViolation('Only cases for the job customer can be linked.');
            }

            if ($lockedCase->status === CaseStatus::Closed) {
                throw new JobInvariantViolation('A closed case must be reopened explicitly before it can be linked.');
            }

            /** @var JobCaseLink|null $activeLink */
            $activeLink = JobCaseLink::query()
                ->where('active_case_record_id', $lockedCase->getKey())
                ->lockForUpdate()
                ->first();

            if ($activeLink !== null && $activeLink->job_sheet_id !== $lockedJob->getKey()) {
                $otherJob = JobSheet::query()->findOrFail($activeLink->job_sheet_id);

                throw new JobInvariantViolation(
                    "Unlink this case from {$otherJob->job_number} before linking it to another job."
                );
            }

            /** @var JobCaseLink|null $link */
            $link = JobCaseLink::query()
                ->where('job_sheet_id', $lockedJob->getKey())
                ->where('case_record_id', $lockedCase->getKey())
                ->lockForUpdate()
                ->first();

            if ($link?->unlinked_at === null && $link !== null) {
                return $link;
            }

            $previousStatus = $lockedCase->status;
            $link ??= new JobCaseLink;
            $link->fill([
                'job_sheet_id' => $lockedJob->getKey(),
                'case_record_id' => $lockedCase->getKey(),
                'active_case_record_id' => $lockedCase->getKey(),
                'previous_status' => $previousStatus,
                'linked_by' => $actor->getKey(),
                'linked_at' => now(),
                'unlinked_by' => null,
                'unlinked_at' => null,
            ])->save();

            if ($previousStatus !== CaseStatus::InProgress) {
                $lockedCase->forceFill([
                    'status' => CaseStatus::InProgress,
                    'closed_at' => null,
                    'acknowledged_at' => $lockedCase->acknowledged_at
                        ?? ($previousStatus === CaseStatus::Open ? now() : null),
                    'lock_version' => $lockedCase->lock_version + 1,
                    'updated_by' => $actor->getKey(),
                ])->save();

                CaseTransition::query()->create([
                    'case_id' => $lockedCase->getKey(),
                    'from_status' => $previousStatus,
                    'to_status' => CaseStatus::InProgress,
                    'actor_id' => $actor->getKey(),
                    'reason' => "Linked to {$lockedJob->job_number}.",
                    'context' => ['job_sheet_id' => $lockedJob->getKey()],
                ]);
            }

            CaseActivity::query()->create([
                'case_id' => $lockedCase->getKey(),
                'type' => ActivityType::System,
                'audience' => ActivityAudience::Internal,
                'body' => "Linked to job sheet {$lockedJob->job_number}.",
                'is_system' => true,
                'created_by' => $actor->getKey(),
            ]);

            $this->mutation->update($lockedJob, $actor, []);
            $this->mutation->audit(
                $actor,
                'job.case_linked',
                $lockedJob,
                [],
                ['case_id' => $lockedCase->getKey(), 'lock_version' => $lockedJob->lock_version],
                ['previous_case_status' => $previousStatus->value],
            );
            ($this->recordAudit)(
                $actor,
                'case.linked_to_job',
                $lockedCase,
                ['status' => $previousStatus->value],
                ['status' => CaseStatus::InProgress->value, 'lock_version' => $lockedCase->lock_version],
                ['job_sheet_id' => $lockedJob->getKey()],
            );

            return $link->fresh() ?? $link;
        });
    }
}
