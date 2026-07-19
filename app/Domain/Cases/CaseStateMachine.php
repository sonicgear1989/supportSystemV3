<?php

namespace App\Domain\Cases;

use App\Domain\Cases\Enums\CaseStatus;

class CaseStateMachine
{
    /** @return list<CaseStatus> */
    public function allowedTargets(CaseStatus $from): array
    {
        return match ($from) {
            CaseStatus::Open => [CaseStatus::Acknowledged, CaseStatus::InProgress],
            CaseStatus::Acknowledged => [
                CaseStatus::InProgress,
                CaseStatus::OnHold,
                CaseStatus::PendingCustomer,
                CaseStatus::Pending,
                CaseStatus::Complete,
            ],
            CaseStatus::InProgress => [
                CaseStatus::OnHold,
                CaseStatus::PendingCustomer,
                CaseStatus::Pending,
                CaseStatus::Complete,
            ],
            CaseStatus::OnHold, CaseStatus::PendingCustomer, CaseStatus::Pending => [
                CaseStatus::InProgress,
                CaseStatus::Complete,
            ],
            CaseStatus::Complete => [CaseStatus::InProgress, CaseStatus::Closed],
            CaseStatus::Closed => [CaseStatus::InProgress],
        };
    }

    public function allows(CaseStatus $from, CaseStatus $to): bool
    {
        return in_array($to, $this->allowedTargets($from), true);
    }

    public function requiresReason(CaseStatus $from, CaseStatus $to): bool
    {
        return $to === CaseStatus::OnHold
            || $to === CaseStatus::Closed
            || $from === CaseStatus::Closed;
    }
}
