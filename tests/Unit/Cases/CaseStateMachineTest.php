<?php

namespace Tests\Unit\Cases;

use App\Domain\Cases\CaseStateMachine;
use App\Domain\Cases\Enums\CaseStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CaseStateMachineTest extends TestCase
{
    #[DataProvider('transitionProvider')]
    public function test_transition_matrix(CaseStatus $from, CaseStatus $to, bool $allowed): void
    {
        $this->assertSame($allowed, (new CaseStateMachine)->allows($from, $to));
    }

    /** @return array<string, array{CaseStatus, CaseStatus, bool}> */
    public static function transitionProvider(): array
    {
        return [
            'new work is acknowledged' => [CaseStatus::Open, CaseStatus::Acknowledged, true],
            'open cannot jump to complete' => [CaseStatus::Open, CaseStatus::Complete, false],
            'work can wait for customer' => [CaseStatus::InProgress, CaseStatus::PendingCustomer, true],
            'complete can close' => [CaseStatus::Complete, CaseStatus::Closed, true],
            'closed work can reopen' => [CaseStatus::Closed, CaseStatus::InProgress, true],
            'closed cannot become pending' => [CaseStatus::Closed, CaseStatus::Pending, false],
        ];
    }
}
