<?php

namespace App\Domain\JobSheets\Enums;

enum JobStatus: string
{
    case Active = 'D';
    case PendingAcceptance = 'P';
    case Accepted = 'CL';
    case Cancelled = 'CC';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Active',
            self::PendingAcceptance => 'Pending Acceptance',
            self::Accepted => 'Accepted',
            self::Cancelled => 'Cancelled',
        };
    }

    public function isTerminal(): bool
    {
        return in_array($this, [self::Accepted, self::Cancelled], true);
    }
}
