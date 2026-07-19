<?php

namespace App\Livewire\JobSheets;

use App\Domain\JobSheets\Actions\RestoreJob;
use App\Domain\JobSheets\Enums\JobStatus;
use App\Models\Customer;
use App\Models\JobSheet;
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

final class JobIndex extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: 'open')]
    public string $scope = 'open';

    #[Url(except: '')]
    public string $customer = '';

    public string $customerSearch = '';

    #[Url(except: false)]
    public bool $timer = false;

    #[Url(except: '')]
    public string $month = '';

    public function mount(): void
    {
        if ($this->customer === '') {
            return;
        }

        /** @var User $user */
        $user = Auth::user();
        $selected = Customer::query()->visibleTo($user)->active()->find($this->customer);

        if ($selected === null) {
            $this->customer = '';

            return;
        }

        $this->customerSearch = UiText::title((string) $selected->name);
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'scope', 'customer', 'timer', 'month'], true)) {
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
        $selectedName = Customer::query()->visibleTo($user)->active()->whereKey($this->customer)->value('name');

        if ($selectedName === null || mb_strtolower(trim($this->customerSearch)) !== mb_strtolower(UiText::title(trim((string) $selectedName)))) {
            $this->customer = '';
            unset($this->jobs);
            $this->resetPage();
        }
    }

    public function selectCustomer(int $customerId): void
    {
        /** @var User $user */
        $user = Auth::user();
        $customer = Customer::query()->visibleTo($user)->active()->findOrFail($customerId);

        $this->customer = (string) $customer->getKey();
        $this->customerSearch = UiText::title((string) $customer->name);
        unset($this->customers, $this->jobs);
        $this->resetPage();
    }

    public function clearCustomer(): void
    {
        $this->customer = '';
        $this->customerSearch = '';
        unset($this->customers, $this->jobs);
        $this->resetPage();
    }

    public function clearOperationalFilters(): void
    {
        $this->timer = false;
        $this->month = '';
        $this->resetPage();
    }

    /** @return LengthAwarePaginator<int, JobSheet> */
    #[Computed]
    public function jobs(): LengthAwarePaginator
    {
        /** @var User $user */
        $user = Auth::user();

        return JobSheet::query()
            ->when($this->scope === 'archived' && $user->canManage(), fn (Builder $query) => $query->onlyTrashed())
            ->when($this->scope === 'archived' && ! $user->canManage(), fn (Builder $query) => $query->whereRaw('1 = 0'))
            ->visibleTo($user)
            ->with(['customer', 'engineer'])
            ->withExists(['runningTimeLogs as has_running_timer'])
            ->when($this->search !== '', function (Builder $query): void {
                $term = '%'.str_replace(['%', '_'], ['\\%', '\\_'], trim($this->search)).'%';
                $query->where(function (Builder $query) use ($term): void {
                    $query->where('job_number', 'like', $term)
                        ->orWhere('customer_name', 'like', $term)
                        ->orWhere('contact_name', 'like', $term);
                });
            })
            ->when($this->customer !== '', fn (Builder $query) => $query->where('customer_id', $this->customer))
            ->when($this->timer, fn (Builder $query) => $query->whereHas('runningTimeLogs'))
            ->when(preg_match('/^\d{4}-\d{2}$/', $this->month) === 1, function (Builder $query): void {
                [$year, $month] = array_map('intval', explode('-', $this->month));
                $query->whereYear('service_at', $year)->whereMonth('service_at', $month);
            })
            ->when($this->scope === 'open', fn (Builder $query) => $query->open())
            ->when($this->scope === 'mine', fn (Builder $query) => $query->open()->where('engineer_id', $user->getKey()))
            ->when($this->scope === 'pending', fn (Builder $query) => $query->where('status', JobStatus::PendingAcceptance->value))
            ->when($this->scope === 'accepted', fn (Builder $query) => $query->where('status', JobStatus::Accepted->value))
            ->when($this->scope === 'cancelled', fn (Builder $query) => $query->where('status', JobStatus::Cancelled->value))
            ->latest('service_at')
            ->latest('id')
            ->paginate(20);
    }

    public function restoreJob(string $publicId, RestoreJob $restore): void
    {
        $job = JobSheet::query()->onlyTrashed()->where('public_id', $publicId)->firstOrFail();
        $restore(Auth::user(), $job);
        unset($this->jobs);
        session()->flash('status', "{$job->job_number} restored.");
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
            'pending' => 'Pending Acceptance',
            'accepted' => 'Accepted',
            'cancelled' => 'Cancelled',
            'all' => 'All',
        ];

        if (Auth::user()->canManage()) {
            $options['archived'] = 'Archived';
        }

        return $options;
    }

    public function render(): View
    {
        Gate::authorize('viewAny', JobSheet::class);

        return view('livewire.job-sheets.job-index')
            ->layout('layouts.app', ['title' => 'Job sheets']);
    }
}
