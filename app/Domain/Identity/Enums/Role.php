<?php

namespace App\Domain\Identity\Enums;

enum Role: string
{
    case Admin = 'ADM';
    case Manager = 'MNG';
    case Engineer = 'ENG';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Admin',
            self::Manager => 'Manager',
            self::Engineer => 'Engineer',
        };
    }

    public function canAdminister(): bool
    {
        return $this === self::Admin;
    }

    public function canManage(): bool
    {
        return $this === self::Admin || $this === self::Manager;
    }
}
