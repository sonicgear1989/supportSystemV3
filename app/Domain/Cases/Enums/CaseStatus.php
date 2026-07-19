<?php

namespace App\Domain\Cases\Enums;

enum CaseStatus: string
{
    case Open = 'OP';
    case Acknowledged = 'AK';
    case InProgress = 'IP';
    case OnHold = 'PS';
    case PendingCustomer = 'PC';
    case Pending = 'PD';
    case Complete = 'CO';
    case Closed = 'CL';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Open',
            self::Acknowledged => 'Acknowledged',
            self::InProgress => 'In Progress',
            self::OnHold => 'On Hold',
            self::PendingCustomer => 'Waiting For Customer',
            self::Pending => 'Pending',
            self::Complete => 'Complete',
            self::Closed => 'Closed',
        };
    }

    public function isClosed(): bool
    {
        return $this === self::Closed;
    }

    public function isOpen(): bool
    {
        return ! $this->isClosed();
    }
}
