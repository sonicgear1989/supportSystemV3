<?php

namespace App\Livewire\Reports;

use App\Domain\Cases\Enums\CaseStatus;
use App\Domain\Cases\Enums\Priority;
use App\Domain\JobSheets\Enums\JobStatus;
use App\Domain\Platform\Audit\RecordAudit;
use App\Domain\Reporting\Enums\ReportType;
use App\Jobs\GenerateReportExport;
use App\Models\Customer;
use App\Models\ReportExport;
use App\Models\User;
use App\Support\UiText;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use AuthorizesRequests;
    use WithPagination;

    #[Url]
    public string $selectedType = 'case-summary';

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    #[Url]
    public string $customer = '';

    #[Url]
    public string $customerSearch = '';

    #[Url]
    public string $status = '';

    #[Url]
    public string $assignee = '';

    #[Url]
    public string $priority = '';

    #[Url]
    public string $search = '';

    public function mount(): void
    {
        $this->authorize('viewAny', ReportExport::class);
        if ($this->from === '') {
            $this->from = now(config('app.display_timezone'))->startOfMonth()->toDateString();
        }
        if ($this->to === '') {
            $this->to = now(config('app.display_timezone'))->endOfMonth()->toDateString();
        }

        if ($this->customer !== '') {
            /** @var User $actor */
            $actor = Auth::user();
            $selected = Customer::query()->visibleTo($actor)->active()->where('public_id', $this->customer)->first();

            if ($selected === null) {
                $this->customer = '';
            } else {
                $this->customerSearch = UiText::title((string) $selected->name);
            }
        }
    }

    public function selectType(string $type): void
    {
        $reportType = ReportType::tryFrom($type);
        abort_unless($reportType !== null, 404);
        $this->authorize('createType', [ReportExport::class, $reportType]);
        $this->selectedType = $type;
        $this->reset(['customer', 'customerSearch', 'status', 'assignee', 'priority', 'search']);
        $this->resetValidation();
    }

    public function updatedCustomerSearch(): void
    {
        if ($this->customer === '') {
            return;
        }

        /** @var User $actor */
        $actor = Auth::user();
        $selectedName = Customer::query()
            ->visibleTo($actor)
            ->active()
            ->where('public_id', $this->customer)
            ->value('name');

        if ($selectedName === null || mb_strtolower(trim($this->customerSearch)) !== mb_strtolower(UiText::title(trim((string) $selectedName)))) {
            $this->customer = '';
        }
    }

    public function selectCustomer(string $publicId): void
    {
        /** @var User $actor */
        $actor = Auth::user();
        $customer = Customer::query()->visibleTo($actor)->active()->where('public_id', $publicId)->firstOrFail();

        $this->customer = (string) $customer->public_id;
        $this->customerSearch = UiText::title((string) $customer->name);
    }

    public function clearCustomer(): void
    {
        $this->customer = '';
        $this->customerSearch = '';
    }

    public function generate(): void
    {
        $type = ReportType::tryFrom($this->selectedType);
        if ($type === null) {
            $this->addError('selectedType', 'Choose a valid report template.');

            return;
        }
        $this->authorize('createType', [ReportExport::class, $type]);
        $statuses = array_map(static fn ($status): string => $status->value, $type->isCaseReport()
            ? CaseStatus::cases()
            : JobStatus::cases());
        $priorities = array_map(static fn ($priority): string => $priority->value, Priority::cases());
        $validated = $this->validate([
            'selectedType' => ['required', Rule::enum(ReportType::class)],
            'from' => ['required', 'date'],
            'to' => ['required', 'date', 'after_or_equal:from'],
            'customer' => [$type->isMonthly() ? 'required' : 'nullable', 'ulid'],
            'customerSearch' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in($statuses)],
            'assignee' => ['nullable', 'ulid'],
            'priority' => ['nullable', Rule::in($priorities)],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        if (now()->parse($validated['from'])->diffInDays(now()->parse($validated['to'])) > 731) {
            $this->addError('to', 'Choose a date range of two years or less.');

            return;
        }

        if ($type->isMonthly()) {
            $from = now()->parse($validated['from']);
            $to = now()->parse($validated['to']);
            if (! $from->isSameMonth($to) || ! $from->isStartOfMonth() || ! $to->isEndOfMonth()) {
                $this->addError('to', 'Monthly reports must use the first through the last day of one calendar month.');

                return;
            }
        }

        $actor = Auth::user();
        abort_unless($actor !== null, 403);

        if ($validated['customer'] !== '' && ! Customer::query()->visibleTo($actor)->where('public_id', $validated['customer'])->exists()) {
            $this->addError('customer', 'Choose a customer you can access.');

            return;
        }

        if (ReportExport::query()->where('requested_by', $actor->getKey())->whereIn('status', ['queued', 'processing'])->count() >= 3) {
            $this->addError('selectedType', 'Wait for one of your active exports to finish before queueing another.');

            return;
        }

        if (! RateLimiter::attempt('report-export:'.$actor->getKey(), 6, static fn (): bool => true, 60)) {
            $this->addError('selectedType', 'Too many report requests. Try again in a minute.');

            return;
        }

        $filters = array_filter([
            'from' => $validated['from'],
            'to' => $validated['to'],
            'customer' => $validated['customer'],
            'status' => $validated['status'],
            'assignee' => $validated['assignee'],
            'priority' => $validated['priority'],
            'search' => $validated['search'],
        ], static fn (mixed $value): bool => $value !== '' && $value !== null);

        $export = ReportExport::query()->create([
            'type' => $validated['selectedType'],
            'filters' => $filters,
            'requested_by' => $actor->getKey(),
            'status' => 'queued',
        ]);

        app(RecordAudit::class)(
            $actor,
            'report.queued',
            $export,
            [],
            ['type' => $type->value, 'status' => 'queued'],
            ['filters' => $filters],
        );

        GenerateReportExport::dispatch($export->getKey());
        session()->flash('success', 'Report queued. This page will update when the file is ready.');
    }

    public function render(): View
    {
        $this->authorize('viewAny', ReportExport::class);
        $selected = ReportType::tryFrom($this->selectedType) ?? ReportType::CaseSummary;
        $this->selectedType = $selected->value;
        if ($selected->isInternal() && ! Auth::user()?->canManage()) {
            $selected = ReportType::JobSummary;
            $this->selectedType = $selected->value;
        }
        $exports = ReportExport::query()
            ->where('requested_by', Auth::id())
            ->latest()
            ->paginate(10);

        /** @var User $actor */
        $actor = Auth::user();

        return view('livewire.reports.index', [
            'catalog' => collect(ReportType::cases())
                ->reject(fn (ReportType $type) => $type->isInternal() && ! Auth::user()?->canManage())
                ->groupBy(fn (ReportType $type) => $type->group()),
            'selected' => $selected,
            'exports' => $exports,
            'customers' => Customer::query()
                ->visibleTo($actor)
                ->active()
                ->when($this->customerSearch !== '' || $this->customer !== '', function ($query): void {
                    $query->where(function ($matches): void {
                        if ($this->customerSearch !== '') {
                            $term = '%'.addcslashes(trim($this->customerSearch), '%_\\').'%';
                            $matches->where('name', 'like', $term);
                        }
                        if ($this->customer !== '') {
                            $matches->orWhere('public_id', $this->customer);
                        }
                    });
                })
                ->orderBy('name')
                ->limit(50)
                ->get(['public_id', 'name']),
            'assignees' => User::query()->active()->orderBy('name')->get(['public_id', 'name']),
        ])->layout('layouts.app', ['title' => 'Reports']);
    }
}
