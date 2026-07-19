<?php

namespace App\Livewire\Settings;

use App\Domain\Customers\Actions\CreateCustomerGroup;
use App\Domain\Customers\Actions\UpdateCustomerGroup;
use App\Models\CustomerGroup;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class CustomerGroups extends Component
{
    use AuthorizesRequests;
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    public ?int $editingId = null;

    public string $name = '';

    public int $sortOrder = 0;

    public bool $isActive = true;

    public bool $originalIsActive = true;

    public bool $confirmingDeactivation = false;

    public function mount(): void
    {
        abort_unless(Auth::user()->canManage(), 403);
    }

    public function edit(int $id): void
    {
        $group = CustomerGroup::withTrashed()->findOrFail($id);
        $this->authorize('update', $group);
        $this->editingId = $group->getKey();
        $this->name = $group->name;
        $this->sortOrder = $group->sort_order;
        $this->isActive = $group->is_active;
        $this->originalIsActive = $group->is_active;
        $this->confirmingDeactivation = false;
        $this->resetValidation();
    }

    public function createNew(): void
    {
        $this->authorize('create', CustomerGroup::class);
        $this->reset(['editingId', 'name']);
        $this->sortOrder = ((int) CustomerGroup::query()->max('sort_order')) + 10;
        $this->isActive = true;
        $this->originalIsActive = true;
        $this->confirmingDeactivation = false;
    }

    public function save(CreateCustomerGroup $createGroup, UpdateCustomerGroup $updateGroup): void
    {
        if ($this->editingId && $this->originalIsActive && ! $this->isActive && ! $this->confirmingDeactivation) {
            $this->confirmingDeactivation = true;

            return;
        }

        $group = $this->editingId ? CustomerGroup::withTrashed()->findOrFail($this->editingId) : new CustomerGroup;
        $input = ['name' => $this->name, 'sort_order' => $this->sortOrder, 'is_active' => $this->isActive];
        $group = $group->exists
            ? $updateGroup(Auth::user(), $group, $input)
            : $createGroup(Auth::user(), $input);
        $this->editingId = $group->getKey();
        $this->originalIsActive = $group->is_active;
        $this->confirmingDeactivation = false;
        session()->flash('success', 'Customer group saved.');
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        abort_unless(Auth::user()->canManage(), 403);

        return view('livewire.settings.customer-groups', [
            'groups' => CustomerGroup::withTrashed()
                ->withCount('customers')
                ->when($this->search !== '', fn (Builder $query) => $query
                    ->where('name', 'like', '%'.addcslashes(trim($this->search), '%_').'%'))
                ->orderBy('sort_order')
                ->orderBy('name')
                ->paginate(20),
        ])->layout('layouts.app', ['title' => 'Customer groups']);
    }
}
