<?php

namespace Tests\Feature\Settings;

use App\Livewire\Settings\AuditLogIndex;
use App\Models\AuditLog;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class AuditLogFilterTest extends TestCase
{
    use RefreshDatabase;

    public function test_manager_can_filter_audit_entries_by_local_date_and_time_range(): void
    {
        $manager = User::factory()->manager()->create();

        $this->insertAudit('BeforeWindowSubject', '2026-07-18 08:59');
        $this->insertAudit('InsideWindowSubject', '2026-07-18 10:30');
        $this->insertAudit('AfterWindowSubject', '2026-07-18 12:01');

        $this->actingAs($manager);

        Livewire::test(AuditLogIndex::class)
            ->set('from', '2026-07-18T09:00')
            ->set('to', '2026-07-18T12:00')
            ->assertHasNoErrors()
            ->assertSee('InsideWindowSubject')
            ->assertDontSee('BeforeWindowSubject')
            ->assertDontSee('AfterWindowSubject')
            ->call('clearDateRange')
            ->assertSet('from', '')
            ->assertSet('to', '')
            ->assertSee('BeforeWindowSubject')
            ->assertSee('AfterWindowSubject');
    }

    public function test_end_date_and_time_cannot_precede_start(): void
    {
        $manager = User::factory()->manager()->create();

        $this->actingAs($manager);

        Livewire::test(AuditLogIndex::class)
            ->set('from', '2026-07-18T12:00')
            ->set('to', '2026-07-18T11:59')
            ->assertHasErrors(['to' => 'after_or_equal']);
    }

    private function insertAudit(string $subjectType, string $localDateTime): void
    {
        AuditLog::query()->insert([
            'public_id' => (string) Str::ulid(),
            'action' => 'audit.window_entry',
            'auditable_type' => 'Tests\\Fixtures\\'.$subjectType,
            'auditable_id' => 1,
            'created_at' => CarbonImmutable::parse($localDateTime, 'Asia/Kuala_Lumpur')->utc(),
        ]);
    }
}
