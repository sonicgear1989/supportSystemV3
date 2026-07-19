<?php

namespace App\Livewire\Cases;

use App\Domain\Cases\Actions\RestoreCase;
use App\Domain\Cases\Enums\CaseStatus;
use App\Models\CaseRecord;
use App\Models\Customer;
use App\Models\User;
use App\Support\UiText;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class CaseIndex extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: 'open')]
    public string $scope = 'open';

    #[Url(except: '')]
    public string $priority = '';

    #[Url(except: '')]
    public string $customer = '';

    public string $customerSearch = '';

    #[Url(except: false)]
    public bool $following = false;

    public function mount(): void
    {
        if ($this->customer === '') {
            return;
        }

        /** @var User $user */
        $user = Auth::user();
        $selected = Customer::query()->visibleTo($user)->find($this->customer);

        if ($selected === null) {
            $this->customer = '';

            return;
        }

        $this->customerSearch = UiText::title((string) $selected->name);
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'scope', 'priority', 'customer', 'following'], true)) {
            $this->resetPage();
        }
    }

    public function updatedCustomerSearch(): void
    {
        unset($this->customers);

        if ($this->customer === '') {
            return;
        }

        /** @var User $user */
        $user = Auth::user();
        $selectedName = Customer::query()->visibleTo($user)->whereKey($this->customer)->value('name');

        if ($selectedName === null || mb_strtolower(trim($this->customerSearch)) !== mb_strtolower(UiText::title(trim((string) $selectedName)))) {
            $this->customer = '';
            unset($this->cases);
            $this->resetPage();
        }
    }

    public function selectCustomer(int $customerId): void
    {
        /** @var User $user */
        $user = Auth::user();
        $customer = Customer::query()->visibleTo($user)->findOrFail($customerId);

        $this->customer = (string) $customer->getKey();
        $this->customerSearch = UiText::title((string) $customer->name);
        unset($this->customers, $this->cases);
        $this->resetPage();
    }

    public function clearCustomer(): void
    {
        $this->customer = '';
        $this->customerSearch = '';
        unset($this->customers, $this->cases);
        $this->resetPage();
    }

    /** @return LengthAwarePaginator<int, CaseRecord> */
    #[Computed]
    public function cases(): LengthAwarePaginator
    {
        /** @var User $user */
        $user = Auth::user();

        return CaseRecord::query()
            ->when($this->scope === 'archived' && $user->canManage(), fn (Builder $query) => $query->onlyTrashed())
            ->when($this->scope === 'archived' && ! $user->canManage(), fn (Builder $query) => $query->whereRaw('1 = 0'))
            ->visibleTo($user)
            ->with(['customer', 'handler'])
            ->withMax('activities', 'created_at')
            ->when($this->search !== '', function (Builder $query): void {
                $term = '%'.str_replace(['%', '_'], ['\\%', '\\_'], trim($this->search)).'%';
                $query->where(function (Builder $query) use ($term): void {
                    $query->where('case_number', 'like', $term)
                        ->orWhere('title', 'like', $term)
                        ->orWhere('customer_name', 'like', $term);
                });
            })
            ->when($this->priority === 'risk', fn (Builder $query) => $query->whereIn('priority', ['H', 'U']))
            ->when($this->priority !== '' && $this->priority !== 'risk', fn (Builder $query) => $query->where('priority', $this->priority))
            ->when($this->customer !== '', fn (Builder $query) => $query->where('customer_id', $this->customer))
            ->when($this->following, fn (Builder $query) => $query
                ->followedWithChangesFor($user))
            ->when($this->scope === 'open', fn (Builder $query) => $query->open())
            ->when($this->scope === 'mine', fn (Builder $query) => $query->open()->handledBy($user))
            ->when($this->scope === 'waiting', fn (Builder $query) => $query->whereIn('status', [
                CaseStatus::OnHold->value,
                CaseStatus::PendingCustomer->value,
                CaseStatus::Pending->value,
            ]))
            ->when($this->scope === 'closed', fn (Builder $query) => $query->where('status', CaseStatus::Closed->value))
            ->when($this->following, fn (Builder $query) => $query->orderByDesc('activities_max_created_at'))
            ->when(! $this->following, fn (Builder $query) => $query->latest('reported_at'))
            ->paginate(20);
    }

    public function restoreCase(string $publicId, RestoreCase $restore): void
    {
        $case = CaseRecord::query()->onlyTrashed()->where('public_id', $publicId)->firstOrFail();
        $restore(Auth::user(), $case);
        unset($this->cases);
        session()->flash('status', "{$case->case_number} restored.");
    }

    /** @return Collection<int, Customer> */
    #[Computed]
    public function customers(): Collection
    {
        /** @var User $user */
        $user = Auth::user();

        return Customer::query()
            ->visibleTo($user)
            ->when($this->customerSearch !== '', function (Builder $query): void {
                $term = '%'.addcslashes(trim($this->customerSearch), '%_').'%';
                $query->where(function (Builder $matches) use ($term): void {
                    $matches->where('name', 'like', $term);
                    if ($this->customer !== '') {
                        $matches->orWhere('id', (int) $this->customer);
                    }
                });
            })
            ->orderBy('name')
            ->limit(50)
            ->get(['id', 'public_id', 'name']);
    }

    /** @return array<string, string> */
    public function scopeOptions(): array
    {
        $options = [
            'open' => 'Open',
            'mine' => 'Mine',
            'waiting' => 'Waiting',
            'closed' => 'Closed',
            'all' => 'All',
        ];

        if (Auth::user()->canManage()) {
            $options['archived'] = 'Archived';
        }

        return $options;
    }

    public function render(): View
    {
        Gate::authorize('viewAny', CaseRecord::class);

        return view('livewire.cases.case-index')
            ->layout('layouts.app', ['title' => 'Cases']);
    }
}
