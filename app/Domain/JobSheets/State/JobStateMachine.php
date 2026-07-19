<?php

namespace App\Domain\JobSheets\State;

use App\Domain\JobSheets\Enums\JobStatus;
use App\Domain\JobSheets\Exceptions\JobInvariantViolation;

final class JobStateMachine
{
    /**
     * @var array<string, list<JobStatus>>
     */
    private const TRANSITIONS = [
        JobStatus::Active->value => [JobStatus::PendingAcceptance, JobStatus::Cancelled],
        JobStatus::PendingAcceptance->value => [JobStatus::Active, JobStatus::Accepted],
        JobStatus::Accepted->value => [],
        JobStatus::Cancelled->value => [],
    ];

    public function assertCanTransition(JobStatus $from, JobStatus $to): void
    {
        if (! in_array($to, self::TRANSITIONS[$from->value], true)) {
            throw new JobInvariantViolation("A job cannot move from {$from->label()} to {$to->label()}.");
        }
    }

    public function assertEditable(JobStatus $status): void
    {
        if ($status !== JobStatus::Active) {
            throw new JobInvariantViolation('Only an active job can be changed.');
        }
    }
}
