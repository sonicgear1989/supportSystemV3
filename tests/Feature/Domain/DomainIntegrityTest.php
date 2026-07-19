<?php

namespace Tests\Feature\Domain;

use App\Domain\Cases\Actions\ArchiveCase;
use App\Domain\Cases\Actions\MarkFollowedCaseSeen;
use App\Domain\Cases\Actions\RestoreCase;
use App\Domain\Cases\Actions\ToggleCaseFollower;
use App\Domain\Cases\Enums\ActivityAudience;
use App\Domain\Cases\Enums\ActivityType;
use App\Domain\Cases\Enums\CaseStatus;
use App\Domain\JobSheets\Actions\AcceptJob;
use App\Domain\JobSheets\Actions\ArchiveJob;
use App\Domain\JobSheets\Actions\ForceStopJobTimer;
use App\Domain\JobSheets\Actions\LinkCaseToJob;
use App\Domain\JobSheets\Actions\RequestJobAcceptance;
use App\Domain\JobSheets\Actions\RestoreJob;
use App\Domain\JobSheets\Actions\StartJobTimer;
use App\Domain\JobSheets\Actions\StopJobTimer;
use App\Domain\JobSheets\Enums\JobStatus;
use App\Domain\JobSheets\Exceptions\JobInvariantViolation;
use App\Models\AuditLog;
use App\Models\CaseActivity;
use App\Models\CaseRecord;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\CustomerNote;
use App\Models\JobCaseLink;
use App\Models\JobSheet;
use App\Models\User;
use App\Notifications\JobTimerForceStoppedNotification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class DomainIntegrityTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_case_can_only_belong_to_one_current_job(): void
    {
        $manager = User::factory()->manager()->create();
        $customer = Customer::factory()->create();
        $case = CaseRecord::factory()->for($customer)->create();
        $first = JobSheet::factory()->for($customer)->create();
        $second = JobSheet::factory()->for($customer)->create();

        app(LinkCaseToJob::class)($manager, $first, $case, $first->lock_version);

        $this->expectException(JobInvariantViolation::class);
        $this->expectExceptionMessage('Unlink this case');
        app(LinkCaseToJob::class)($manager, $second, $case->fresh(), $second->lock_version);
    }

    public function test_database_rejects_a_second_current_job_sentinel_for_the_same_case(): void
    {
        $manager = User::factory()->manager()->create();
        $customer = Customer::factory()->create();
        $case = CaseRecord::factory()->for($customer)->create();
        $first = JobSheet::factory()->for($customer)->create();
        $second = JobSheet::factory()->for($customer)->create();
        app(LinkCaseToJob::class)($manager, $first, $case, $first->lock_version);

        try {
            DB::table('job_case_links')->insert([
                'public_id' => (string) str()->ulid(),
                'job_sheet_id' => $second->getKey(),
                'case_record_id' => $case->getKey(),
                // Deliberately omitted: the database trigger must derive the sentinel.
                'previous_status' => CaseStatus::InProgress->value,
                'linked_by' => $manager->getKey(),
                'linked_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->fail('The database must derive and enforce the active-case sentinel.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('active_case_record_id', $exception->getMessage());
        }
    }

    public function test_acceptance_rechecks_readiness_after_the_request(): void
    {
        $manager = User::factory()->manager()->create();
        $customer = Customer::factory()->create();
        $case = CaseRecord::factory()->for($customer)->status(CaseStatus::OnHold)->create();
        $job = JobSheet::factory()->for($customer)->create();

        app(LinkCaseToJob::class)($manager, $job, $case, $job->lock_version);
        $case->refresh()->forceFill(['status' => CaseStatus::OnHold])->save();
        $job->refresh();
        app(StartJobTimer::class)($manager, $job, $job->lock_version, now()->subMinutes(20));
        $job->refresh();
        app(StopJobTimer::class)($manager, $job, $job->lock_version, now(), 'Ready for review.');
        $job = app(RequestJobAcceptance::class)($manager, $job->fresh(), $job->fresh()->lock_version);

        $case->refresh()->forceFill(['status' => CaseStatus::InProgress])->save();

        try {
            app(AcceptJob::class)($manager, $job, $job->lock_version);
            $this->fail('Acceptance must fail when readiness changes after review.');
        } catch (JobInvariantViolation $exception) {
            $this->assertStringContainsString('readiness changed', $exception->getMessage());
        }

        $this->assertSame(JobStatus::PendingAcceptance, $job->fresh()->status);
    }

    public function test_accepting_a_job_releases_the_current_job_guard_for_waiting_cases(): void
    {
        $manager = User::factory()->manager()->create();
        $customer = Customer::factory()->create();
        $case = CaseRecord::factory()->for($customer)->status(CaseStatus::OnHold)->create();
        $job = JobSheet::factory()->for($customer)->create();

        app(LinkCaseToJob::class)($manager, $job, $case, $job->lock_version);
        $case->refresh()->forceFill(['status' => CaseStatus::OnHold])->save();
        $job->refresh();
        app(StartJobTimer::class)($manager, $job, $job->lock_version, now()->subMinutes(10));
        $job->refresh();
        app(StopJobTimer::class)($manager, $job, $job->lock_version);
        $job = app(RequestJobAcceptance::class)($manager, $job->fresh(), $job->fresh()->lock_version);
        app(AcceptJob::class)($manager, $job, $job->lock_version);

        $this->assertNull(JobCaseLink::query()->where('job_sheet_id', $job->getKey())->value('active_case_record_id'));

        $nextJob = JobSheet::factory()->for($customer)->create();
        app(LinkCaseToJob::class)($manager, $nextJob, $case->fresh(), $nextJob->lock_version);
        $this->assertSame($case->getKey(), $nextJob->activeCaseLinks()->value('active_case_record_id'));
    }

    public function test_a_manager_can_force_stop_a_deactivated_engineers_timer_with_a_reason(): void
    {
        $engineer = User::factory()->create();
        $manager = User::factory()->manager()->create();
        $job = JobSheet::factory()->create(['engineer_id' => $engineer->getKey()]);
        $log = app(StartJobTimer::class)($engineer, $job, $job->lock_version, now()->subMinutes(12));
        $engineer->forceFill(['is_active' => false])->save();

        $job->refresh();
        $stopped = app(ForceStopJobTimer::class)(
            $manager,
            $job,
            $log,
            $job->lock_version,
            'Engineer account was deactivated.',
        );

        $this->assertNull($stopped->running_user_id);
        $this->assertNotNull($stopped->ended_at);
        $this->assertStringContainsString('Engineer account was deactivated.', (string) $stopped->remark);
        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $manager->getKey(),
            'action' => 'job.timer_force_stopped',
            'auditable_id' => $job->getKey(),
        ]);
    }

    public function test_closed_cases_and_terminal_jobs_can_be_archived_and_restored(): void
    {
        $manager = User::factory()->manager()->create();
        $admin = User::factory()->admin()->create();
        $case = CaseRecord::factory()->status(CaseStatus::Closed)->create();
        $job = JobSheet::factory()->create(['status' => JobStatus::Accepted]);

        app(ArchiveCase::class)($manager, $case);
        app(ArchiveJob::class)($manager, $job);
        $this->assertSoftDeleted($case);
        $this->assertSoftDeleted($job);

        app(RestoreCase::class)($admin, $case);
        app(RestoreJob::class)($admin, $job);
        $this->assertNotSoftDeleted($case);
        $this->assertNotSoftDeleted($job);
    }

    public function test_force_stopping_an_active_users_timer_notifies_its_owner(): void
    {
        Notification::fake();
        $engineer = User::factory()->create();
        $manager = User::factory()->manager()->create();
        $job = JobSheet::factory()->create(['engineer_id' => $engineer->getKey()]);
        $log = app(StartJobTimer::class)($engineer, $job, $job->lock_version, now()->subMinutes(8));

        $job->refresh();
        app(ForceStopJobTimer::class)(
            $manager,
            $job,
            $log,
            $job->lock_version,
            'The visit ended and the timer was left running.',
        );

        Notification::assertSentTo(
            $engineer,
            JobTimerForceStoppedNotification::class,
            fn (JobTimerForceStoppedNotification $notification): bool => $notification->reason === 'The visit ended and the timer was left running.'
                && $notification->jobNumber === $job->job_number,
        );
    }

    public function test_database_triggers_block_bulk_audit_mutation(): void
    {
        $user = User::factory()->create();
        AuditLog::query()->create([
            'actor_id' => $user->getKey(),
            'action' => 'integrity.test',
        ]);

        try {
            AuditLog::query()->update(['action' => 'tampered']);
            $this->fail('The database must reject bulk audit updates.');
        } catch (QueryException) {
            $this->assertDatabaseHas('audit_logs', ['action' => 'integrity.test']);
        }

        $this->expectException(QueryException::class);
        AuditLog::query()->delete();
    }

    public function test_default_contact_guard_and_customer_aggregate_locking_keep_one_default(): void
    {
        $customer = Customer::factory()->create();
        Contact::factory()->default()->for($customer)->create();

        try {
            DB::table('contacts')->insert([
                'public_id' => (string) str()->ulid(),
                'customer_id' => $customer->getKey(),
                'name' => 'Second raw default',
                'is_default' => true,
                'is_active' => true,
                'legacy_password_present' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->fail('The database must derive and enforce the default-contact sentinel.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('default_customer_id', $exception->getMessage());
        }
    }

    public function test_followed_case_change_scope_clears_after_marking_seen(): void
    {
        $engineer = User::factory()->create();
        $case = CaseRecord::factory()->for($engineer, 'handler')->create();
        app(ToggleCaseFollower::class)($engineer, $case);

        $this->travel(1)->second();
        CaseActivity::query()->create([
            'case_id' => $case->getKey(),
            'type' => ActivityType::InternalNote,
            'audience' => ActivityAudience::Internal,
            'body' => 'New followed-case activity.',
            'created_by' => $engineer->getKey(),
        ]);

        $this->assertTrue(CaseRecord::query()->followedWithChangesFor($engineer)->whereKey($case->getKey())->exists());
        $this->travel(1)->second();
        app(MarkFollowedCaseSeen::class)($engineer, $case);
        $this->assertFalse(CaseRecord::query()->followedWithChangesFor($engineer)->whereKey($case->getKey())->exists());
    }

    public function test_contact_and_note_view_policies_require_customer_visibility(): void
    {
        $engineer = User::factory()->create();
        $customer = Customer::factory()->create();
        $contact = Contact::factory()->for($customer)->create();
        $note = CustomerNote::query()->create([
            'customer_id' => $customer->getKey(),
            'body' => 'Private context.',
            'created_by' => User::factory()->manager()->create()->getKey(),
        ]);

        $this->assertFalse(Gate::forUser($engineer)->allows('view', $contact));
        $this->assertFalse(Gate::forUser($engineer)->allows('view', $note));

        $this->expectException(AuthorizationException::class);
        Gate::forUser($engineer)->authorize('view', $contact);
    }
}
