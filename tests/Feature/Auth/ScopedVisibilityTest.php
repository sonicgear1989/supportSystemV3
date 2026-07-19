<?php

namespace Tests\Feature\Auth;

use App\Livewire\Cases\CaseCreate;
use App\Livewire\Cases\CaseIndex;
use App\Livewire\Customers\Index as CustomerIndex;
use App\Livewire\Customers\Show as CustomerShow;
use App\Livewire\JobSheets\JobCreate;
use App\Livewire\JobSheets\JobIndex;
use App\Models\CaseRecord;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\JobSheet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class ScopedVisibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_engineer_cannot_view_unrelated_customer_case_or_job(): void
    {
        $engineer = User::factory()->create();
        $otherEngineer = User::factory()->create();
        $customer = Customer::factory()->create([
            'name' => 'Unrelated Customer',
            'preferred_handler_id' => $otherEngineer->getKey(),
        ]);
        $case = CaseRecord::factory()->create([
            'customer_id' => $customer->getKey(),
            'customer_name' => $customer->name,
            'handler_id' => $otherEngineer->getKey(),
        ]);
        $job = JobSheet::factory()->create([
            'customer_id' => $customer->getKey(),
            'customer_name' => $customer->name,
            'engineer_id' => $otherEngineer->getKey(),
        ]);

        $this->actingAs($engineer);

        $this->get(route('customers.show', $customer))->assertForbidden();
        $this->get(route('cases.show', $case))->assertForbidden();
        $this->get(route('jobs.show', $job))->assertForbidden();
    }

    public function test_engineer_can_view_records_connected_by_preference_coverage_or_assignment(): void
    {
        $engineer = User::factory()->create();
        $otherEngineer = User::factory()->create();

        $preferredCustomer = Customer::factory()->create([
            'name' => 'Preferred Customer',
            'preferred_handler_id' => $engineer->getKey(),
        ]);
        $coverageCustomer = Customer::factory()->create([
            'name' => 'Coverage Customer',
            'preferred_handler_id' => $otherEngineer->getKey(),
        ]);
        $coverageCustomer->coverageEngineers()->attach($engineer, [
            'public_id' => (string) Str::ulid(),
        ]);

        $preferredCase = CaseRecord::factory()->create([
            'customer_id' => $preferredCustomer->getKey(),
            'customer_name' => $preferredCustomer->name,
            'handler_id' => $otherEngineer->getKey(),
        ]);
        $coverageCase = CaseRecord::factory()->create([
            'customer_id' => $coverageCustomer->getKey(),
            'customer_name' => $coverageCustomer->name,
            'handler_id' => $otherEngineer->getKey(),
        ]);
        $assignedCaseCustomer = Customer::factory()->create([
            'name' => 'Case Assignment Customer',
            'preferred_handler_id' => $otherEngineer->getKey(),
        ]);
        $assignedCase = CaseRecord::factory()->create([
            'customer_id' => $assignedCaseCustomer->getKey(),
            'customer_name' => $assignedCaseCustomer->name,
            'handler_id' => $engineer->getKey(),
        ]);
        $assignedJobCustomer = Customer::factory()->create([
            'name' => 'Job Assignment Customer',
            'preferred_handler_id' => $otherEngineer->getKey(),
        ]);
        $assignedJob = JobSheet::factory()->create([
            'customer_id' => $assignedJobCustomer->getKey(),
            'customer_name' => $assignedJobCustomer->name,
            'engineer_id' => $engineer->getKey(),
        ]);

        $this->actingAs($engineer);

        foreach ([$preferredCustomer, $coverageCustomer, $assignedCaseCustomer, $assignedJobCustomer] as $customer) {
            $this->get(route('customers.show', $customer))->assertOk();
        }

        foreach ([$preferredCase, $coverageCase, $assignedCase] as $case) {
            $this->get(route('cases.show', $case))->assertOk();
        }

        $this->get(route('jobs.show', $assignedJob))->assertOk();
    }

    public function test_engineer_indexes_include_connected_records_and_exclude_unrelated_records(): void
    {
        $engineer = User::factory()->create();
        $otherEngineer = User::factory()->create();

        $unrelatedCustomer = Customer::factory()->create([
            'name' => 'Unrelated Customer',
            'preferred_handler_id' => $otherEngineer->getKey(),
        ]);
        $unrelatedCase = CaseRecord::factory()->create([
            'case_number' => 'CASE-UNRELATED',
            'customer_id' => $unrelatedCustomer->getKey(),
            'customer_name' => $unrelatedCustomer->name,
            'handler_id' => $otherEngineer->getKey(),
        ]);
        $unrelatedJob = JobSheet::factory()->create([
            'job_number' => 'JS-UNRELATED',
            'customer_id' => $unrelatedCustomer->getKey(),
            'customer_name' => $unrelatedCustomer->name,
            'engineer_id' => $otherEngineer->getKey(),
        ]);

        $preferredCustomer = Customer::factory()->create([
            'name' => 'Preferred Customer',
            'preferred_handler_id' => $engineer->getKey(),
        ]);
        $preferredCase = CaseRecord::factory()->create([
            'case_number' => 'CASE-PREFERRED',
            'customer_id' => $preferredCustomer->getKey(),
            'customer_name' => $preferredCustomer->name,
            'handler_id' => $otherEngineer->getKey(),
        ]);

        $coverageCustomer = Customer::factory()->create([
            'name' => 'Coverage Customer',
            'preferred_handler_id' => $otherEngineer->getKey(),
        ]);
        $coverageCustomer->coverageEngineers()->attach($engineer, [
            'public_id' => (string) Str::ulid(),
        ]);
        $coverageCase = CaseRecord::factory()->create([
            'case_number' => 'CASE-COVERAGE',
            'customer_id' => $coverageCustomer->getKey(),
            'customer_name' => $coverageCustomer->name,
            'handler_id' => $otherEngineer->getKey(),
        ]);

        $assignedCaseCustomer = Customer::factory()->create([
            'name' => 'Case Assignment Customer',
            'preferred_handler_id' => $otherEngineer->getKey(),
        ]);
        $assignedCase = CaseRecord::factory()->create([
            'case_number' => 'CASE-ASSIGNED',
            'customer_id' => $assignedCaseCustomer->getKey(),
            'customer_name' => $assignedCaseCustomer->name,
            'handler_id' => $engineer->getKey(),
        ]);

        $assignedJobCustomer = Customer::factory()->create([
            'name' => 'Job Assignment Customer',
            'preferred_handler_id' => $otherEngineer->getKey(),
        ]);
        $assignedJob = JobSheet::factory()->create([
            'job_number' => 'JS-ASSIGNED',
            'customer_id' => $assignedJobCustomer->getKey(),
            'customer_name' => $assignedJobCustomer->name,
            'engineer_id' => $engineer->getKey(),
        ]);

        $this->actingAs($engineer);

        Livewire::test(CustomerIndex::class)
            ->assertSee($preferredCustomer->name)
            ->assertSee($coverageCustomer->name)
            ->assertSee($assignedCaseCustomer->name)
            ->assertSee($assignedJobCustomer->name)
            ->assertDontSee($unrelatedCustomer->name);

        Livewire::test(CaseIndex::class)
            ->assertSee($preferredCase->case_number)
            ->assertSee($coverageCase->case_number)
            ->assertSee($assignedCase->case_number)
            ->assertDontSee($unrelatedCase->case_number);

        Livewire::test(JobIndex::class)
            ->assertSee($assignedJob->job_number)
            ->assertDontSee($unrelatedJob->job_number);
    }

    public function test_create_screens_reject_forged_customer_and_contact_ids(): void
    {
        $engineer = User::factory()->create();
        $otherEngineer = User::factory()->create();
        $unrelatedCustomer = Customer::factory()->create([
            'preferred_handler_id' => $otherEngineer->getKey(),
        ]);
        $unrelatedContact = Contact::factory()->for($unrelatedCustomer)->create();

        $this->actingAs($engineer);
        Livewire::test(CaseCreate::class)
            ->set('customerId', (string) $unrelatedCustomer->getKey())
            ->set('contactId', (string) $unrelatedContact->getKey())
            ->set('title', 'Forged customer')
            ->set('description', 'The selected customer is outside this actor’s visibility.')
            ->call('save')
            ->assertHasErrors(['customerId']);

        Livewire::test(JobCreate::class)
            ->set('customerId', (string) $unrelatedCustomer->getKey())
            ->set('contactId', (string) $unrelatedContact->getKey())
            ->call('save')
            ->assertHasErrors(['customerId']);
    }

    public function test_create_screen_comboboxes_select_customer_and_contact_in_one_control_each(): void
    {
        $admin = User::factory()->admin()->create();
        $customer = Customer::factory()->create(['name' => 'ABC Enterprise']);
        $contact = Contact::factory()->for($customer)->create(['name' => 'Rina Lim']);

        $this->actingAs($admin);

        foreach ([CaseCreate::class, JobCreate::class] as $component) {
            Livewire::test($component)
                ->assertSee('Search or select a customer')
                ->call('selectCustomer', $customer->getKey())
                ->assertSet('customerId', (string) $customer->getKey())
                ->assertSet('customerSearch', 'ABC Enterprise')
                ->assertSee('Rina Lim')
                ->call('selectContact', $contact->getKey())
                ->assertSet('contactId', (string) $contact->getKey())
                ->assertSet('contactSearch', 'Rina Lim')
                ->set('contactSearch', 'Different contact')
                ->assertSet('contactId', '')
                ->set('customerSearch', 'Different customer')
                ->assertSet('customerId', '')
                ->assertSet('contactId', '');
        }
    }

    public function test_case_and_job_filters_select_customer_in_one_searchable_control(): void
    {
        $admin = User::factory()->admin()->create();
        $customer = Customer::factory()->create(['name' => 'ABC Enterprise']);

        $this->actingAs($admin);

        foreach ([CaseIndex::class, JobIndex::class] as $component) {
            Livewire::test($component)
                ->assertSee('All Customers')
                ->call('selectCustomer', $customer->getKey())
                ->assertSet('customer', (string) $customer->getKey())
                ->assertSet('customerSearch', 'ABC Enterprise')
                ->set('customerSearch', 'Different Customer')
                ->assertSet('customer', '')
                ->call('clearCustomer')
                ->assertSet('customerSearch', '');
        }
    }

    public function test_manager_assignment_lists_include_active_users_from_every_role(): void
    {
        $manager = User::factory()->manager()->create(['name' => 'Manager Owner']);
        $admin = User::factory()->admin()->create(['name' => 'Admin Owner']);
        $engineer = User::factory()->create(['name' => 'Engineer Owner']);
        $inactive = User::factory()->inactive()->create(['name' => 'Inactive Owner']);

        $this->actingAs($manager);

        Livewire::test(CaseCreate::class)
            ->assertSee('Manager Owner · Manager')
            ->assertSee('Admin Owner · Admin')
            ->assertSee('Engineer Owner · Engineer')
            ->assertDontSee($inactive->name);

        Livewire::test(JobCreate::class)
            ->assertSee('Manager Owner · Manager')
            ->assertSee('Admin Owner · Admin')
            ->assertSee('Engineer Owner · Engineer')
            ->assertDontSee($inactive->name);
    }

    public function test_customer_workspace_reauthorizes_and_scopes_job_history_on_refresh(): void
    {
        $engineer = User::factory()->create();
        $otherEngineer = User::factory()->create();
        $customer = Customer::factory()->create([
            'preferred_handler_id' => $engineer->getKey(),
        ]);
        $visibleJob = JobSheet::factory()->create([
            'job_number' => 'JS-VISIBLE-HISTORY',
            'customer_id' => $customer->getKey(),
            'customer_name' => $customer->name,
            'engineer_id' => $engineer->getKey(),
        ]);
        $hiddenJob = JobSheet::factory()->create([
            'job_number' => 'JS-HIDDEN-HISTORY',
            'customer_id' => $customer->getKey(),
            'customer_name' => $customer->name,
            'engineer_id' => $otherEngineer->getKey(),
        ]);

        $this->actingAs($engineer);
        $component = Livewire::test(CustomerShow::class, ['customer' => $customer])
            ->set('tab', 'history')
            ->assertSee($visibleJob->job_number)
            ->assertDontSee($hiddenJob->job_number);

        $customer->update(['preferred_handler_id' => $otherEngineer->getKey()]);
        $visibleJob->update(['engineer_id' => $otherEngineer->getKey()]);

        $component->call('$refresh')->assertForbidden();
    }
}
