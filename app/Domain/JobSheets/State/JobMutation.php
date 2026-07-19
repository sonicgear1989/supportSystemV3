<?php

namespace App\Domain\JobSheets\State;

use App\Domain\JobSheets\Enums\JobStatus;
use App\Domain\JobSheets\Exceptions\StaleJobVersion;
use App\Domain\Platform\Audit\RecordAudit;
use App\Models\JobSheet;
use App\Models\JobTransition;
use App\Models\User;

final class JobMutation
{
    public function __construct(private readonly RecordAudit $recordAudit) {}

    public function lock(JobSheet $job, int $expectedVersion): JobSheet
    {
        /** @var JobSheet $locked */
        $locked = JobSheet::query()->lockForUpdate()->findOrFail($job->getKey());

        if ($locked->lock_version !== $expectedVersion) {
            throw StaleJobVersion::forJob($locked->job_number);
        }

        return $locked;
    }

    /** @param array<string, mixed> $attributes */
    public function update(JobSheet $job, User $actor, array $attributes): void
    {
        $job->forceFill([
            ...$attributes,
            'updated_by' => $actor->getKey(),
            'lock_version' => $job->lock_version + 1,
        ])->save();
    }

    /** @param array<string, mixed> $metadata */
    public function transition(
        JobSheet $job,
        User $actor,
        JobStatus $from,
        JobStatus $to,
        string $event,
        ?string $reason = null,
        array $metadata = [],
    ): void {
        JobTransition::query()->create([
            'job_sheet_id' => $job->getKey(),
            'from_status' => $from,
            'to_status' => $to,
            'event' => $event,
            'actor_id' => $actor->getKey(),
            'reason' => $reason,
            'metadata' => $metadata ?: null,
            'occurred_at' => now(),
        ]);

        ($this->recordAudit)(
            $actor,
            $event,
            $job,
            ['status' => $from->value],
            ['status' => $to->value, 'lock_version' => $job->lock_version],
            ['reason' => $reason, ...$metadata],
        );
    }

    /**
     * @param  array<string, mixed>  $oldValues
     * @param  array<string, mixed>  $newValues
     * @param  array<string, mixed>  $context
     */
    public function audit(
        User $actor,
        string $event,
        JobSheet $job,
        array $oldValues = [],
        array $newValues = [],
        array $context = [],
    ): void {
        ($this->recordAudit)($actor, $event, $job, $oldValues, $newValues, $context);
    }
}
