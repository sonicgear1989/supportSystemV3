<?php

namespace App\Livewire\Settings;

use App\Models\AuditLog;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class AuditLogIndex extends Component
{
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $action = '';

    #[Url(except: '')]
    public string $from = '';

    #[Url(except: '')]
    public string $to = '';

    public function mount(): void
    {
        abort_unless(Auth::user()->canManage(), 403);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedAction(): void
    {
        $this->resetPage();
    }

    public function updatedFrom(): void
    {
        $this->resetPage();
        $this->validateDateRange();
    }

    public function updatedTo(): void
    {
        $this->resetPage();
        $this->validateDateRange();
    }

    public function clearDateRange(): void
    {
        $this->from = '';
        $this->to = '';
        $this->resetValidation(['from', 'to']);
        $this->resetPage();
    }

    public function render(): View
    {
        abort_unless(Auth::user()->canManage(), 403);

        $from = $this->parseLocalDateTime($this->from);
        $to = $this->parseLocalDateTime($this->to, endOfMinute: true);

        if ($from && $to && $from->greaterThan($to)) {
            $from = null;
            $to = null;
        }

        $logs = AuditLog::query()
            ->with('actor:id,name')
            ->when($this->action, fn (Builder $query) => $query->where('action', $this->action))
            ->when($from, fn (Builder $query, CarbonImmutable $date) => $query->where('created_at', '>=', $date))
            ->when($to, fn (Builder $query, CarbonImmutable $date) => $query->where('created_at', '<=', $date))
            ->when($this->search, function (Builder $query): void {
                $term = '%'.str_replace(['%', '_'], ['\\%', '\\_'], trim($this->search)).'%';
                $query->where(function (Builder $inner) use ($term): void {
                    $inner->where('action', 'like', $term)
                        ->orWhere('auditable_type', 'like', $term)
                        ->orWhereHas('actor', fn (Builder $actor) => $actor->where('name', 'like', $term));
                });
            })
            ->latest()
            ->paginate(30);

        return view('livewire.settings.audit-log-index', [
            'logs' => $logs,
            'actions' => AuditLog::query()->distinct()->orderBy('action')->pluck('action'),
        ])->layout('layouts.app', ['title' => 'Audit log']);
    }

    private function validateDateRange(): void
    {
        $this->validate([
            'from' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'to' => ['nullable', 'date_format:Y-m-d\TH:i', 'after_or_equal:from'],
        ], [
            'from.date_format' => 'Enter a valid start date and time.',
            'to.date_format' => 'Enter a valid end date and time.',
            'to.after_or_equal' => 'The end date and time must be after the start.',
        ]);
    }

    private function parseLocalDateTime(string $value, bool $endOfMinute = false): ?CarbonImmutable
    {
        if ($value === '') {
            return null;
        }

        try {
            $date = CarbonImmutable::createFromFormat(
                'Y-m-d\TH:i',
                $value,
                (string) config('app.display_timezone', 'Asia/Kuala_Lumpur'),
            );
        } catch (\Throwable) {
            return null;
        }

        if (! $date || $date->format('Y-m-d\TH:i') !== $value) {
            return null;
        }

        return ($endOfMinute ? $date->endOfMinute() : $date)->utc();
    }
}
