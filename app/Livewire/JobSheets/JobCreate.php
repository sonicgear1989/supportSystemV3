<?php

namespace App\Livewire\JobSheets;

use App\Domain\JobSheets\Actions\CreateJobSheet;
use App\Domain\JobSheets\Data\CreateJobSheetData;
use App\Domain\JobSheets\Enums\ServiceType;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\JobSheet;
use App\Models\User;
use App\Support\UiText;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Component;

final class JobCreate extends Component
{
    public string $customerId = '';

    public string $customerSearch = '';

    public string $contactId = '';

    public string $contactSearch = '';

    public string $engineerId = '';

    public string $serviceAt = '';

    public string $serviceType = 'R';

    public string $remarks = '';

    public function mount(): void
    {
        Gate::authorize('create', JobSheet::class);
        $this->engineerId = (string) Auth::id();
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
            ->get(['id', 'name']);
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
            ->get(['id', 'name', 'is_default']);
    }

    /** @return Collection<int, User> */
    #[Computed]
    public function engineers(): Collection
    {
        /** @var User $user */
        $user = Auth::user();

        return User::query()
            ->active()
            ->when(! $user->canManage(), fn ($query) => $query->whereKey($user->getKey()))
            ->orderBy('name')
            ->get(['id', 'name', 'role']);
    }

    public function save(CreateJobSheet $create): void
    {
        /** @var User $actor */
        $actor = Auth::user();

        $validated = $this->validate([
            'customerId' => ['required', 'integer', function (string $attribute, mixed $value, \Closure $fail) use ($actor): void {
                if (! Customer::query()->visibleTo($actor)->active()->whereKey($value)->exists()) {
                    $fail('Select a customer you can access.');
                }
            }],
            'contactId' => ['nullable', 'integer', Rule::exists('contacts', 'id')->where(fn ($query) => $query
                ->where('customer_id', $this->customerId)
                ->where('is_active', true))],
            'engineerId' => ['nullable', 'integer', Rule::exists('users', 'id')->where('is_active', true)],
            'serviceAt' => ['nullable', 'date'],
            'serviceType' => ['required', Rule::enum(ServiceType::class)],
            'remarks' => ['nullable', 'string', 'max:10000'],
        ]);

        $customer = Customer::query()->visibleTo($actor)->active()->findOrFail($validated['customerId']);
        $contact = filled($validated['contactId'])
            ? $customer->contacts()->active()->findOrFail($validated['contactId'])
            : null;
        $job = $create($actor, new CreateJobSheetData(
            customer: $customer,
            contact: $contact,
            engineer: filled($validated['engineerId']) ? User::query()->findOrFail($validated['engineerId']) : null,
            serviceAt: filled($validated['serviceAt'])
                ? Carbon::createFromFormat('Y-m-d\TH:i', $validated['serviceAt'], config('app.display_timezone'))->utc()
                : null,
            serviceType: ServiceType::from($validated['serviceType']),
            remarks: $validated['remarks'] ?: null,
        ));

        session()->flash('status', "{$job->job_number} created.");
        $this->redirectRoute('jobs.show', $job, navigate: true);
    }

    public function render(): View
    {
        return view('livewire.job-sheets.job-create')
            ->layout('layouts.app', ['title' => 'New job sheet']);
    }

    private function resetContactSelection(): void
    {
        $this->contactId = '';
        $this->contactSearch = '';
        unset($this->contacts);
    }
}
