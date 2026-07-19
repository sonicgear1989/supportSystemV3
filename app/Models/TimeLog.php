<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $public_id
 * @property int|null $legacy_id
 * @property int $job_sheet_id
 * @property int $user_id
 * @property CarbonImmutable $started_at
 * @property CarbonImmutable|null $ended_at
 * @property int|null $duration_minutes
 * @property-read JobSheet $jobSheet
 */
class TimeLog extends Model
{
    use HasPublicId;

    protected $fillable = [
        'legacy_id',
        'job_sheet_id',
        'user_id',
        'running_user_id',
        'started_at',
        'ended_at',
        'duration_minutes',
        'remark',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'immutable_datetime',
            'ended_at' => 'immutable_datetime',
            'duration_minutes' => 'integer',
        ];
    }

    /** @return BelongsTo<JobSheet, $this> */
    public function jobSheet(): BelongsTo
    {
        return $this->belongsTo(JobSheet::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isRunning(): bool
    {
        return $this->ended_at === null;
    }
}
