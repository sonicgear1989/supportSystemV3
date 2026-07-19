<?php

namespace App\Models;

use App\Domain\Cases\Enums\CaseStatus;
use App\Domain\Cases\Enums\Priority;
use App\Models\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Database\Factories\CaseRecordFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property string $public_id
 * @property int|null $legacy_id
 * @property string $case_number
 * @property string $title
 * @property CarbonImmutable $reported_at
 * @property Priority $priority
 * @property CaseStatus $status
 * @property int|null $handler_id
 * @property int|null $customer_id
 * @property int|null $contact_id
 * @property bool $customer_visible
 * @property CarbonImmutable|null $acknowledged_at
 * @property CarbonImmutable|null $closed_at
 * @property int $lock_version
 * @property string $customer_name
 * @property string|null $contact_name
 * @property-read User|null $handler
 */
class CaseRecord extends Model
{
    /** @use HasFactory<CaseRecordFactory> */
    use HasFactory, HasPublicId, SoftDeletes;

    protected $table = 'case_records';

    protected $guarded = ['id', 'public_id'];

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    protected function casts(): array
    {
        return [
            'reported_at' => 'immutable_datetime',
            'priority' => Priority::class,
            'status' => CaseStatus::class,
            'acknowledged_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
            'lock_version' => 'integer',
            'customer_visible' => 'boolean',
        ];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<Contact, $this> */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    /** @return BelongsTo<User, $this> */
    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handler_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** @return HasMany<CaseActivity, $this> */
    public function activities(): HasMany
    {
        return $this->hasMany(CaseActivity::class, 'case_id')->latest('created_at');
    }

    /** @return HasMany<CaseTransition, $this> */
    public function transitions(): HasMany
    {
        return $this->hasMany(CaseTransition::class, 'case_id')->latest('created_at');
    }

    /** @return HasMany<CaseFollower, $this> */
    public function followerRecords(): HasMany
    {
        return $this->hasMany(CaseFollower::class, 'case_id');
    }

    /** @return BelongsToMany<User, $this> */
    public function followers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'case_followers', 'case_id', 'user_id')
            ->withPivot(['public_id', 'followed_by', 'last_seen_at', 'created_at']);
    }

    /** @param Builder<CaseRecord> $query */
    public function scopeOpen(Builder $query): void
    {
        $query->where('status', '!=', CaseStatus::Closed->value);
    }

    /** @param Builder<CaseRecord> $query */
    public function scopeHandledBy(Builder $query, User $user): void
    {
        $query->where('handler_id', $user->getKey());
    }

    /** @param Builder<CaseRecord> $query */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if ($user->canManage()) {
            return;
        }

        $query->where(function (Builder $cases) use ($user): void {
            $cases->where('handler_id', $user->getKey())
                ->orWhereHas('followers', fn (Builder $followers) => $followers->whereKey($user->getKey()))
                ->orWhereHas('customer', fn (Builder $customers) => $customers
                    ->where('preferred_handler_id', $user->getKey())
                    ->orWhereHas('coverageEngineers', fn (Builder $engineers) => $engineers->whereKey($user->getKey())));
        });
    }

    /** @param Builder<CaseRecord> $query */
    public function scopeFollowedWithChangesFor(Builder $query, User $user): void
    {
        $query->whereHas('followerRecords', function (Builder $followers) use ($user): void {
            $followers
                ->where('user_id', $user->getKey())
                ->whereExists(function ($activities): void {
                    $activities->selectRaw('1')
                        ->from('case_activities')
                        ->whereColumn('case_activities.case_id', 'case_records.id')
                        ->whereRaw('case_activities.created_at > COALESCE(case_followers.last_seen_at, case_followers.created_at)');
                });
        });
    }

    public function isFollowedBy(User $user): bool
    {
        if ($this->relationLoaded('followers')) {
            /** @var Collection<int, User> $followers */
            $followers = $this->followers;

            return $followers->contains('id', $user->getKey());
        }

        return $this->followers()->whereKey($user->getKey())->exists();
    }
}
