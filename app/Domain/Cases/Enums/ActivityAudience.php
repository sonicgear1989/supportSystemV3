<?php

namespace App\Domain\Cases\Enums;

enum ActivityAudience: string
{
    case Customer = 'customer';
    case Internal = 'internal';

    public function label(): string
    {
        return match ($this) {
            self::Customer => 'Customer Reply',
            self::Internal => 'Internal Note',
        };
    }
}
