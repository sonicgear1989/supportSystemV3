<?php

namespace Tests\Feature\Legacy;

use App\Domain\Legacy\LegacyImporter;
use App\Models\Customer;
use App\Models\CustomerEngineerCoverage;
use App\Models\JobSheet;
use App\Models\TimeLog;
use App\Models\User;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use ReflectionMethod;
use Tests\TestCase;

class LegacyImportValidationTest extends TestCase
{
    use RefreshDatabase;

    private string $legacyDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->legacyDatabase = tempnam(sys_get_temp_dir(), 'support-legacy-test-');
        config()->set('database.connections.legacy', [
            'driver' => 'sqlite',
            'database' => $this->legacyDatabase,
            'prefix' => '',
            'foreign_key_constraints' => false,
        ]);
        DB::purge('legacy');
        $this->createSourceSchema(DB::connection('legacy'));
    }

    protected function tearDown(): void
    {
        DB::disconnect('legacy');
        if (isset($this->legacyDatabase) && is_file($this->legacyDatabase)) {
            unlink($this->legacyDatabase);
        }

        parent::tearDown();
    }

    public function test_dry_run_reports_unknown_mappings_invalid_dates_orphans_and_duplicate_open_timers(): void
    {
        $legacy = DB::connection('legacy');
        $legacy->table('portal_user')->insert(['user_id' => 1, 'user_position' => 99, 'lastlogin' => 'not-a-date']);
        $legacy->table('portal_customer')->insert(['customer_id' => 1]);
        $legacy->table('portal_case')->insert(['case_id' => 1, 'customer_id' => 999, 'status_id' => 99, 'priority_id' => 99]);
        $legacy->table('portal_service')->insert(['service_id' => 1, 'customer_id' => 1, 'service_status' => 'UNKNOWN', 'service_type' => 'X']);
        $legacy->table('portal_serviceline')->insert([
            ['serviceline_id' => 10, 'service_id' => 1, 'createdby' => 1, 'startdatetime' => '2026-07-18 09:00:00', 'enddatetime' => '0000-00-00 00:00:00'],
            ['serviceline_id' => 11, 'service_id' => 1, 'createdby' => 1, 'startdatetime' => '2026-07-18 10:00:00', 'enddatetime' => null],
        ]);

        $report = app(LegacyImporter::class)->import(true);
        $warnings = implode('|', $report['warnings']);

        $this->assertSame(1, $report['counts']['users']);
        $this->assertSame(2, $report['counts']['time_logs']);
        $this->assertStringContainsString('unsupported value', $warnings);
        $this->assertStringContainsString('invalid lastlogin', $warnings);
        $this->assertStringContainsString('reference missing source records', $warnings);
        $this->assertStringContainsString('has 2 open timers', $warnings);
    }

    public function test_time_log_import_preserves_only_newest_open_timer_for_a_user(): void
    {
        $legacy = DB::connection('legacy');
        $legacy->table('portal_serviceline')->insert([
            ['serviceline_id' => 20, 'service_id' => 1, 'createdby' => 1, 'updatedby' => 1, 'startdatetime' => '2026-07-18 09:00:00', 'enddatetime' => null, 'created' => '2026-07-18 09:00:00', 'updated' => '2026-07-18 09:00:00'],
            ['serviceline_id' => 11, 'service_id' => 1, 'createdby' => 1, 'updatedby' => 1, 'startdatetime' => '2026-07-18 10:00:00', 'enddatetime' => null, 'created' => '2026-07-18 10:00:00', 'updated' => '2026-07-18 10:00:00'],
        ]);
        $user = User::factory()->create(['legacy_id' => 1]);
        $customer = Customer::factory()->create();
        JobSheet::factory()->create([
            'legacy_id' => 1,
            'customer_id' => $customer->getKey(),
            'engineer_id' => $user->getKey(),
        ]);
        $importer = app(LegacyImporter::class);
        $method = new ReflectionMethod($importer, 'importTimeLogs');

        $method->invoke($importer, $legacy);

        $older = TimeLog::query()->where('legacy_id', 20)->firstOrFail();
        $newest = TimeLog::query()->where('legacy_id', 11)->firstOrFail();
        $this->assertNotNull($older->ended_at);
        $this->assertSame(1, $older->duration_minutes);
        $this->assertNull($older->running_user_id);
        $this->assertNull($newest->ended_at);
        $this->assertSame($user->getKey(), $newest->running_user_id);
    }

    public function test_reconciliation_includes_coverage_and_compares_legacy_key_sets(): void
    {
        $legacy = DB::connection('legacy');
        $legacy->table('portal_user')->insert(['user_id' => 1, 'user_position' => 3]);
        $legacy->table('portal_customer')->insert(['customer_id' => 1]);
        $legacy->table('portal_customer_engineer')->insert([
            'customer_engineer_id' => 7,
            'customer_id' => 1,
            'engineer_id' => 1,
        ]);
        $user = User::factory()->create(['legacy_id' => 1]);
        $customer = Customer::factory()->create(['legacy_id' => 1]);
        CustomerEngineerCoverage::query()->create([
            'legacy_id' => 7,
            'customer_id' => $customer->getKey(),
            'user_id' => $user->getKey(),
        ]);

        $this->artisan('legacy:reconcile')
            ->expectsOutputToContain('Coverage')
            ->assertSuccessful();
    }

    private function createSourceSchema(ConnectionInterface $connection): void
    {
        $statements = [
            'CREATE TABLE portal_user (user_id INTEGER PRIMARY KEY, user_position INTEGER, lastlogin TEXT)',
            'CREATE TABLE portal_customergroup (customergroup_id INTEGER PRIMARY KEY, created TEXT, updated TEXT)',
            'CREATE TABLE portal_customer (customer_id INTEGER PRIMARY KEY, created TEXT, updated TEXT)',
            'CREATE TABLE portal_pic (pic_id INTEGER PRIMARY KEY, customer_id INTEGER, created TEXT, updated TEXT)',
            'CREATE TABLE portal_customernote (customernote_id INTEGER PRIMARY KEY, created TEXT, updated TEXT)',
            'CREATE TABLE portal_customer_engineer (customer_engineer_id INTEGER PRIMARY KEY, customer_id INTEGER, engineer_id INTEGER, created TEXT, updated TEXT)',
            'CREATE TABLE portal_case (case_id INTEGER PRIMARY KEY, customer_id INTEGER, status_id INTEGER, priority_id INTEGER, case_date TEXT, acknowledge_datetime TEXT, created TEXT, updated TEXT)',
            'CREATE TABLE portal_casefeedback (casefeedback_id INTEGER PRIMARY KEY, case_id INTEGER, created TEXT, updated TEXT)',
            'CREATE TABLE portal_casefollower (casefollower_id INTEGER PRIMARY KEY, case_id INTEGER, user_id INTEGER, created TEXT)',
            'CREATE TABLE portal_service (service_id INTEGER PRIMARY KEY, customer_id INTEGER, service_status TEXT, service_type TEXT, service_date TEXT, requestacceptance_datetime TEXT, acceptance_acceptdatetime TEXT, created TEXT, updated TEXT)',
            'CREATE TABLE portal_servicecase (servicecase INTEGER PRIMARY KEY, service_id INTEGER, case_id INTEGER, created TEXT, updated TEXT)',
            'CREATE TABLE portal_serviceline (serviceline_id INTEGER PRIMARY KEY, service_id INTEGER, createdby INTEGER, updatedby INTEGER, startdatetime TEXT, enddatetime TEXT, serviceline_remark TEXT, created TEXT, updated TEXT)',
        ];
        foreach ($statements as $statement) {
            $connection->statement($statement);
        }
    }
}
