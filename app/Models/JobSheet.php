<?php

namespace App\Models;

use App\Domain\JobSheets\Billing\BillingCalculator;
use App\Domain\JobSheets\Billing\BillingSummary;
use App\Domain\JobSheets\Enums\JobStatus;
use App\Domain\JobSheets\Enums\ServiceType;
use App\Models\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Database\Factories\JobSheetFactory;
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
 * @property string $job_number
 * @property JobStatus $status
 * @property ServiceType $service_type
 * @property CarbonImmutable|null $service_at
 * @property CarbonImmutable|null $acceptance_requested_at
 * @property CarbonImmutable|null $accepted_at
 * @property CarbonImmutable|null $cancelled_at
 * @property int $actual_minutes
 * @property int $billable_minutes
 * @property int $discount_minutes
 * @property string|null $discount_reason
 * @property string|null $remarks
 * @property int $lock_version
 * @property int|null $engineer_id
 * @property int|null $acceptance_requested_by
 * @property string $customer_name
 * @property-read User|null $engineer
 * @property-read Collection<int, CaseRecord> $linkedCases
 */
class JobSheet extends Model
{
    /** @use HasFactory<JobSheetFactory> */
    use HasFactory, HasPublicId, SoftDeletes;

    protected $fillable = [
        'legacy_id',
        'job_number',
        'customer_id',
        'contact_id',
        'engineer_id',
        'customer_name',
        'contact_name',
        'address',
        'email',
        'phone',
        'service_at',
        'service_type',
        'status',
        'remarks',
        'actual_minutes',
        'billable_minutes',
        'discount_minutes',
        'discount_reason',
        'acceptance_requested_at',
        'acceptance_requested_by',
        'accepted_at',
        'accepted_by',
        'cancelled_at',
        'cancelled_by',
        'cancellation_reason',
        'created_by',
        'updated_by',
        'lock_version',
    ];

    protected function casts(): array
    {
        return [
            'service_at' => 'immutable_datetime',
            'service_type' => ServiceType::class,
            'status' => JobStatus::class,
            'actual_minutes' => 'integer',
            'billable_minutes' => 'integer',
            'discount_minutes' => 'integer',
            'acceptance_requested_at' => 'immutable_datetime',
            'accepted_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
            'lock_version' => 'integer',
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
    public function engineer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'engineer_id');
    }

    /** @return BelongsTo<User, $this> */
    public function acceptanceRequester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acceptance_requested_by');
    }

    /** @return BelongsTo<User, $this> */
    public function acceptor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'accepted_by');
    }

    /** @return BelongsTo<User, $this> */
    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    /** @return HasMany<JobCaseLink, $this> */
    public function caseLinks(): HasMany
    {
        return $this->hasMany(JobCaseLink::class);
    }

    /** @return HasMany<JobCaseLink, $this> */
    public function activeCaseLinks(): HasMany
    {
        return $this->caseLinks()->whereNull('unlinked_at');
    }

    /** @return BelongsToMany<CaseRecord, $this> */
    public function linkedCases(): BelongsToMany
    {
        return $this->belongsToMany(CaseRecord::class, 'job_case_links', 'job_sheet_id', 'case_record_id')
            ->wherePivotNull('unlinked_at')
            ->withPivot(['public_id', 'previous_status', 'linked_by', 'linked_at'])
            ->withTimestamps();
    }

    /** @return HasMany<TimeLog, $this> */
    public function timeLogs(): HasMany
    {
        return $this->hasMany(TimeLog::class)->latest('started_at');
    }

    /** @return HasMany<TimeLog, $this> */
    public function runningTimeLogs(): HasMany
    {
        return $this->hasMany(TimeLog::class)->whereNull('ended_at');
    }

    /** @return HasMany<JobTransition, $this> */
    public function transitions(): HasMany
    {
        return $this->hasMany(JobTransition::class)->latest('occurred_at');
    }

    /**
     * @param  Builder<JobSheet>  $query
     * @return Builder<JobSheet>
     */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', [JobStatus::Active->value, JobStatus::PendingAcceptance->value]);
    }

    /** @param Builder<JobSheet> $query */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if (! $user->canManage()) {
            $query->where('engineer_id', $user->getKey());
        }
    }

    public function billingSummary(): BillingSummary
    {
        return app(BillingCalculator::class)->calculate(
            $this->service_type,
            $this->actual_minutes,
            $this->discount_minutes,
            $this->discount_reason,
        );
    }
}
