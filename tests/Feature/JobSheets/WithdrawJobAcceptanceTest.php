<?php

namespace Tests\Feature\JobSheets;

use App\Domain\JobSheets\Actions\WithdrawJobAcceptance;
use App\Domain\JobSheets\Enums\JobStatus;
use App\Models\JobSheet;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class WithdrawJobAcceptanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_requester_can_withdraw_acceptance_and_reopen_the_job_for_editing(): void
    {
        $engineer = User::factory()->create();
        $requestedAt = now()->subMinutes(15);
        $job = JobSheet::factory()
            ->for($engineer, 'engineer')
            ->status(JobStatus::PendingAcceptance)
            ->create([
                'acceptance_requested_at' => $requestedAt,
                'acceptance_requested_by' => $engineer->getKey(),
            ]);

        $withdrawn = app(WithdrawJobAcceptance::class)(
            $engineer,
            $job,
            $job->lock_version,
        );

        $this->assertSame(JobStatus::Active, $withdrawn->status);
        $this->assertNull($withdrawn->acceptance_requested_at);
        $this->assertNull($withdrawn->acceptance_requested_by);
        $this->assertSame(2, $withdrawn->lock_version);
        $this->assertDatabaseHas('job_transitions', [
            'job_sheet_id' => $job->getKey(),
            'from_status' => JobStatus::PendingAcceptance->value,
            'to_status' => JobStatus::Active->value,
            'event' => 'job.acceptance_withdrawn',
            'actor_id' => $engineer->getKey(),
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'job.acceptance_withdrawn',
            'auditable_id' => $job->getKey(),
        ]);
    }

    public function test_unrelated_engineer_cannot_withdraw_an_acceptance_request(): void
    {
        $requester = User::factory()->create();
        $otherEngineer = User::factory()->create();
        $job = JobSheet::factory()
            ->for($requester, 'engineer')
            ->status(JobStatus::PendingAcceptance)
            ->create([
                'acceptance_requested_at' => now(),
                'acceptance_requested_by' => $requester->getKey(),
            ]);

        try {
            app(WithdrawJobAcceptance::class)(
                $otherEngineer,
                $job,
                $job->lock_version,
            );
            $this->fail('An unrelated engineer must not withdraw an acceptance request.');
        } catch (AuthorizationException) {
            // Expected.
        }

        $job->refresh();
        $this->assertSame(JobStatus::PendingAcceptance, $job->status);
        $this->assertSame($requester->getKey(), $job->acceptance_requested_by);
        $this->assertSame(1, $job->lock_version);
        $this->assertDatabaseMissing('job_transitions', [
            'job_sheet_id' => $job->getKey(),
            'event' => 'job.acceptance_withdrawn',
        ]);
    }

    #[DataProvider('terminalStatuses')]
    public function test_terminal_job_cannot_be_withdrawn(JobStatus $status): void
    {
        $manager = User::factory()->manager()->create();
        $job = JobSheet::factory()
            ->status($status)
            ->create([
                'acceptance_requested_at' => now()->subHour(),
                'acceptance_requested_by' => $manager->getKey(),
            ]);

        try {
            app(WithdrawJobAcceptance::class)(
                $manager,
                $job,
                $job->lock_version,
            );
            $this->fail('A terminal job must not return to Active through withdrawal.');
        } catch (AuthorizationException) {
            // Expected: terminal states fail the withdrawal policy before mutation.
        }

        $job->refresh();
        $this->assertSame($status, $job->status);
        $this->assertSame(1, $job->lock_version);
        $this->assertDatabaseMissing('job_transitions', [
            'job_sheet_id' => $job->getKey(),
            'event' => 'job.acceptance_withdrawn',
        ]);
    }

    /** @return iterable<string, array{JobStatus}> */
    public static function terminalStatuses(): iterable
    {
        yield 'accepted' => [JobStatus::Accepted];
        yield 'cancelled' => [JobStatus::Cancelled];
    }
}
