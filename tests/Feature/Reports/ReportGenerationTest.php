<?php

namespace Tests\Feature\Reports;

use App\Domain\Cases\Enums\ActivityAudience;
use App\Domain\Cases\Enums\ActivityType;
use App\Domain\Cases\Enums\CaseStatus;
use App\Domain\Reporting\Enums\ReportType;
use App\Domain\Reporting\GenerateReport;
use App\Livewire\Reports\Index;
use App\Models\CaseActivity;
use App\Models\CaseRecord;
use App\Models\Customer;
use App\Models\JobCaseLink;
use App\Models\JobSheet;
use App\Models\ReportExport;
use App\Models\TimeLog;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use ReflectionMethod;
use Tests\TestCase;

class ReportGenerationTest extends TestCase
{
    use RefreshDatabase;

    public function test_xlsx_and_pdf_reports_are_generated_to_private_storage(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $customer = Customer::factory()->create(['preferred_handler_id' => $user->getKey()]);
        CaseRecord::factory()->create([
            'reported_at' => now(),
            'customer_id' => $customer->getKey(),
            'handler_id' => $user->getKey(),
            'customer_visible' => true,
        ]);

        foreach ([ReportType::CaseSummary, ReportType::MonthlyByCase] as $type) {
            $export = ReportExport::query()->create([
                'type' => $type,
                'filters' => array_filter([
                    'from' => now()->startOfMonth()->toDateString(),
                    'to' => now()->endOfMonth()->toDateString(),
                    'customer' => $type->isMonthly() ? $customer->public_id : null,
                ]),
                'requested_by' => $user->getKey(),
                'status' => 'queued',
            ]);

            app(GenerateReport::class)->handle($export);
            $export->refresh();

            $this->assertTrue($export->isReady());
            Storage::disk('local')->assertExists($export->path);
            $this->assertGreaterThan(100, Storage::disk('local')->size($export->path));
            $this->assertDatabaseHas('audit_logs', [
                'action' => 'report.generated',
                'auditable_type' => ReportExport::class,
                'auditable_id' => $export->getKey(),
            ]);
        }
    }

    public function test_spreadsheet_keeps_formula_like_content_as_plain_text(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        CaseRecord::factory()->create([
            'reported_at' => now(),
            'title' => '=HYPERLINK("https://example.test","Open")',
            'handler_id' => $user->getKey(),
        ]);
        $export = ReportExport::query()->create([
            'type' => ReportType::CaseSummary,
            'filters' => ['from' => now()->startOfMonth()->toDateString(), 'to' => now()->endOfMonth()->toDateString()],
            'requested_by' => $user->getKey(),
            'status' => 'queued',
        ]);

        app(GenerateReport::class)->handle($export);
        $export->refresh();

        $this->assertNotNull($export->path);
        $spreadsheet = IOFactory::load(Storage::disk('local')->path($export->path));
        $cell = $spreadsheet->getActiveSheet()->getCell('D5');

        $this->assertSame(DataType::TYPE_STRING, $cell->getDataType());
        $this->assertSame('=HYPERLINK("https://example.test","Open")', $cell->getValue());
        $spreadsheet->disconnectWorksheets();
    }

    public function test_expired_report_cannot_be_downloaded_even_before_pruning(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        Storage::disk('local')->put('reports/expired.xlsx', 'private report');
        $export = ReportExport::query()->create([
            'type' => ReportType::CaseSummary,
            'filters' => ['from' => '2026-01-01', 'to' => '2026-01-31'],
            'requested_by' => $user->getKey(),
            'status' => 'ready',
            'disk' => 'local',
            'path' => 'reports/expired.xlsx',
            'original_name' => 'expired.xlsx',
            'mime_type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'expires_at' => now()->subMinute(),
        ]);

        $this->actingAs($user)
            ->get(route('reports.download', $export))
            ->assertNotFound();
    }

    public function test_report_download_is_authorized_and_audited(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        Storage::disk('local')->put('reports/ready.xlsx', 'private report');
        $export = ReportExport::query()->create([
            'type' => ReportType::CaseSummary,
            'filters' => ['from' => '2026-01-01', 'to' => '2026-01-31'],
            'requested_by' => $user->getKey(),
            'status' => 'ready',
            'disk' => 'local',
            'path' => 'reports/ready.xlsx',
            'original_name' => 'case-summary.xlsx',
            'mime_type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'expires_at' => now()->addDay(),
        ]);

        $this->actingAs($user)
            ->get(route('reports.download', $export))
            ->assertOk()
            ->assertDownload('case-summary.xlsx');

        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $user->getKey(),
            'action' => 'report.downloaded',
            'auditable_type' => ReportExport::class,
            'auditable_id' => $export->getKey(),
        ]);
    }

    public function test_prune_command_removes_expired_file_and_retains_history(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        Storage::disk('local')->put('reports/expired.pdf', 'private report');
        $export = ReportExport::query()->create([
            'type' => ReportType::MonthlyByCase,
            'filters' => ['from' => '2026-01-01', 'to' => '2026-01-31'],
            'requested_by' => $user->getKey(),
            'status' => 'ready',
            'disk' => 'local',
            'path' => 'reports/expired.pdf',
            'original_name' => 'expired.pdf',
            'mime_type' => 'application/pdf',
            'expires_at' => now()->subMinute(),
        ]);

        $this->artisan('reports:prune')->assertSuccessful();

        Storage::disk('local')->assertMissing('reports/expired.pdf');
        $export->refresh();
        $this->assertSame('expired', $export->status);
        $this->assertNull($export->disk);
        $this->assertNull($export->path);
        $this->assertSame('expired.pdf', $export->original_name);
    }

    public function test_engineer_export_is_limited_to_records_visible_to_requester(): void
    {
        Storage::fake('local');
        $engineer = User::factory()->create();
        $otherEngineer = User::factory()->create();
        $visibleCustomer = Customer::factory()->create(['preferred_handler_id' => $engineer->getKey()]);
        $hiddenCustomer = Customer::factory()->create(['preferred_handler_id' => $otherEngineer->getKey()]);
        CaseRecord::factory()->create([
            'case_number' => 'CASE-VISIBLE-EXPORT',
            'customer_id' => $visibleCustomer->getKey(),
            'customer_name' => $visibleCustomer->name,
            'handler_id' => $engineer->getKey(),
            'reported_at' => now(),
        ]);
        CaseRecord::factory()->create([
            'case_number' => 'CASE-HIDDEN-EXPORT',
            'customer_id' => $hiddenCustomer->getKey(),
            'customer_name' => $hiddenCustomer->name,
            'handler_id' => $otherEngineer->getKey(),
            'reported_at' => now(),
        ]);
        $export = ReportExport::query()->create([
            'type' => ReportType::CaseSummary,
            'filters' => ['from' => now()->toDateString(), 'to' => now()->toDateString()],
            'requested_by' => $engineer->getKey(),
            'status' => 'queued',
        ]);

        app(GenerateReport::class)->handle($export);
        $export->refresh();
        $spreadsheet = IOFactory::load(Storage::disk('local')->path($export->path));
        $output = collect($spreadsheet->getActiveSheet()->toArray())->flatten()->implode('|');
        $spreadsheet->disconnectWorksheets();

        $this->assertStringContainsString('CASE-VISIBLE-EXPORT', $output);
        $this->assertStringNotContainsString('CASE-HIDDEN-EXPORT', $output);
    }

    public function test_engineer_cannot_generate_internal_job_export_even_if_record_is_forged(): void
    {
        Storage::fake('local');
        $engineer = User::factory()->create();
        $export = ReportExport::query()->create([
            'type' => ReportType::JobSummaryInternal,
            'filters' => ['from' => now()->toDateString(), 'to' => now()->toDateString()],
            'requested_by' => $engineer->getKey(),
            'status' => 'queued',
        ]);

        $this->expectException(AuthorizationException::class);

        app(GenerateReport::class)->handle($export);
    }

    public function test_internal_job_export_splits_working_and_outside_hours(): void
    {
        Storage::fake('local');
        $admin = User::factory()->admin()->create();
        $customer = Customer::factory()->create(['preferred_handler_id' => $admin->getKey()]);
        $start = CarbonImmutable::parse('2026-07-17 08:30:00', 'Asia/Kuala_Lumpur')->utc();
        $end = CarbonImmutable::parse('2026-07-17 10:30:00', 'Asia/Kuala_Lumpur')->utc();
        $job = JobSheet::factory()->create([
            'customer_id' => $customer->getKey(),
            'customer_name' => $customer->name,
            'engineer_id' => $admin->getKey(),
            'service_at' => $start,
            'actual_minutes' => 120,
            'billable_minutes' => 120,
        ]);
        TimeLog::query()->create([
            'job_sheet_id' => $job->getKey(),
            'user_id' => $admin->getKey(),
            'started_at' => $start,
            'ended_at' => $end,
            'duration_minutes' => 120,
            'created_by' => $admin->getKey(),
        ]);
        $export = ReportExport::query()->create([
            'type' => ReportType::JobSummaryInternal,
            'filters' => ['from' => '2026-07-17', 'to' => '2026-07-17'],
            'requested_by' => $admin->getKey(),
            'status' => 'queued',
        ]);

        app(GenerateReport::class)->handle($export);
        $export->refresh();
        $spreadsheet = IOFactory::load(Storage::disk('local')->path($export->path));
        $rows = $spreadsheet->getActiveSheet()->toArray();
        $spreadsheet->disconnectWorksheets();
        $headers = $rows[3];
        $values = $rows[4];

        $this->assertSame('Working-hours minutes', $headers[11]);
        $this->assertSame('Outside-hours minutes', $headers[12]);
        $this->assertSame('90', $values[11]);
        $this->assertSame('30', $values[12]);
    }

    public function test_monthly_detail_payload_includes_customer_context_and_excludes_internal_content(): void
    {
        $admin = User::factory()->admin()->create();
        $customer = Customer::factory()->create(['preferred_handler_id' => $admin->getKey()]);
        $case = CaseRecord::factory()->create([
            'customer_id' => $customer->getKey(),
            'customer_name' => $customer->name,
            'handler_id' => $admin->getKey(),
            'customer_visible' => true,
            'description' => 'CUSTOMER-SAFE-DESCRIPTION',
            'reported_at' => now(),
        ]);
        CaseActivity::query()->create([
            'case_id' => $case->getKey(),
            'type' => ActivityType::CustomerReply,
            'audience' => ActivityAudience::Customer,
            'body' => 'CUSTOMER-SAFE-TIMELINE',
            'created_by' => $admin->getKey(),
        ]);
        CaseActivity::query()->create([
            'case_id' => $case->getKey(),
            'type' => ActivityType::InternalNote,
            'audience' => ActivityAudience::Internal,
            'body' => 'SECRET-INTERNAL-CASE-NOTE',
            'created_by' => $admin->getKey(),
        ]);
        $job = JobSheet::factory()->create([
            'customer_id' => $customer->getKey(),
            'customer_name' => $customer->name,
            'engineer_id' => $admin->getKey(),
            'service_at' => now(),
            'remarks' => 'SECRET-INTERNAL-JOB-REMARK',
            'discount_reason' => 'SECRET-INTERNAL-DISCOUNT-REASON',
        ]);
        JobCaseLink::query()->create([
            'job_sheet_id' => $job->getKey(),
            'case_record_id' => $case->getKey(),
            'previous_status' => CaseStatus::Acknowledged,
            'linked_by' => $admin->getKey(),
            'linked_at' => now(),
        ]);
        TimeLog::query()->create([
            'job_sheet_id' => $job->getKey(),
            'user_id' => $admin->getKey(),
            'started_at' => now()->subHour(),
            'ended_at' => now(),
            'duration_minutes' => 60,
            'remark' => 'SECRET-INTERNAL-WORK-LOG-REMARK',
            'created_by' => $admin->getKey(),
        ]);
        $range = ['from' => now()->startOfMonth()->toDateString(), 'to' => now()->endOfMonth()->toDateString(), 'customer' => $customer->public_id];
        $generator = app(GenerateReport::class);
        $method = new ReflectionMethod($generator, 'rows');
        $from = now()->startOfMonth()->startOfDay()->utc()->toImmutable();
        $to = now()->endOfMonth()->endOfDay()->utc()->toImmutable();

        $caseRows = $method->invoke($generator, ReportExport::query()->create([
            'type' => ReportType::MonthlyByCase,
            'filters' => $range,
            'requested_by' => $admin->getKey(),
            'status' => 'queued',
        ]), $admin, $from, $to);
        $jobRows = $method->invoke($generator, ReportExport::query()->create([
            'type' => ReportType::MonthlyByJob,
            'filters' => $range,
            'requested_by' => $admin->getKey(),
            'status' => 'queued',
        ]), $admin, $from, $to);
        $output = json_encode([$caseRows, $jobRows], JSON_THROW_ON_ERROR);

        $this->assertStringContainsString('CUSTOMER-SAFE-DESCRIPTION', $output);
        $this->assertStringContainsString('CUSTOMER-SAFE-TIMELINE', $output);
        $this->assertStringContainsString('Work logs', $output);
        $this->assertStringContainsString($case->case_number, $output);
        $this->assertStringNotContainsString('SECRET-INTERNAL-CASE-NOTE', $output);
        $this->assertStringNotContainsString('SECRET-INTERNAL-JOB-REMARK', $output);
        $this->assertStringNotContainsString('SECRET-INTERNAL-DISCOUNT-REASON', $output);
        $this->assertStringNotContainsString('SECRET-INTERNAL-WORK-LOG-REMARK', $output);
    }

    public function test_engineer_report_catalog_excludes_internal_template(): void
    {
        $engineer = User::factory()->create();

        $this->actingAs($engineer);
        Livewire::test(Index::class)
            ->assertDontSee(ReportType::JobSummaryInternal->label())
            ->call('selectType', ReportType::JobSummaryInternal->value)
            ->assertForbidden();
    }

    public function test_forged_report_type_in_url_falls_back_without_server_error(): void
    {
        $manager = User::factory()->manager()->create();

        $this->actingAs($manager);
        $this->get(route('reports.index', ['selectedType' => 'forged-template']))
            ->assertOk()
            ->assertSee(ReportType::CaseSummary->label());
    }

    public function test_report_filters_use_compact_customer_copy(): void
    {
        $manager = User::factory()->manager()->create();
        $customer = Customer::factory()->create(['name' => 'ABC Enterprise']);

        $this->actingAs($manager);
        Livewire::test(Index::class)
            ->call('selectType', ReportType::JobSummary->value)
            ->assertDontSee('Find Customer')
            ->assertSee('Customer')
            ->assertSee('All Accessible Customers')
            ->assertSee('Number Or Title')
            ->assertDontSee('Search by name; up to 50 accessible matches are shown.')
            ->assertDontSee('Leave blank to include every customer you can access.')
            ->call('selectCustomer', $customer->public_id)
            ->assertSet('customer', $customer->public_id)
            ->assertSet('customerSearch', 'ABC Enterprise')
            ->set('customerSearch', 'Different Customer')
            ->assertSet('customer', '');
    }

    public function test_prune_keeps_export_ready_when_private_storage_cannot_confirm_deletion(): void
    {
        $user = User::factory()->create();
        config()->set('filesystems.disks.broken-private', ['driver' => 'local', 'root' => null]);
        $export = ReportExport::query()->create([
            'type' => ReportType::CaseSummary,
            'filters' => ['from' => now()->toDateString(), 'to' => now()->toDateString()],
            'requested_by' => $user->getKey(),
            'status' => 'ready',
            'disk' => 'broken-private',
            'path' => 'reports/must-remain.xlsx',
            'expires_at' => now()->subMinute(),
        ]);

        $this->artisan('reports:prune')->assertFailed();

        $export->refresh();
        $this->assertSame('ready', $export->status);
        $this->assertSame('broken-private', $export->disk);
        $this->assertSame('reports/must-remain.xlsx', $export->path);
    }

    public function test_user_cannot_queue_more_than_three_active_exports(): void
    {
        $manager = User::factory()->manager()->create();
        foreach (range(1, 3) as $index) {
            ReportExport::query()->create([
                'type' => ReportType::CaseSummary,
                'filters' => ['from' => now()->toDateString(), 'to' => now()->toDateString()],
                'requested_by' => $manager->getKey(),
                'status' => 'queued',
            ]);
        }

        $this->actingAs($manager);
        Livewire::test(Index::class)
            ->call('generate')
            ->assertHasErrors('selectedType');

        $this->assertSame(3, ReportExport::query()->where('requested_by', $manager->getKey())->count());
    }

    public function test_stale_export_recovery_releases_abandoned_queue_capacity_and_audits_it(): void
    {
        $manager = User::factory()->manager()->create();
        $attributes = [
            'type' => ReportType::CaseSummary,
            'filters' => ['from' => now()->toDateString(), 'to' => now()->toDateString()],
            'requested_by' => $manager->getKey(),
        ];
        $queued = ReportExport::query()->create($attributes + ['status' => 'queued']);
        $queued->forceFill(['created_at' => now()->subMinutes(20)])->save();
        $processing = ReportExport::query()->create($attributes + ['status' => 'processing', 'started_at' => now()->subMinutes(20)]);
        $recent = ReportExport::query()->create($attributes + ['status' => 'queued']);

        $this->artisan('reports:recover-stale')->assertSuccessful();

        $this->assertSame('failed', $queued->fresh()->status);
        $this->assertSame('failed', $processing->fresh()->status);
        $this->assertSame('queued', $recent->fresh()->status);
        $this->assertDatabaseCount('audit_logs', 2);
        $this->assertDatabaseHas('audit_logs', ['action' => 'report.failed_stale']);
    }
}
