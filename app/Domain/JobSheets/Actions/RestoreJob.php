<?php

namespace App\Domain\JobSheets\Actions;

use App\Domain\Platform\Audit\RecordAudit;
use App\Models\JobSheet;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final readonly class RestoreJob
{
    public function __construct(private RecordAudit $recordAudit) {}

    public function __invoke(User $actor, JobSheet $job): JobSheet
    {
        Gate::forUser($actor)->authorize('restore', $job);

        return DB::transaction(function () use ($actor, $job): JobSheet {
            /** @var JobSheet $lockedJob */
            $lockedJob = JobSheet::withTrashed()->lockForUpdate()->findOrFail($job->getKey());
            Gate::forUser($actor)->authorize('restore', $lockedJob);
            $lockedJob->restore();
            ($this->recordAudit)($actor, 'job.restored', $lockedJob, ['deleted_at' => $job->deleted_at], []);

            return $lockedJob->refresh();
        });
    }
}
