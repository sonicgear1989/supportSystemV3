<?php

namespace App\Domain\Cases\Actions;

use App\Domain\Cases\Enums\CaseStatus;
use App\Domain\Platform\Audit\RecordAudit;
use App\Models\CaseRecord;
use App\Models\JobCaseLink;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final readonly class ArchiveCase
{
    public function __construct(private RecordAudit $recordAudit) {}

    public function __invoke(User $actor, CaseRecord $case): void
    {
        Gate::forUser($actor)->authorize('delete', $case);

        DB::transaction(function () use ($actor, $case): void {
            /** @var CaseRecord $lockedCase */
            $lockedCase = CaseRecord::query()->lockForUpdate()->findOrFail($case->getKey());
            Gate::forUser($actor)->authorize('delete', $lockedCase);

            if ($lockedCase->status !== CaseStatus::Closed) {
                throw new DomainException('Only a closed case can be archived.');
            }

            if (JobCaseLink::query()->where('active_case_record_id', $lockedCase->getKey())->exists()) {
                throw new DomainException('Unlink the case from its active job before archiving it.');
            }

            ($this->recordAudit)(
                $actor,
                'case.archived',
                $lockedCase,
                [],
                ['deleted_at' => now()->toIso8601String()],
            );
            $lockedCase->delete();
        });
    }
}
