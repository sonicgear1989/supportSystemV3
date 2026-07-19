<?php

namespace Tests\Feature\Cases;

use App\Domain\Cases\Actions\CreateCase;
use App\Domain\Cases\Data\CreateCaseData;
use App\Domain\Cases\Enums\CaseStatus;
use App\Domain\Cases\Enums\Priority;
use App\Domain\Identity\Enums\Role;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CreateCaseTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_case_form_uses_one_compact_detail_flow_without_redundant_helper_copy(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->get(route('cases.create'));

        $response
            ->assertOk()
            ->assertSee('Contact / PIC')
            ->assertDontSee('Customer Context')
            ->assertDontSee('These details stay with the case so its service history remains accurate.')
            ->assertDontSee('Issue And Ownership')
            ->assertDontSee('Self-assigned starts Acknowledged; another owner starts Open.');
    }

    public function test_self_assignment_starts_acknowledged_and_snapshots_customer_context(): void
    {
        $engineer = User::factory()->create(['role' => Role::Engineer]);
        $customer = Customer::factory()->create([
            'name' => 'Northwind Manufacturing',
            'address' => 'Old Mill Road',
            'phone' => '03-1111 2222',
            'preferred_handler_id' => $engineer->getKey(),
        ]);
        $contact = Contact::factory()->for($customer)->create([
            'name' => 'Aisha Tan',
            'email' => 'aisha@example.test',
            'phone' => '012-900 8000',
        ]);

        $case = app(CreateCase::class)($engineer, new CreateCaseData(
            customerId: $customer->id,
            contactId: $contact->id,
            handlerId: $engineer->id,
            title: 'Production terminal cannot print',
            description: 'Print queue remains blocked after restart.',
            priority: Priority::High,
        ));

        $this->assertSame(CaseStatus::Acknowledged, $case->status);
        $this->assertNotNull($case->acknowledged_at);
        $this->assertSame('Northwind Manufacturing', $case->customer_name);
        $this->assertSame('Aisha Tan', $case->contact_name);
        $this->assertSame('aisha@example.test', $case->email);
        $this->assertSame('012-900 8000', $case->phone);
        $this->assertStringStartsWith('CASE-', $case->case_number);
        $this->assertDatabaseHas('case_transitions', [
            'case_id' => $case->id,
            'from_status' => null,
            'to_status' => CaseStatus::Acknowledged->value,
        ]);
        $this->assertDatabaseHas('case_activities', [
            'case_id' => $case->id,
            'type' => 'system',
            'is_system' => true,
        ]);
    }

    public function test_assignment_to_someone_else_starts_open(): void
    {
        $creator = User::factory()->manager()->create();
        $handler = User::factory()->admin()->create();
        $customer = Customer::factory()->create();

        $case = app(CreateCase::class)($creator, new CreateCaseData(
            customerId: $customer->id,
            contactId: null,
            handlerId: $handler->id,
            title: 'New support request',
            description: 'Customer supplied initial details.',
        ));

        $this->assertSame(CaseStatus::Open, $case->status);
        $this->assertNull($case->acknowledged_at);
    }

    public function test_inactive_user_cannot_create_a_case(): void
    {
        $inactive = User::factory()->inactive()->create();
        $customer = Customer::factory()->create();

        $this->expectException(AuthorizationException::class);

        app(CreateCase::class)($inactive, new CreateCaseData(
            customerId: $customer->id,
            contactId: null,
            handlerId: $inactive->id,
            title: 'New support request',
            description: 'Customer supplied initial details.',
        ));
    }
}
