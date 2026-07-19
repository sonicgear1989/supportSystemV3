<?php

namespace Tests\Unit\Domain\JobSheets;

use App\Domain\JobSheets\Enums\JobStatus;
use App\Domain\JobSheets\Exceptions\JobInvariantViolation;
use App\Domain\JobSheets\State\JobStateMachine;
use PHPUnit\Framework\TestCase;

class JobStateMachineTest extends TestCase
{
    public function test_supported_lifecycle_transitions_are_explicit(): void
    {
        $machine = new JobStateMachine;

        $machine->assertCanTransition(JobStatus::Active, JobStatus::PendingAcceptance);
        $machine->assertCanTransition(JobStatus::PendingAcceptance, JobStatus::Accepted);
        $machine->assertCanTransition(JobStatus::Active, JobStatus::Cancelled);

        $this->addToAssertionCount(3);
    }

    public function test_terminal_jobs_cannot_transition_again(): void
    {
        $this->expectException(JobInvariantViolation::class);
        (new JobStateMachine)->assertCanTransition(JobStatus::Accepted, JobStatus::Active);
    }
}
