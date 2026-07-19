<?php

namespace App\Models;

use App\Domain\Identity\Enums\Role;
use App\Models\Concerns\HasPublicId;
use App\Support\ProfileAvatars;
use App\Support\ProfileWallpapers;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * @property int $id
 * @property string $public_id
 * @property string $username
 * @property string $name
 * @property string|null $email
 * @property string|null $avatar
 * @property string|null $wallpaper
 * @property Role $role
 * @property bool $is_active
 * @property string|null $legacy_password_hash
 * @property CarbonImmutable|null $legacy_password_upgraded_at
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasPublicId, Notifiable, SoftDeletes;

    protected $fillable = [
        'public_id',
        'legacy_id',
        'username',
        'name',
        'email',
        'avatar',
        'wallpaper',
        'password',
        'legacy_password_hash',
        'legacy_password_upgraded_at',
        'role',
        'is_active',
        'last_login_at',
    ];

    protected $hidden = [
        'password',
        'legacy_password_hash',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
            'legacy_password_upgraded_at' => 'immutable_datetime',
        ];
    }

    /** @param Builder<User> $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /** @return HasMany<Customer, $this> */
    public function preferredCustomers(): HasMany
    {
        return $this->hasMany(Customer::class, 'preferred_handler_id');
    }

    /** @return BelongsToMany<Customer, $this> */
    public function coveredCustomers(): BelongsToMany
    {
        return $this->belongsToMany(Customer::class, 'customer_engineer_coverage')
            ->withPivot(['public_id', 'assigned_by'])
            ->withTimestamps();
    }

    public function isActive(): bool
    {
        return $this->is_active && ! $this->trashed();
    }

    public function isAdmin(): bool
    {
        return $this->role->canAdminister();
    }

    public function canManage(): bool
    {
        return $this->role->canManage();
    }

    public function avatarUrl(): ?string
    {
        return ProfileAvatars::url($this->avatar);
    }

    public function wallpaperUrl(): string
    {
        return ProfileWallpapers::url($this->wallpaper);
    }
}
