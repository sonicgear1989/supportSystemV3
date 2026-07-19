<?php

namespace App\Livewire\Customers;

use App\Domain\Customers\Actions\CreateCustomer;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url(as: 'group')]
    public string $group = '';

    #[Url]
    public string $status = 'active';

    public bool $showCreate = false;

    public string $name = '';

    public string $group_id = '';

    public string $address = '';

    public string $phone = '';

    public string $preferred_handler_id = '';

    public string $suspension_message = '';

    public function mount(): void
    {
        Gate::forUser($this->user())->authorize('viewAny', Customer::class);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedGroup(): void
    {
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function openCreate(): void
    {
        Gate::forUser($this->user())->authorize('create', Customer::class);
        $this->resetValidation();
        $this->showCreate = true;
    }

    public function closeCreate(): void
    {
        $this->resetCreateForm();
        $this->showCreate = false;
        $this->resetValidation();
        $this->dispatch('customer-create-closed');
    }

    public function createCustomer(CreateCustomer $createCustomer): mixed
    {
        $customer = $createCustomer($this->user(), [
            'name' => $this->name,
            'group_id' => $this->group_id !== '' ? (int) $this->group_id : null,
            'address' => $this->address !== '' ? $this->address : null,
            'phone' => $this->phone !== '' ? $this->phone : null,
            'preferred_handler_id' => $this->preferred_handler_id !== '' ? (int) $this->preferred_handler_id : null,
            'suspension_message' => $this->suspension_message !== '' ? $this->suspension_message : null,
            'is_active' => true,
        ]);

        $this->dispatch('customer-created', name: $customer->name);

        return redirect()->route('customers.show', $customer);
    }

    public function render(): mixed
    {
        return view('livewire.customers.index', [
            'customers' => $this->customers(),
            'groups' => CustomerGroup::query()->active()->orderBy('sort_order')->orderBy('name')->get(),
            'handlers' => User::query()->active()->orderBy('name')->get(),
        ])->layout('layouts.app', ['title' => 'Customers']);
    }

    /** @return LengthAwarePaginator<int, Customer> */
    private function customers(): LengthAwarePaginator
    {
        $user = $this->user();

        return Customer::query()
            ->visibleTo($user)
            ->with(['group', 'preferredHandler'])
            ->withCount(['contacts', 'notes'])
            ->when($this->search !== '', function ($query): void {
                $query->where(function ($query): void {
                    $query->where('name', 'like', '%'.$this->search.'%')
                        ->orWhere('phone', 'like', '%'.$this->search.'%')
                        ->orWhereHas('contacts', fn ($query) => $query
                            ->where('name', 'like', '%'.$this->search.'%')
                            ->orWhere('email', 'like', '%'.$this->search.'%'));
                });
            })
            ->when($this->group !== '', fn ($query) => $query->where('group_id', $this->group))
            ->when($this->status === 'active', fn ($query) => $query->where('is_active', true))
            ->when($this->status === 'inactive', fn ($query) => $query->where('is_active', false))
            ->orderBy('name')
            ->paginate(25);
    }

    private function user(): User
    {
        /** @var User $user */
        $user = Auth::user();

        return $user;
    }

    private function resetCreateForm(): void
    {
        $this->reset([
            'name',
            'group_id',
            'address',
            'phone',
            'preferred_handler_id',
            'suspension_message',
        ]);
    }
}
