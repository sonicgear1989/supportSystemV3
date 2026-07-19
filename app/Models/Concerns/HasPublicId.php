<?php

namespace App\Models\Concerns;

use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

trait HasPublicId
{
    public static function bootHasPublicId(): void
    {
        static::creating(function (Model $model): void {
            if (blank($model->getAttribute('public_id'))) {
                $model->setAttribute('public_id', (string) Str::ulid());
            }
        });

        static::updating(function (Model $model): void {
            if ($model->isDirty('public_id')) {
                throw new DomainException('Public IDs are immutable.');
            }
        });
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }
}
