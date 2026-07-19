<?php

namespace App\Domain\JobSheets\Actions;

use App\Domain\Platform\Audit\RecordAudit;
use App\Models\JobSheet;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final readonly class ArchiveJob
{
    public function __construct(private RecordAudit $recordAudit) {}

    public function __invoke(User $actor, JobSheet $job): void
    {
        Gate::forUser($actor)->authorize('delete', $job);

        DB::transaction(function () use ($actor, $job): void {
            /** @var JobSheet $lockedJob */
            $lockedJob = JobSheet::query()->lockForUpdate()->findOrFail($job->getKey());
            Gate::forUser($actor)->authorize('delete', $lockedJob);
            $lockedJob->timeLogs()->lockForUpdate()->get();

            if (! $lockedJob->status->isTerminal()) {
                throw new DomainException('Only an accepted or cancelled job can be archived.');
            }

            if ($lockedJob->runningTimeLogs()->exists()) {
                throw new DomainException('Stop every running timer before archiving this job.');
            }

            ($this->recordAudit)(
                $actor,
                'job.archived',
                $lockedJob,
                [],
                ['deleted_at' => now()->toIso8601String()],
            );
            $lockedJob->delete();
        });
    }
}
