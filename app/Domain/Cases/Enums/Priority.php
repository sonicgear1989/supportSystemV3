<?php

namespace App\Domain\Cases\Enums;

enum Priority: string
{
    case Low = 'L';
    case Normal = 'N';
    case High = 'H';
    case Urgent = 'U';

    public function label(): string
    {
        return match ($this) {
            self::Low => 'Low',
            self::Normal => 'Normal',
            self::High => 'High',
            self::Urgent => 'Urgent',
        };
    }
}
