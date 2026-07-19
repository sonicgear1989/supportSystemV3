<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property string $public_id
 * @property string $ip_address
 * @property int $failure_count
 * @property CarbonImmutable|null $window_started_at
 * @property CarbonImmutable|null $alerted_at
 * @property CarbonImmutable|null $blocked_at
 * @property CarbonImmutable|null $blocked_until
 * @property string|null $block_source
 * @property string|null $block_reason
 * @property int|null $blocked_by
 * @property CarbonImmutable|null $released_at
 * @property int|null $released_by
 * @property string|null $release_reason
 */
class LoginIpState extends Model
{
    use HasPublicId;

    protected $fillable = [
        'public_id',
        'ip_address',
        'failure_count',
        'window_started_at',
        'alerted_at',
        'blocked_at',
        'blocked_until',
        'block_source',
        'block_reason',
        'blocked_by',
        'released_at',
        'released_by',
        'release_reason',
    ];

    protected function casts(): array
    {
        return [
            'failure_count' => 'integer',
            'window_started_at' => 'immutable_datetime',
            'alerted_at' => 'immutable_datetime',
            'blocked_at' => 'immutable_datetime',
            'blocked_until' => 'immutable_datetime',
            'released_at' => 'immutable_datetime',
        ];
    }

    public function isBlocked(?CarbonInterface $at = null): bool
    {
        $at ??= now();

        return $this->released_at === null
            && $this->blocked_until !== null
            && $this->blocked_until->isAfter($at);
    }

    /** @return HasOne<LoginAttempt, $this> */
    public function latestAttempt(): HasOne
    {
        return $this->hasOne(LoginAttempt::class, 'ip_address', 'ip_address')->latestOfMany();
    }

    /** @return HasMany<LoginAttempt, $this> */
    public function attempts(): HasMany
    {
        return $this->hasMany(LoginAttempt::class, 'ip_address', 'ip_address');
    }

    /** @return BelongsTo<User, $this> */
    public function blocker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'blocked_by')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function releaser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'released_by')->withTrashed();
    }
}
