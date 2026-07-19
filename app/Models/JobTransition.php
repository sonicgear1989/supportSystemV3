<?php

namespace App\Models;

use App\Domain\JobSheets\Enums\JobStatus;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JobTransition extends Model
{
    use HasPublicId;

    public $timestamps = false;

    protected $fillable = [
        'job_sheet_id',
        'from_status',
        'to_status',
        'event',
        'actor_id',
        'reason',
        'metadata',
        'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'from_status' => JobStatus::class,
            'to_status' => JobStatus::class,
            'metadata' => 'array',
            'occurred_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<JobSheet, $this> */
    public function jobSheet(): BelongsTo
    {
        return $this->belongsTo(JobSheet::class);
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
