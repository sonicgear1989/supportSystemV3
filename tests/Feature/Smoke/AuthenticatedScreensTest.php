<?php

namespace Tests\Feature\Smoke;

use App\Models\CaseRecord;
use App\Models\Customer;
use App\Models\JobSheet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticatedScreensTest extends TestCase
{
    use RefreshDatabase;

    public function test_primary_screens_render_for_an_admin(): void
    {
        $admin = User::factory()->admin()->create();
        $customer = Customer::factory()->create(['preferred_handler_id' => $admin->getKey()]);
        $case = CaseRecord::factory()->create([
            'customer_id' => $customer->getKey(),
            'customer_name' => $customer->name,
            'handler_id' => $admin->getKey(),
        ]);
        $job = JobSheet::factory()->create([
            'customer_id' => $customer->getKey(),
            'customer_name' => $customer->name,
            'engineer_id' => $admin->getKey(),
        ]);

        $this->actingAs($admin);

        foreach ([
            route('dashboard.index'),
            route('work.index'),
            route('cases.index'),
            route('cases.create'),
            route('cases.show', $case),
            route('cases.print', $case),
            route('jobs.index'),
            route('jobs.create'),
            route('jobs.show', $job),
            route('jobs.print', $job),
            route('customers.index'),
            route('customers.show', $customer),
            route('reports.index'),
            route('settings.index'),
            route('settings.users'),
            route('settings.groups'),
            route('settings.audit'),
            route('settings.login-security'),
            route('profile.edit'),
            route('preferences.edit'),
        ] as $url) {
            $this->get($url)->assertOk();
        }
    }
}
