<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use DomainException;
use Illuminate\Database\Eloquent\Model;

class LoginAttempt extends Model
{
    use HasPublicId;

    public const UPDATED_AT = null;

    protected $fillable = [
        'public_id',
        'ip_address',
        'attempted_username',
        'failure_reason',
        'user_agent',
    ];

    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new DomainException('Login attempts are append-only.'));
        static::deleting(fn (): never => throw new DomainException('Login attempts are append-only.'));
    }
}
