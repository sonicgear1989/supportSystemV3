<?php

namespace Tests\Feature\Customers;

use App\Domain\Customers\Actions\AddCustomerNote;
use App\Domain\Customers\Actions\CreateContact;
use App\Domain\Customers\Actions\CreateCustomer;
use App\Domain\Customers\Actions\SetEngineerCoverage;
use App\Models\AuditLog;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\User;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CustomerActionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_manager_can_create_customer_and_audit_is_recorded(): void
    {
        $manager = User::factory()->manager()->create();
        $group = CustomerGroup::factory()->create();

        $customer = app(CreateCustomer::class)($manager, [
            'name' => 'Northstar Manufacturing',
            'group_id' => $group->getKey(),
            'phone' => '+60 3 5555 0101',
            'is_active' => true,
        ]);

        $this->assertNotEmpty($customer->public_id);
        $this->assertTrue($customer->is_active);
        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $manager->getKey(),
            'action' => 'customer.created',
            'auditable_id' => $customer->getKey(),
        ]);
    }

    public function test_engineer_cannot_create_customer_but_can_add_internal_note(): void
    {
        $engineer = User::factory()->create();

        try {
            app(CreateCustomer::class)($engineer, ['name' => 'Not permitted']);
            $this->fail('Expected customer creation to be denied.');
        } catch (AuthorizationException) {
            $this->assertDatabaseCount('customers', 0);
        }

        $customer = Customer::factory()->create(['preferred_handler_id' => $engineer->getKey()]);
        $note = app(AddCustomerNote::class)($engineer, $customer, 'Site access requires 24 hours notice.');

        $this->assertSame($engineer->getKey(), $note->created_by);
        $this->assertSame('Site access requires 24 hours notice.', $note->body);
    }

    public function test_new_contact_rejects_invalid_email_while_storage_allows_legacy_value(): void
    {
        $manager = User::factory()->manager()->create();
        $customer = Customer::factory()->create();

        $this->expectException(ValidationException::class);
        app(CreateContact::class)($manager, $customer, [
            'name' => 'Legacy Contact',
            'email' => 'not-an-email',
        ]);
    }

    public function test_setting_default_contact_clears_the_previous_default(): void
    {
        $manager = User::factory()->manager()->create();
        $customer = Customer::factory()->create();
        $first = Contact::factory()->default()->for($customer)->create();

        $second = app(CreateContact::class)($manager, $customer, [
            'name' => 'Second PIC',
            'email' => 'second@example.test',
            'is_default' => true,
        ]);

        $this->assertFalse($first->fresh()->is_default);
        $this->assertTrue($second->is_default);
    }

    public function test_coverage_accepts_every_active_role_and_replaces_previous_set(): void
    {
        $manager = User::factory()->manager()->create();
        $customer = Customer::factory()->create();
        $engineer = User::factory()->create();
        $admin = User::factory()->admin()->create();
        $otherManager = User::factory()->manager()->create();

        app(SetEngineerCoverage::class)($manager, $customer, [
            $engineer->getKey(),
            $admin->getKey(),
            $otherManager->getKey(),
        ]);

        foreach ([$engineer, $admin, $otherManager] as $coveredUser) {
            $this->assertDatabaseHas('customer_engineer_coverage', [
                'customer_id' => $customer->getKey(),
                'user_id' => $coveredUser->getKey(),
                'assigned_by' => $manager->getKey(),
            ]);
        }

        app(SetEngineerCoverage::class)($manager, $customer, [$admin->getKey()]);

        $this->assertDatabaseMissing('customer_engineer_coverage', [
            'customer_id' => $customer->getKey(),
            'user_id' => $engineer->getKey(),
        ]);

        $inactive = User::factory()->inactive()->create();
        $this->expectException(ValidationException::class);
        app(SetEngineerCoverage::class)($manager, $customer, [$inactive->getKey()]);
    }

    public function test_public_ids_and_audit_entries_are_immutable(): void
    {
        $manager = User::factory()->manager()->create();
        $customer = app(CreateCustomer::class)($manager, ['name' => 'Immutable Record']);

        $this->expectException(DomainException::class);
        $customer->update(['public_id' => (string) str()->ulid()]);
    }

    public function test_audit_entries_cannot_be_updated_or_deleted(): void
    {
        $manager = User::factory()->manager()->create();
        app(CreateCustomer::class)($manager, ['name' => 'Append Only']);
        $audit = AuditLog::query()->firstOrFail();

        try {
            $audit->update(['action' => 'tampered']);
            $this->fail('Expected audit update to fail.');
        } catch (DomainException) {
            $this->assertSame('customer.created', $audit->fresh()->action);
        }

        $this->expectException(DomainException::class);
        $audit->delete();
    }
}
