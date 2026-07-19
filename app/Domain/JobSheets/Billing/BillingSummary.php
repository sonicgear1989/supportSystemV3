<?php

namespace App\Domain\JobSheets\Billing;

final readonly class BillingSummary
{
    public function __construct(
        public int $actualMinutes,
        public int $adjustedMinutes,
        public int $minimumMinutes,
        public int $roundedMinutes,
        public int $discountMinutes,
        public int $billableMinutes,
    ) {}
}
