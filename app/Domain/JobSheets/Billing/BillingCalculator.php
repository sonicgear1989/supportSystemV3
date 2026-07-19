<?php

namespace App\Domain\JobSheets\Billing;

use App\Domain\JobSheets\Enums\ServiceType;
use App\Domain\JobSheets\Exceptions\JobInvariantViolation;

final class BillingCalculator
{
    private const ROUNDING_MINUTES = 30;

    public function calculate(
        ServiceType $serviceType,
        int $actualMinutes,
        int $discountMinutes = 0,
        ?string $discountReason = null,
    ): BillingSummary {
        if ($actualMinutes < 0 || $discountMinutes < 0) {
            throw new JobInvariantViolation('Time and discount minutes cannot be negative.');
        }

        if ($discountMinutes > 0 && blank($discountReason)) {
            throw new JobInvariantViolation('A discount reason is required when discount minutes are applied.');
        }

        if ($discountMinutes > $actualMinutes) {
            throw new JobInvariantViolation('Discount minutes cannot exceed the actual service minutes.');
        }

        $minimum = $serviceType->minimumMinutes();
        $adjusted = $actualMinutes - $discountMinutes;
        $rounded = (int) (ceil(max($adjusted, $minimum) / self::ROUNDING_MINUTES) * self::ROUNDING_MINUTES);

        return new BillingSummary(
            actualMinutes: $actualMinutes,
            adjustedMinutes: $adjusted,
            minimumMinutes: $minimum,
            roundedMinutes: $rounded,
            discountMinutes: $discountMinutes,
            billableMinutes: $rounded,
        );
    }
}
