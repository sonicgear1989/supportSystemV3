<?php

namespace App\Livewire\Cases;

use App\Domain\Cases\Actions\CreateCase;
use App\Domain\Cases\Data\CreateCaseData;
use App\Domain\Cases\Enums\Priority;
use App\Models\CaseRecord;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\User;
use App\Support\UiText;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Component;

class CaseCreate extends Component
{
    public string $customerId = '';

    public string $customerSearch = '';

    public string $contactId = '';

    public string $contactSearch = '';

    public string $handlerId = '';

    public string $title = '';

    public string $description = '';

    public string $priority = Priority::Normal->value;

    public string $reportedAt = '';

    public string $documentNumber = '';

    public function mount(): void
    {
        /** @var User $user */
        $user = Auth::user();
        $this->handlerId = (string) $user->getKey();
        $this->reportedAt = now(config('app.display_timezone'))->format('Y-m-d\TH:i');
    }

    public function updatedCustomerId(): void
    {
        $this->resetContactSelection();
        unset($this->selectedCustomer);
    }

    public function updatedCustomerSearch(): void
    {
        unset($this->customers);

        if ($this->customerId === '') {
            return;
        }

        $selectedName = $this->selectedCustomer()?->name;
        if ($selectedName === null || mb_strtolower(trim($this->customerSearch)) !== mb_strtolower(UiText::title(trim((string) $selectedName)))) {
            $this->customerId = '';
            $this->resetContactSelection();
            unset($this->selectedCustomer);
        }
    }

    public function selectCustomer(int $customerId): void
    {
        /** @var User $user */
        $user = Auth::user();
        $customer = Customer::query()->visibleTo($user)->active()->findOrFail($customerId);

        $this->customerId = (string) $customer->getKey();
        $this->customerSearch = UiText::title((string) $customer->name);
        $this->resetContactSelection();
        unset($this->selectedCustomer, $this->customers);
    }

    public function updatedContactSearch(): void
    {
        unset($this->contacts);

        if ($this->contactId === '') {
            return;
        }

        $contact = Contact::query()
            ->active()
            ->where('customer_id', $this->customerId)
            ->find($this->contactId);

        if ($contact === null || mb_strtolower(trim($this->contactSearch)) !== mb_strtolower(UiText::title(trim((string) $contact->name)))) {
            $this->contactId = '';
        }
    }

    public function selectContact(int $contactId): void
    {
        $customer = $this->selectedCustomer();
        abort_if($customer === null, 404);

        $contact = Contact::query()
            ->active()
            ->where('customer_id', $customer->getKey())
            ->findOrFail($contactId);

        $this->contactId = (string) $contact->getKey();
        $this->contactSearch = UiText::title((string) $contact->name);
        unset($this->contacts);
    }

    public function clearContact(): void
    {
        $this->resetContactSelection();
    }

    /** @return Collection<int, Customer> */
    #[Computed]
    public function customers(): Collection
    {
        /** @var User $user */
        $user = Auth::user();

        return Customer::query()
            ->visibleTo($user)
            ->active()
            ->when($this->customerSearch !== '', function (Builder $query): void {
                $term = '%'.addcslashes(trim($this->customerSearch), '%_').'%';
                $query->where(function (Builder $matches) use ($term): void {
                    $matches->where('name', 'like', $term);
                    if ($this->customerId !== '') {
                        $matches->orWhere('id', (int) $this->customerId);
                    }
                });
            })
            ->orderBy('name')
            ->limit(50)
            ->get();
    }

    #[Computed]
    public function selectedCustomer(): ?Customer
    {
        if ($this->customerId === '') {
            return null;
        }

        /** @var User $user */
        $user = Auth::user();

        return Customer::query()->visibleTo($user)->active()->find($this->customerId);
    }

    /** @return Collection<int, Contact> */
    #[Computed]
    public function contacts(): Collection
    {
        $customerId = $this->selectedCustomer()?->getKey();

        return Contact::query()
            ->active()
            ->when($customerId !== null, fn (Builder $query) => $query->where('customer_id', $customerId))
            ->when($customerId === null, fn (Builder $query) => $query->whereRaw('1 = 0'))
            ->when($this->contactSearch !== '', function (Builder $query): void {
                $term = '%'.addcslashes(trim($this->contactSearch), '%_').'%';
                $query->where(function (Builder $matches) use ($term): void {
                    $matches->where('name', 'like', $term);
                    if ($this->contactId !== '') {
                        $matches->orWhere('id', (int) $this->contactId);
                    }
                });
            })
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->limit(50)
            ->get();
    }

    /** @return Collection<int, User> */
    #[Computed]
    public function handlers(): Collection
    {
        /** @var User $user */
        $user = Auth::user();

        return User::query()
            ->active()
            ->when(! $user->canManage(), fn (Builder $query) => $query->whereKey($user->getKey()))
            ->orderBy('name')
            ->get(['id', 'public_id', 'name', 'role']);
    }

    public function save(CreateCase $createCase): mixed
    {
        Gate::authorize('create', CaseRecord::class);

        /** @var User $actor */
        $actor = Auth::user();

        $validated = $this->validate([
            'customerId' => ['required', 'integer', function (string $attribute, mixed $value, \Closure $fail) use ($actor): void {
                if (! Customer::query()->visibleTo($actor)->active()->whereKey($value)->exists()) {
                    $fail('Select a customer you can access.');
                }
            }],
            'contactId' => [
                'nullable',
                'integer',
                Rule::exists('contacts', 'id')->where(fn ($query) => $query
                    ->where('customer_id', $this->customerId)
                    ->where('is_active', true)),
            ],
            'handlerId' => ['required', 'integer', Rule::exists('users', 'id')->where('is_active', true)],
            'title' => ['required', 'string', 'max:180'],
            'description' => ['required', 'string', 'max:20000'],
            'priority' => ['required', Rule::enum(Priority::class)],
            'reportedAt' => ['required', 'date'],
            'documentNumber' => ['nullable', 'string', 'max:64'],
        ]);

        $case = $createCase($actor, new CreateCaseData(
            customerId: (int) $validated['customerId'],
            contactId: filled($validated['contactId'] ?? null) ? (int) $validated['contactId'] : null,
            handlerId: (int) $validated['handlerId'],
            title: $validated['title'],
            description: $validated['description'],
            priority: Priority::from($validated['priority']),
            reportedAt: CarbonImmutable::createFromFormat(
                'Y-m-d\TH:i',
                $validated['reportedAt'],
                config('app.display_timezone'),
            )->utc(),
            documentNumber: $validated['documentNumber'] ?: null,
        ));

        session()->flash('status', "{$case->case_number} created.");

        return $this->redirectRoute('cases.show', ['caseRecord' => $case], navigate: true);
    }

    public function render(): View
    {
        Gate::authorize('create', CaseRecord::class);

        return view('livewire.cases.case-create')
            ->layout('layouts.app', ['title' => 'New case']);
    }

    private function resetContactSelection(): void
    {
        $this->contactId = '';
        $this->contactSearch = '';
        unset($this->contacts);
    }
}
