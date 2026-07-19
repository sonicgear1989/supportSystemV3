<?php

namespace Tests\Feature\JobSheets;

use App\Domain\Cases\Enums\CaseStatus;
use App\Domain\JobSheets\Actions\AcceptJob;
use App\Domain\JobSheets\Actions\CancelJob;
use App\Domain\JobSheets\Actions\LinkCaseToJob;
use App\Domain\JobSheets\Actions\RequestJobAcceptance;
use App\Domain\JobSheets\Actions\StartJobTimer;
use App\Domain\JobSheets\Actions\StopJobTimer;
use App\Domain\JobSheets\Actions\UnlinkCaseFromJob;
use App\Domain\JobSheets\Enums\JobStatus;
use App\Domain\JobSheets\Exceptions\JobInvariantViolation;
use App\Models\CaseRecord;
use App\Models\Customer;
use App\Models\JobSheet;
use App\Models\TimeLog;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class JobLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_linking_moves_a_case_to_in_progress_and_unlinking_restores_its_previous_state(): void
    {
        $actor = User::factory()->manager()->create();
        $customer = Customer::factory()->create();
        $case = CaseRecord::factory()->for($customer)->status(CaseStatus::PendingCustomer)->create();
        $job = JobSheet::factory()->for($customer)->create();

        $link = app(LinkCaseToJob::class)($actor, $job, $case, $job->lock_version);

        $this->assertSame(CaseStatus::PendingCustomer, $link->previous_status);
        $this->assertSame(CaseStatus::InProgress, $case->fresh()->status);
        $this->assertDatabaseHas('job_case_links', [
            'job_sheet_id' => $job->getKey(),
            'case_record_id' => $case->getKey(),
            'unlinked_at' => null,
        ]);

        $job->refresh();
        app(UnlinkCaseFromJob::class)($actor, $job, $case, $job->lock_version);

        $this->assertSame(CaseStatus::PendingCustomer, $case->fresh()->status);
        $this->assertNotNull($link->fresh()->unlinked_at);
    }

    public function test_acceptance_request_refuses_a_running_timer_and_does_not_stop_it(): void
    {
        $actor = User::factory()->manager()->create();
        $customer = Customer::factory()->create();
        $case = CaseRecord::factory()->for($customer)->status(CaseStatus::OnHold)->create();
        $job = JobSheet::factory()->for($customer)->create();

        app(LinkCaseToJob::class)($actor, $job, $case, $job->lock_version);
        $case->refresh()->forceFill(['status' => CaseStatus::OnHold])->save();
        $job->refresh();
        app(StartJobTimer::class)($actor, $job, $job->lock_version, now()->subMinutes(15));
        $job->refresh();

        try {
            app(RequestJobAcceptance::class)($actor, $job, $job->lock_version);
            $this->fail('The request should be blocked while a timer is running.');
        } catch (JobInvariantViolation $exception) {
            $this->assertStringContainsString('explicitly', $exception->getMessage());
        }

        $this->assertDatabaseHas('time_logs', [
            'job_sheet_id' => $job->getKey(),
            'running_user_id' => $actor->getKey(),
            'ended_at' => null,
        ]);
        $this->assertSame(JobStatus::Active, $job->fresh()->status);
    }

    public function test_accepting_a_ready_job_closes_only_linked_complete_cases(): void
    {
        $actor = User::factory()->manager()->create();
        $customer = Customer::factory()->create();
        $waitingCase = CaseRecord::factory()->for($customer)->status(CaseStatus::Pending)->create();
        $completeCase = CaseRecord::factory()->for($customer)->status(CaseStatus::Complete)->create();
        $job = JobSheet::factory()->for($customer)->create();

        app(LinkCaseToJob::class)($actor, $job, $waitingCase, $job->lock_version);
        $job->refresh();
        app(LinkCaseToJob::class)($actor, $job, $completeCase, $job->lock_version);
        $waitingCase->refresh()->forceFill(['status' => CaseStatus::Pending])->save();
        $completeCase->refresh()->forceFill(['status' => CaseStatus::Complete])->save();

        $job->refresh();
        $startedAt = CarbonImmutable::parse('2026-07-13 10:00', 'Asia/Kuala_Lumpur');
        $endedAt = CarbonImmutable::parse('2026-07-13 11:01', 'Asia/Kuala_Lumpur');
        app(StartJobTimer::class)($actor, $job, $job->lock_version, $startedAt);
        $job->refresh();
        app(StopJobTimer::class)($actor, $job, $job->lock_version, $endedAt, 'Resolved and verified.');
        $job->refresh();
        $job = app(RequestJobAcceptance::class)($actor, $job, $job->lock_version);
        $job = app(AcceptJob::class)($actor, $job, $job->lock_version);

        $this->assertSame(JobStatus::Accepted, $job->status);
        $this->assertSame(CaseStatus::Pending, $waitingCase->fresh()->status);
        $this->assertSame(CaseStatus::Closed, $completeCase->fresh()->status);
        $this->assertNotNull($completeCase->fresh()->closed_at);
        $this->assertGreaterThanOrEqual(90, $job->billable_minutes);
    }

    public function test_out_of_hours_work_is_counted_as_actual_time_and_can_satisfy_acceptance(): void
    {
        $actor = User::factory()->manager()->create();
        $customer = Customer::factory()->create();
        $case = CaseRecord::factory()->for($customer)->status(CaseStatus::OnHold)->create();
        $job = JobSheet::factory()->for($customer)->create();

        app(LinkCaseToJob::class)($actor, $job, $case, $job->lock_version);
        $case->refresh()->forceFill(['status' => CaseStatus::OnHold])->save();
        $job->refresh();

        $startedAt = CarbonImmutable::parse('2026-07-12 10:00', 'Asia/Kuala_Lumpur');
        $endedAt = CarbonImmutable::parse('2026-07-12 11:00', 'Asia/Kuala_Lumpur');
        app(StartJobTimer::class)($actor, $job, $job->lock_version, $startedAt);
        $job->refresh();
        $log = app(StopJobTimer::class)($actor, $job, $job->lock_version, $endedAt, 'Emergency Sunday check.');

        $this->assertSame(60, $log->duration_minutes);
        $this->assertSame(60, $job->fresh()->actual_minutes);
        $this->assertSame(60, $job->fresh()->billable_minutes);

        $job->refresh();
        $job = app(RequestJobAcceptance::class)($actor, $job, $job->lock_version);
        $this->assertSame(JobStatus::PendingAcceptance, $job->status);
    }

    public function test_cancellation_is_blocked_while_any_case_is_linked(): void
    {
        $actor = User::factory()->manager()->create();
        $customer = Customer::factory()->create();
        $case = CaseRecord::factory()->for($customer)->create();
        $job = JobSheet::factory()->for($customer)->create();

        app(LinkCaseToJob::class)($actor, $job, $case, $job->lock_version);
        $job->refresh();

        $this->expectException(JobInvariantViolation::class);
        app(CancelJob::class)($actor, $job, $job->lock_version, 'Duplicate visit.');
    }

    public function test_a_user_can_only_have_one_running_timer_across_jobs(): void
    {
        $actor = User::factory()->create();
        $first = JobSheet::factory()->create(['engineer_id' => $actor->getKey()]);
        $second = JobSheet::factory()->create(['engineer_id' => $actor->getKey()]);

        app(StartJobTimer::class)($actor, $first, $first->lock_version);

        $this->expectException(JobInvariantViolation::class);
        app(StartJobTimer::class)($actor, $second, $second->lock_version);

        $this->assertSame(1, TimeLog::query()->where('running_user_id', $actor->getKey())->count());
    }
}
