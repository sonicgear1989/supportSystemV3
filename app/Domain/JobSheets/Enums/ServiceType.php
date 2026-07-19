<?php

namespace App\Domain\JobSheets\Enums;

enum ServiceType: string
{
    case Onsite = 'O';
    case Remote = 'R';

    public function label(): string
    {
        return match ($this) {
            self::Onsite => 'On-Site',
            self::Remote => 'Remote',
        };
    }

    public function minimumMinutes(): int
    {
        return match ($this) {
            self::Onsite => 120,
            self::Remote => 60,
        };
    }
}
