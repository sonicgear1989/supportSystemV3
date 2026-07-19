<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property string $public_id
 * @property string $name
 * @property string|null $address
 * @property string|null $phone
 * @property bool $is_active
 */
class Customer extends Model
{
    /** @use HasFactory<CustomerFactory> */
    use HasFactory, HasPublicId, SoftDeletes;

    protected $fillable = [
        'public_id',
        'legacy_id',
        'group_id',
        'name',
        'address',
        'phone',
        'preferred_handler_id',
        'suspension_message',
        'is_active',
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** @param Builder<Customer> $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /** @param Builder<Customer> $query */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if ($user->canManage()) {
            return;
        }

        $query->where(function (Builder $customers) use ($user): void {
            $customers->where('preferred_handler_id', $user->getKey())
                ->orWhereHas('coverageEngineers', fn (Builder $engineers) => $engineers->whereKey($user->getKey()))
                ->orWhereHas('cases', fn (Builder $cases) => $cases->where('handler_id', $user->getKey()))
                ->orWhereHas('jobSheets', fn (Builder $jobs) => $jobs->where('engineer_id', $user->getKey()));
        });
    }

    /** @return BelongsTo<CustomerGroup, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(CustomerGroup::class, 'group_id')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function preferredHandler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'preferred_handler_id')->withTrashed();
    }

    /** @return HasMany<Contact, $this> */
    public function contacts(): HasMany
    {
        return $this->hasMany(Contact::class);
    }

    /** @return HasOne<Contact, $this> */
    public function defaultContact(): HasOne
    {
        return $this->hasOne(Contact::class)->where('is_default', true);
    }

    /** @return HasMany<CustomerNote, $this> */
    public function notes(): HasMany
    {
        return $this->hasMany(CustomerNote::class)->latest();
    }

    /** @return BelongsToMany<User, $this> */
    public function coverageEngineers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'customer_engineer_coverage')
            ->withPivot(['public_id', 'assigned_by'])
            ->withTimestamps();
    }

    /** @return HasMany<CaseRecord, $this> */
    public function cases(): HasMany
    {
        return $this->hasMany(CaseRecord::class);
    }

    /** @return HasMany<JobSheet, $this> */
    public function jobSheets(): HasMany
    {
        return $this->hasMany(JobSheet::class);
    }
}
