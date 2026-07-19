<?php

namespace Tests\Feature\JobSheets;

use App\Domain\JobSheets\Actions\UpdateJobDetails;
use App\Domain\JobSheets\Enums\ServiceType;
use App\Livewire\JobSheets\JobWorkspace;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\JobSheet;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class UpdateJobDetailsTest extends TestCase
{
    use RefreshDatabase;

    public function test_manager_can_update_context_and_reassign_an_active_job(): void
    {
        $manager = User::factory()->manager()->create();
        $engineer = User::factory()->create();
        $customer = Customer::factory()->create();
        $contact = Contact::factory()->for($customer)->create([
            'name' => 'Mira Chen',
            'email' => 'mira@example.test',
            'phone' => null,
            'mobile' => '012-345 6789',
        ]);
        $job = JobSheet::factory()->for($customer)->create();
        $serviceAt = CarbonImmutable::parse('2026-07-20 10:30', 'Asia/Kuala_Lumpur')->utc();

        $updated = app(UpdateJobDetails::class)($manager, $job, $job->lock_version, [
            'service_at' => $serviceAt,
            'service_type' => ServiceType::Onsite->value,
            'engineer_id' => $engineer->getKey(),
            'contact_id' => $contact->getKey(),
            'remarks' => 'Replace the failed access switch.',
        ]);

        $this->assertSame($engineer->getKey(), $updated->engineer_id);
        $this->assertSame($contact->getKey(), $updated->contact_id);
        $this->assertSame('Mira Chen', $updated->contact_name);
        $this->assertSame('mira@example.test', $updated->email);
        $this->assertSame('012-345 6789', $updated->phone);
        $this->assertSame(ServiceType::Onsite, $updated->service_type);
        $this->assertSame('Replace the failed access switch.', $updated->remarks);
        $this->assertSame(2, $updated->lock_version);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'job.details_updated',
            'auditable_id' => $job->getKey(),
        ]);
    }

    public function test_assigned_engineer_cannot_reassign_the_job(): void
    {
        $engineer = User::factory()->create();
        $other = User::factory()->create();
        $job = JobSheet::factory()->create(['engineer_id' => $engineer->getKey()]);

        $this->expectException(AuthorizationException::class);

        app(UpdateJobDetails::class)($engineer, $job, $job->lock_version, [
            'service_at' => null,
            'service_type' => $job->service_type->value,
            'engineer_id' => $other->getKey(),
            'contact_id' => null,
            'remarks' => null,
        ]);
    }

    public function test_billing_editor_is_closed_by_default_and_can_be_cancelled(): void
    {
        $manager = User::factory()->manager()->create();
        $job = JobSheet::factory()->create(['discount_minutes' => 0, 'discount_reason' => null]);

        $this->actingAs($manager);

        Livewire::test(JobWorkspace::class, ['jobSheet' => $job])
            ->assertSet('editingBilling', false)
            ->assertSee('Edit Billing')
            ->call('beginEditingBilling')
            ->assertSet('editingBilling', true)
            ->set('discountMinutes', 30)
            ->call('cancelEditingBilling')
            ->assertSet('editingBilling', false)
            ->assertSet('discountMinutes', 0);
    }
}
