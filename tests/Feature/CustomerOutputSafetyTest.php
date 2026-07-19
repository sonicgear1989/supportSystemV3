<?php

namespace Tests\Feature;

use App\Domain\Cases\Enums\ActivityAudience;
use App\Domain\Cases\Enums\ActivityType;
use App\Domain\Cases\Enums\CaseStatus;
use App\Domain\Reporting\Enums\ReportType;
use App\Domain\Reporting\GenerateReport;
use App\Models\CaseActivity;
use App\Models\CaseRecord;
use App\Models\Customer;
use App\Models\JobCaseLink;
use App\Models\JobSheet;
use App\Models\ReportExport;
use App\Models\TimeLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class CustomerOutputSafetyTest extends TestCase
{
    use RefreshDatabase;

    public function test_case_print_excludes_internal_and_system_activities(): void
    {
        $admin = User::factory()->admin()->create();
        $customer = Customer::factory()->create(['preferred_handler_id' => $admin->getKey()]);
        $case = CaseRecord::factory()->create([
            'customer_id' => $customer->getKey(),
            'customer_name' => $customer->name,
            'handler_id' => $admin->getKey(),
        ]);

        CaseActivity::query()->create([
            'case_id' => $case->getKey(),
            'type' => ActivityType::CustomerReply,
            'audience' => ActivityAudience::Customer,
            'body' => 'CUSTOMER-SAFE-CASE-UPDATE',
            'is_system' => false,
            'created_by' => $admin->getKey(),
        ]);
        CaseActivity::query()->create([
            'case_id' => $case->getKey(),
            'type' => ActivityType::InternalNote,
            'audience' => ActivityAudience::Internal,
            'body' => 'INTERNAL-CASE-NOTE-MUST-NOT-PRINT',
            'is_system' => false,
            'created_by' => $admin->getKey(),
        ]);
        CaseActivity::query()->create([
            'case_id' => $case->getKey(),
            'type' => ActivityType::System,
            'audience' => ActivityAudience::Customer,
            'body' => 'SYSTEM-CASE-EVENT-MUST-NOT-PRINT',
            'is_system' => true,
            'created_by' => $admin->getKey(),
        ]);

        $this->actingAs($admin)
            ->get(route('cases.print', $case))
            ->assertOk()
            ->assertSee('CUSTOMER-SAFE-CASE-UPDATE')
            ->assertDontSee('INTERNAL-CASE-NOTE-MUST-NOT-PRINT')
            ->assertDontSee('SYSTEM-CASE-EVENT-MUST-NOT-PRINT');
    }

    public function test_job_print_excludes_hidden_cases_and_internal_billing_and_log_details(): void
    {
        $admin = User::factory()->admin()->create();
        $customer = Customer::factory()->create(['preferred_handler_id' => $admin->getKey()]);
        $visibleCase = $this->createCase($customer, $admin, true, 'VISIBLE-CUSTOMER-CASE');
        $hiddenCase = $this->createCase($customer, $admin, false, 'HIDDEN-INTERNAL-CASE');
        $job = JobSheet::factory()->create([
            'customer_id' => $customer->getKey(),
            'customer_name' => $customer->name,
            'engineer_id' => $admin->getKey(),
            'discount_minutes' => 30,
            'discount_reason' => 'INTERNAL-DISCOUNT-REASON-MUST-NOT-PRINT',
        ]);

        $this->linkCase($job, $visibleCase, $admin);
        $this->linkCase($job, $hiddenCase, $admin);
        TimeLog::query()->create([
            'job_sheet_id' => $job->getKey(),
            'user_id' => $admin->getKey(),
            'started_at' => now()->subHour(),
            'ended_at' => now(),
            'duration_minutes' => 60,
            'remark' => 'INTERNAL-WORK-LOG-REMARK-MUST-NOT-PRINT',
            'created_by' => $admin->getKey(),
        ]);

        $this->actingAs($admin)
            ->get(route('jobs.print', $job))
            ->assertOk()
            ->assertSee($visibleCase->case_number)
            ->assertSee('VISIBLE-CUSTOMER-CASE')
            ->assertDontSee($hiddenCase->case_number)
            ->assertDontSee('HIDDEN-INTERNAL-CASE')
            ->assertDontSee('INTERNAL-DISCOUNT-REASON-MUST-NOT-PRINT')
            ->assertDontSee('INTERNAL-WORK-LOG-REMARK-MUST-NOT-PRINT');
    }

    public function test_customer_facing_job_report_only_lists_customer_visible_case_links(): void
    {
        Storage::fake('local');
        $admin = User::factory()->admin()->create();
        $customer = Customer::factory()->create(['preferred_handler_id' => $admin->getKey()]);
        $visibleCase = $this->createCase($customer, $admin, true, 'VISIBLE-REPORT-CASE');
        $hiddenCase = $this->createCase($customer, $admin, false, 'HIDDEN-REPORT-CASE');
        $job = JobSheet::factory()->create([
            'customer_id' => $customer->getKey(),
            'customer_name' => $customer->name,
            'engineer_id' => $admin->getKey(),
            'service_at' => now(),
            'remarks' => 'INTERNAL-JOB-REMARK-MUST-NOT-REPORT',
            'discount_minutes' => 15,
            'discount_reason' => 'INTERNAL-REPORT-DISCOUNT-MUST-NOT-REPORT',
        ]);
        $this->linkCase($job, $visibleCase, $admin);
        $this->linkCase($job, $hiddenCase, $admin);

        $hiddenOnlyCase = $this->createCase($customer, $admin, false, 'HIDDEN-ONLY-REPORT-CASE');
        $hiddenOnlyJob = JobSheet::factory()->create([
            'customer_id' => $customer->getKey(),
            'customer_name' => $customer->name,
            'engineer_id' => $admin->getKey(),
            'service_at' => now(),
        ]);
        $this->linkCase($hiddenOnlyJob, $hiddenOnlyCase, $admin);

        $export = ReportExport::query()->create([
            'type' => ReportType::JobSummary,
            'filters' => ['from' => now()->toDateString(), 'to' => now()->toDateString()],
            'requested_by' => $admin->getKey(),
            'status' => 'queued',
        ]);

        app(GenerateReport::class)->handle($export);
        $export->refresh();

        $spreadsheet = IOFactory::load(Storage::disk('local')->path($export->path));
        $output = collect($spreadsheet->getActiveSheet()->toArray())
            ->flatten()
            ->filter(fn (mixed $value): bool => $value !== null)
            ->implode('|');
        $spreadsheet->disconnectWorksheets();

        $this->assertStringContainsString($job->job_number, $output);
        $this->assertStringContainsString($visibleCase->case_number, $output);
        $this->assertStringNotContainsString($hiddenCase->case_number, $output);
        $this->assertStringNotContainsString($hiddenOnlyJob->job_number, $output);
        $this->assertStringNotContainsString($hiddenOnlyCase->case_number, $output);
        $this->assertStringNotContainsString('INTERNAL-JOB-REMARK-MUST-NOT-REPORT', $output);
        $this->assertStringNotContainsString('INTERNAL-REPORT-DISCOUNT-MUST-NOT-REPORT', $output);
    }

    private function createCase(Customer $customer, User $handler, bool $customerVisible, string $title): CaseRecord
    {
        return CaseRecord::factory()->create([
            'customer_id' => $customer->getKey(),
            'customer_name' => $customer->name,
            'handler_id' => $handler->getKey(),
            'customer_visible' => $customerVisible,
            'title' => $title,
        ]);
    }

    private function linkCase(JobSheet $job, CaseRecord $case, User $actor): void
    {
        JobCaseLink::query()->create([
            'job_sheet_id' => $job->getKey(),
            'case_record_id' => $case->getKey(),
            'previous_status' => CaseStatus::Acknowledged,
            'linked_by' => $actor->getKey(),
            'linked_at' => now(),
        ]);
    }
}
