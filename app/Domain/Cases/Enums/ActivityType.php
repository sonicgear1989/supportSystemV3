<?php

namespace App\Domain\Cases\Enums;

enum ActivityType: string
{
    case CustomerReply = 'customer_reply';
    case InternalNote = 'internal_note';
    case System = 'system';

    public function label(): string
    {
        return match ($this) {
            self::CustomerReply => 'Customer Reply',
            self::InternalNote => 'Internal Note',
            self::System => 'System Activity',
        };
    }
}
