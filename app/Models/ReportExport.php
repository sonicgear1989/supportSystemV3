<?php

namespace App\Models;

use App\Domain\Reporting\Enums\ReportType;
use App\Models\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $public_id
 * @property ReportType $type
 * @property array{from: string, to: string} $filters
 * @property int $requested_by
 * @property string $status
 * @property string|null $disk
 * @property string|null $path
 * @property string|null $original_name
 * @property string|null $mime_type
 * @property CarbonImmutable|null $expires_at
 */
class ReportExport extends Model
{
    use HasPublicId;

    protected $fillable = [
        'public_id',
        'type',
        'filters',
        'requested_by',
        'status',
        'disk',
        'path',
        'original_name',
        'mime_type',
        'failure_message',
        'started_at',
        'completed_at',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'type' => ReportType::class,
            'filters' => 'array',
            'started_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by')->withTrashed();
    }

    public function isReady(): bool
    {
        return $this->status === 'ready' && filled($this->path) && ! $this->isExpired();
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }
}
