<?php

namespace App\Domain\JobSheets\Actions;

use App\Domain\JobSheets\Enums\JobStatus;
use App\Domain\JobSheets\State\JobMutation;
use App\Domain\JobSheets\State\JobStateMachine;
use App\Models\JobSheet;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final readonly class WithdrawJobAcceptance
{
    public function __construct(
        private JobStateMachine $stateMachine,
        private JobMutation $mutation,
    ) {}

    public function __invoke(User $actor, JobSheet $job, int $expectedJobVersion): JobSheet
    {
        Gate::forUser($actor)->authorize('withdrawAcceptance', $job);

        return DB::transaction(function () use ($actor, $job, $expectedJobVersion): JobSheet {
            $locked = $this->mutation->lock($job, $expectedJobVersion);
            Gate::forUser($actor)->authorize('withdrawAcceptance', $locked);
            $this->stateMachine->assertCanTransition($locked->status, JobStatus::Active);

            $from = $locked->status;
            $this->mutation->update($locked, $actor, [
                'status' => JobStatus::Active,
                'acceptance_requested_at' => null,
                'acceptance_requested_by' => null,
            ]);
            $this->mutation->transition(
                $locked,
                $actor,
                $from,
                JobStatus::Active,
                'job.acceptance_withdrawn',
            );

            return $locked->fresh() ?? $locked;
        });
    }
}
