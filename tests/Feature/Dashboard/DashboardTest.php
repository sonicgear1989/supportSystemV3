<?php

namespace Tests\Feature\Dashboard;

use App\Domain\Cases\Enums\CaseStatus;
use App\Domain\Cases\Enums\Priority;
use App\Domain\JobSheets\Enums\JobStatus;
use App\Models\CaseRecord;
use App\Models\Customer;
use App\Models\JobSheet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_summarises_visible_operational_data(): void
    {
        $admin = User::factory()->admin()->create();
        $customer = Customer::factory()->create(['preferred_handler_id' => $admin->getKey()]);

        CaseRecord::factory()->create([
            'customer_id' => $customer->getKey(),
            'customer_name' => $customer->name,
            'handler_id' => $admin->getKey(),
            'title' => 'Critical warehouse connectivity issue',
            'priority' => Priority::Urgent,
            'status' => CaseStatus::InProgress,
        ]);
        JobSheet::factory()->create([
            'customer_id' => $customer->getKey(),
            'customer_name' => $customer->name,
            'engineer_id' => $admin->getKey(),
            'status' => JobStatus::Accepted,
            'billable_minutes' => 150,
            'service_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get(route('dashboard.index'))
            ->assertOk()
            ->assertSee('Dashboard')
            ->assertSee('Critical Warehouse Connectivity Issue')
            ->assertSee('2h 30m')
            ->assertSee('Team Workload');
    }

    public function test_engineer_dashboard_excludes_work_outside_their_visibility(): void
    {
        $engineer = User::factory()->create(['name' => 'Visible Engineer']);
        $otherEngineer = User::factory()->create(['name' => 'Other Engineer']);
        $visibleCustomer = Customer::factory()->create(['preferred_handler_id' => $engineer->getKey()]);
        $otherCustomer = Customer::factory()->create(['preferred_handler_id' => $otherEngineer->getKey()]);

        CaseRecord::factory()->create([
            'customer_id' => $visibleCustomer->getKey(),
            'customer_name' => $visibleCustomer->name,
            'handler_id' => $engineer->getKey(),
            'title' => 'Visible urgent case',
            'priority' => Priority::Urgent,
        ]);
        CaseRecord::factory()->create([
            'customer_id' => $otherCustomer->getKey(),
            'customer_name' => $otherCustomer->name,
            'handler_id' => $otherEngineer->getKey(),
            'title' => 'Private urgent case',
            'priority' => Priority::Urgent,
        ]);

        $this->actingAs($engineer)
            ->get(route('dashboard.index'))
            ->assertOk()
            ->assertSee('Visible Urgent Case')
            ->assertDontSee('Private urgent case')
            ->assertDontSee('Other Engineer');
    }
}
