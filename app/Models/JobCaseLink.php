<?php

namespace App\Models;

use App\Domain\Cases\Enums\CaseStatus;
use App\Domain\JobSheets\Enums\JobStatus;
use App\Models\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property CaseStatus $previous_status
 * @property CarbonImmutable $linked_at
 * @property CarbonImmutable|null $unlinked_at
 * @property int|null $active_case_record_id
 * @property-read CaseRecord $caseRecord
 */
class JobCaseLink extends Model
{
    use HasPublicId;

    protected $fillable = [
        'legacy_id',
        'job_sheet_id',
        'case_record_id',
        'active_case_record_id',
        'previous_status',
        'linked_by',
        'linked_at',
        'unlinked_by',
        'unlinked_at',
    ];

    protected function casts(): array
    {
        return [
            'previous_status' => CaseStatus::class,
            'linked_at' => 'immutable_datetime',
            'unlinked_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (JobCaseLink $link): void {
            $status = JobSheet::query()->whereKey($link->job_sheet_id)->value('status');
            $status = $status instanceof JobStatus ? $status : JobStatus::tryFrom((string) $status);
            $isCurrentJob = in_array($status, [JobStatus::Active, JobStatus::PendingAcceptance], true);

            $link->active_case_record_id = $link->unlinked_at === null && $isCurrentJob
                ? $link->case_record_id
                : null;
        });
    }

    /** @return BelongsTo<JobSheet, $this> */
    public function jobSheet(): BelongsTo
    {
        return $this->belongsTo(JobSheet::class);
    }

    /** @return BelongsTo<CaseRecord, $this> */
    public function caseRecord(): BelongsTo
    {
        return $this->belongsTo(CaseRecord::class);
    }

    /** @return BelongsTo<User, $this> */
    public function linker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'linked_by');
    }

    /** @return BelongsTo<User, $this> */
    public function unlinker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'unlinked_by');
    }
}
