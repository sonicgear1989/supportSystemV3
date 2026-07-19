<?php

namespace App\Livewire\Customers;

use App\Domain\Customers\Actions\AddCustomerNote;
use App\Domain\Customers\Actions\CreateContact;
use App\Domain\Customers\Actions\SetEngineerCoverage;
use App\Domain\Customers\Actions\UpdateContact;
use App\Domain\Customers\Actions\UpdateCustomer;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

class Show extends Component
{
    #[Locked]
    public Customer $customer;

    #[Url]
    public string $tab = 'overview';

    public string $name = '';

    public string $group_id = '';

    public string $address = '';

    public string $phone = '';

    public string $preferred_handler_id = '';

    public string $suspension_message = '';

    public bool $is_active = true;

    public bool $editingCustomer = false;

    public bool $confirmingCustomerDeactivation = false;

    #[Locked]
    public bool $customerWasActive = true;

    #[Locked]
    public int $contactsLimit = 20;

    #[Locked]
    public int $notesLimit = 20;

    #[Locked]
    public int $caseHistoryLimit = 10;

    #[Locked]
    public int $jobHistoryLimit = 10;

    public string $contact_name = '';

    public string $contact_email = '';

    public string $contact_phone = '';

    public string $contact_mobile = '';

    public bool $contact_is_default = false;

    #[Locked]
    public ?int $editing_contact_id = null;

    public string $edit_contact_name = '';

    public string $edit_contact_email = '';

    public string $edit_contact_phone = '';

    public string $edit_contact_mobile = '';

    public bool $edit_contact_is_default = false;

    public bool $edit_contact_is_active = true;

    public string $note_body = '';

    /** @var list<int|string> */
    public array $coverage_user_ids = [];

    public function mount(Customer $customer): void
    {
        Gate::forUser($this->user())->authorize('view', $customer);
        $this->customer = $customer;
        $this->fillCustomerForm();
        $this->coverage_user_ids = $customer->coverageEngineers()->pluck('users.id')->all();
    }

    public function saveCustomer(UpdateCustomer $updateCustomer): void
    {
        if ($this->customerWasActive && ! $this->is_active && ! $this->confirmingCustomerDeactivation) {
            $this->confirmingCustomerDeactivation = true;

            return;
        }

        $this->customer = $updateCustomer($this->user(), $this->customer, [
            'name' => $this->name,
            'group_id' => $this->group_id !== '' ? (int) $this->group_id : null,
            'address' => $this->address !== '' ? $this->address : null,
            'phone' => $this->phone !== '' ? $this->phone : null,
            'preferred_handler_id' => $this->preferred_handler_id !== '' ? (int) $this->preferred_handler_id : null,
            'suspension_message' => $this->suspension_message !== '' ? $this->suspension_message : null,
            'is_active' => $this->is_active,
        ]);
        $this->fillCustomerForm();
        $this->editingCustomer = false;
        $this->confirmingCustomerDeactivation = false;
        $this->dispatch('customer-saved');
    }

    public function confirmCustomerDeactivation(UpdateCustomer $updateCustomer): void
    {
        $this->confirmingCustomerDeactivation = true;
        $this->saveCustomer($updateCustomer);
    }

    public function beginCustomerEdit(): void
    {
        Gate::forUser($this->user())->authorize('update', $this->customer);
        $this->fillCustomerForm();
        $this->editingCustomer = true;
        $this->confirmingCustomerDeactivation = false;
        $this->resetValidation();
    }

    public function cancelCustomerEdit(): void
    {
        $this->fillCustomerForm();
        $this->editingCustomer = false;
        $this->confirmingCustomerDeactivation = false;
        $this->resetValidation();
    }

    public function addContact(CreateContact $createContact): void
    {
        $this->validate([
            'contact_name' => ['required', 'string', 'max:255'],
            'contact_email' => ['nullable', 'email:rfc', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:80'],
            'contact_mobile' => ['nullable', 'string', 'max:80'],
        ]);

        $createContact($this->user(), $this->customer, [
            'name' => $this->contact_name,
            'email' => $this->contact_email !== '' ? $this->contact_email : null,
            'phone' => $this->contact_phone !== '' ? $this->contact_phone : null,
            'mobile' => $this->contact_mobile !== '' ? $this->contact_mobile : null,
            'is_default' => $this->contact_is_default,
            'is_active' => true,
        ]);
        $this->reset('contact_name', 'contact_email', 'contact_phone', 'contact_mobile', 'contact_is_default');
        $this->dispatch('contact-added');
    }

    public function addNote(AddCustomerNote $addCustomerNote): void
    {
        $this->validate(['note_body' => ['required', 'string', 'max:10000']]);
        $addCustomerNote($this->user(), $this->customer, $this->note_body);
        $this->reset('note_body');
        $this->dispatch('note-added');
    }

    public function beginContactEdit(int $contactId): void
    {
        $contact = $this->customer->contacts()->findOrFail($contactId);
        Gate::forUser($this->user())->authorize('update', $contact);
        $this->editing_contact_id = $contact->getKey();
        $this->edit_contact_name = $contact->name;
        $this->edit_contact_email = $contact->email ?? '';
        $this->edit_contact_phone = $contact->phone ?? '';
        $this->edit_contact_mobile = $contact->mobile ?? '';
        $this->edit_contact_is_default = $contact->is_default;
        $this->edit_contact_is_active = $contact->is_active;
        $this->resetValidation();
    }

    public function cancelContactEdit(): void
    {
        $this->editing_contact_id = null;
        $this->reset(
            'edit_contact_name',
            'edit_contact_email',
            'edit_contact_phone',
            'edit_contact_mobile',
            'edit_contact_is_default',
        );
        $this->edit_contact_is_active = true;
        $this->resetValidation();
    }

    public function saveContact(UpdateContact $updateContact): void
    {
        $this->validate([
            'edit_contact_name' => ['required', 'string', 'max:255'],
            'edit_contact_email' => ['nullable', 'email:rfc', 'max:255'],
            'edit_contact_phone' => ['nullable', 'string', 'max:80'],
            'edit_contact_mobile' => ['nullable', 'string', 'max:80'],
            'edit_contact_is_default' => ['boolean'],
            'edit_contact_is_active' => ['boolean'],
        ]);

        $contact = $this->customer->contacts()->findOrFail($this->editing_contact_id);
        $updateContact($this->user(), $contact, [
            'name' => $this->edit_contact_name,
            'email' => $this->edit_contact_email !== '' ? $this->edit_contact_email : null,
            'phone' => $this->edit_contact_phone !== '' ? $this->edit_contact_phone : null,
            'mobile' => $this->edit_contact_mobile !== '' ? $this->edit_contact_mobile : null,
            'is_default' => $this->edit_contact_is_default,
            'is_active' => $this->edit_contact_is_active,
        ]);
        $this->cancelContactEdit();
        $this->dispatch('contact-updated');
    }

    public function saveCoverage(SetEngineerCoverage $setEngineerCoverage): void
    {
        $this->customer = $setEngineerCoverage($this->user(), $this->customer, $this->coverage_user_ids);
        $this->dispatch('coverage-saved');
    }

    public function selectTab(string $tab): void
    {
        if (in_array($tab, ['overview', 'contacts', 'notes', 'coverage', 'history'], true)) {
            $this->tab = $tab;
        }
    }

    public function loadMoreContacts(): void
    {
        $this->contactsLimit += 20;
    }

    public function loadMoreNotes(): void
    {
        $this->notesLimit += 20;
    }

    public function loadMoreCaseHistory(): void
    {
        $this->caseHistoryLimit += 10;
    }

    public function loadMoreJobHistory(): void
    {
        $this->jobHistoryLimit += 10;
    }

    public function render(): mixed
    {
        $user = $this->user();
        Gate::forUser($user)->authorize('view', $this->customer);
        $this->customer = Customer::query()->visibleTo($user)->whereKey($this->customer->getKey())->firstOrFail();

        $this->customer->load([
            'group',
            'preferredHandler',
            'coverageEngineers',
        ]);

        $contacts = $this->customer->contacts()
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->limit($this->contactsLimit)
            ->get();
        $notes = $this->customer->notes()
            ->with('author')
            ->limit($this->notesLimit)
            ->get();
        $caseQuery = $this->customer->cases()->visibleTo($user);
        $jobQuery = $this->customer->jobSheets()->visibleTo($user);
        $caseHistoryTotal = (clone $caseQuery)->count();
        $jobHistoryTotal = (clone $jobQuery)->count();
        $caseHistory = $caseQuery->latest('reported_at')->limit($this->caseHistoryLimit)->get();
        $jobHistory = $jobQuery->latest('service_at')->latest('id')->limit($this->jobHistoryLimit)->get();
        $contactsTotal = $this->customer->contacts()->count();
        $notesTotal = $this->customer->notes()->count();
        $this->customer->setRelation('contacts', $contacts);
        $this->customer->setRelation('notes', $notes);
        $this->customer->setRelation('cases', $caseHistory);
        $this->customer->setRelation('jobSheets', $jobHistory);

        return view('livewire.customers.show', [
            'caseHistoryTotal' => $caseHistoryTotal,
            'contactsTotal' => $contactsTotal,
            'groups' => CustomerGroup::query()->active()->orderBy('sort_order')->orderBy('name')->get(),
            'handlers' => User::query()->active()->orderBy('name')->get(),
            'jobHistoryTotal' => $jobHistoryTotal,
            'notesTotal' => $notesTotal,
            'coverageUsers' => User::query()->active()->orderBy('name')->get(['id', 'name', 'role']),
        ])->layout('layouts.app', ['title' => $this->customer->name]);
    }

    private function fillCustomerForm(): void
    {
        $this->name = $this->customer->name;
        $this->group_id = (string) ($this->customer->group_id ?? '');
        $this->address = $this->customer->address ?? '';
        $this->phone = $this->customer->phone ?? '';
        $this->preferred_handler_id = (string) ($this->customer->preferred_handler_id ?? '');
        $this->suspension_message = $this->customer->suspension_message ?? '';
        $this->is_active = $this->customer->is_active;
        $this->customerWasActive = $this->customer->is_active;
    }

    private function user(): User
    {
        /** @var User $user */
        $user = Auth::user();

        return $user;
    }
}
