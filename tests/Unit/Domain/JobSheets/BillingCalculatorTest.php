<?php

namespace Tests\Unit\Domain\JobSheets;

use App\Domain\JobSheets\Billing\BillingCalculator;
use App\Domain\JobSheets\Enums\ServiceType;
use App\Domain\JobSheets\Exceptions\JobInvariantViolation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class BillingCalculatorTest extends TestCase
{
    #[DataProvider('billingCases')]
    public function test_it_applies_service_minimums_and_half_hour_rounding(
        ServiceType $type,
        int $actual,
        int $rounded,
    ): void {
        $summary = (new BillingCalculator)->calculate($type, $actual);

        $this->assertSame($actual, $summary->actualMinutes);
        $this->assertSame($type->minimumMinutes(), $summary->minimumMinutes);
        $this->assertSame($rounded, $summary->roundedMinutes);
        $this->assertSame($rounded, $summary->billableMinutes);
    }

    /** @return array<string, array{ServiceType, int, int}> */
    public static function billingCases(): array
    {
        return [
            'remote minimum' => [ServiceType::Remote, 1, 60],
            'remote rounds up' => [ServiceType::Remote, 61, 90],
            'onsite minimum' => [ServiceType::Onsite, 25, 120],
            'onsite rounds above minimum' => [ServiceType::Onsite, 121, 150],
        ];
    }

    public function test_discount_is_subtracted_in_minutes_and_requires_a_reason(): void
    {
        $summary = (new BillingCalculator)->calculate(ServiceType::Remote, 74, 15, 'Goodwill adjustment');

        $this->assertSame(59, $summary->adjustedMinutes);
        $this->assertSame(60, $summary->roundedMinutes);
        $this->assertSame(60, $summary->billableMinutes);

        $this->expectException(JobInvariantViolation::class);
        (new BillingCalculator)->calculate(ServiceType::Remote, 74, 15);
    }

    public function test_discount_cannot_exceed_actual_minutes(): void
    {
        $this->expectException(JobInvariantViolation::class);
        (new BillingCalculator)->calculate(ServiceType::Remote, 60, 61, 'Invalid over-discount');
    }
}
