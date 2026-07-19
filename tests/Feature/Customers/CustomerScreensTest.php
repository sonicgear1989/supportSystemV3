<?php

namespace Tests\Feature\Customers;

use App\Livewire\Customers\Index;
use App\Livewire\Customers\Show;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Tests\TestCase;

class CustomerScreensTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        if (! Route::has('customers.index')) {
            Route::get('/__tests/customers', Index::class)->name('customers.index');
        }

        if (! Route::has('customers.show')) {
            Route::get('/__tests/customers/{customer}', Show::class)->name('customers.show');
        }
    }

    public function test_customer_directory_is_searchable(): void
    {
        $engineer = User::factory()->create();
        Customer::factory()->create(['name' => 'Northstar Manufacturing', 'preferred_handler_id' => $engineer->getKey()]);
        Customer::factory()->create(['name' => 'Harbour Systems', 'preferred_handler_id' => $engineer->getKey()]);

        $this->actingAs($engineer);
        Livewire::test(Index::class)
            ->assertSee('Northstar Manufacturing')
            ->set('search', 'Harbour')
            ->assertSee('Harbour Systems')
            ->assertDontSee('Northstar Manufacturing');
    }

    public function test_manager_can_open_and_cancel_the_new_customer_sheet(): void
    {
        $manager = User::factory()->manager()->create();

        $this->actingAs($manager);
        Livewire::test(Index::class)
            ->assertSet('showCreate', false)
            ->call('openCreate')
            ->assertSet('showCreate', true)
            ->assertSee('New Customer')
            ->set('name', 'Unsaved customer')
            ->call('closeCreate')
            ->assertSet('showCreate', false)
            ->assertSet('name', '');
    }

    public function test_manager_can_add_contact_and_note_in_customer_workspace(): void
    {
        $manager = User::factory()->manager()->create();
        $customer = Customer::factory()->create();

        $this->actingAs($manager);
        Livewire::test(Show::class, ['customer' => $customer])
            ->set('tab', 'contacts')
            ->set('contact_name', 'Rina Lim')
            ->set('contact_email', 'rina@example.test')
            ->set('contact_is_default', true)
            ->call('addContact')
            ->assertHasNoErrors()
            ->set('tab', 'notes')
            ->set('note_body', 'Access via loading bay after 09:00.')
            ->call('addNote')
            ->assertHasNoErrors()
            ->assertSee('Access via loading bay after 09:00.');

        $this->assertDatabaseHas('contacts', [
            'customer_id' => $customer->getKey(),
            'name' => 'Rina Lim',
            'is_default' => true,
        ]);
    }

    public function test_coverage_lists_active_users_from_every_role(): void
    {
        $manager = User::factory()->manager()->create(['name' => 'Manager Coverage User']);
        $admin = User::factory()->admin()->create(['name' => 'Admin Coverage User']);
        $engineer = User::factory()->create(['name' => 'Engineer Coverage User']);
        $inactive = User::factory()->inactive()->create(['name' => 'Inactive Coverage User']);
        $customer = Customer::factory()->create();

        $this->actingAs($manager);
        Livewire::test(Show::class, ['customer' => $customer])
            ->set('tab', 'coverage')
            ->assertSee('Team Coverage')
            ->assertSee($manager->name)
            ->assertSee($admin->name)
            ->assertSee($engineer->name)
            ->assertDontSee($inactive->name);
    }

    public function test_customer_overview_opens_in_read_mode_and_cancel_restores_the_saved_values(): void
    {
        $manager = User::factory()->manager()->create();
        $customer = Customer::factory()->create(['name' => 'Northstar Manufacturing']);

        $this->actingAs($manager);
        Livewire::test(Show::class, ['customer' => $customer])
            ->assertSet('editingCustomer', false)
            ->assertSee('Account Information')
            ->assertSee('Support Snapshot')
            ->call('beginCustomerEdit')
            ->assertSet('editingCustomer', true)
            ->assertSee('Edit Customer Details')
            ->set('name', 'Unsaved customer name')
            ->call('cancelCustomerEdit')
            ->assertSet('editingCustomer', false)
            ->assertSet('name', 'Northstar Manufacturing');
    }

    public function test_manager_can_edit_and_deactivate_a_contact(): void
    {
        $manager = User::factory()->manager()->create();
        $customer = Customer::factory()->create();
        $contact = Contact::factory()->for($customer)->create(['name' => 'Old Contact']);

        $this->actingAs($manager);
        Livewire::test(Show::class, ['customer' => $customer])
            ->set('tab', 'contacts')
            ->call('beginContactEdit', $contact->getKey())
            ->set('edit_contact_name', 'Updated Contact')
            ->set('edit_contact_is_active', false)
            ->call('saveContact')
            ->assertHasNoErrors()
            ->assertSee('Updated Contact');

        $this->assertDatabaseHas('contacts', [
            'id' => $contact->getKey(),
            'name' => 'Updated Contact',
            'is_active' => false,
        ]);
    }
}
