<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Database\Factories\ContactFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property int $customer_id
 * @property int|null $default_customer_id
 * @property string $name
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $mobile
 * @property bool $is_default
 * @property bool $is_active
 * @property-read Customer $customer
 */
class Contact extends Model
{
    /** @use HasFactory<ContactFactory> */
    use HasFactory, HasPublicId, SoftDeletes;

    protected $fillable = [
        'public_id',
        'legacy_id',
        'customer_id',
        'default_customer_id',
        'name',
        'email',
        'phone',
        'mobile',
        'is_default',
        'is_active',
        'legacy_username',
        'legacy_password_present',
    ];

    protected $hidden = ['legacy_username', 'legacy_password_present'];

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
            'is_active' => 'boolean',
            'legacy_password_present' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Contact $contact): void {
            $contact->default_customer_id = $contact->is_default && $contact->deleted_at === null
                ? $contact->customer_id
                : null;
        });

        static::deleting(function (Contact $contact): void {
            if (! $contact->isForceDeleting()) {
                $contact->forceFill(['default_customer_id' => null])->saveQuietly();
            }
        });
    }

    /** @param Builder<Contact> $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }
}
