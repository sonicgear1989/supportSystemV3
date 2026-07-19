<?php

namespace App\Livewire\Settings;

use App\Domain\Identity\LoginSecurity as LoginSecurityService;
use App\Models\LoginAttempt;
use App\Models\LoginIpState;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class LoginSecurity extends Component
{
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: 'all')]
    public string $status = 'all';

    public string $manualIp = '';

    public string $manualReason = '';

    #[Locked]
    public ?int $confirmingReleaseId = null;

    public string $releaseReason = '';

    public function mount(): void
    {
        Gate::authorize('viewAny', LoginIpState::class);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        if (! in_array($this->status, ['all', 'blocked', 'observing', 'released', 'expired'], true)) {
            $this->status = 'all';
        }
        $this->resetPage();
    }

    public function blockIp(LoginSecurityService $security): void
    {
        $validated = $this->validate([
            'manualIp' => ['required', 'ip'],
            'manualReason' => ['required', 'string', 'min:3', 'max:500'],
        ], [
            'manualIp.ip' => 'Enter a valid IPv4 or IPv6 address.',
        ]);

        $security->blockManually($this->actor(), $validated['manualIp'], $validated['manualReason']);
        $this->reset('manualIp', 'manualReason');
        $this->resetPage();
        $this->dispatch('ip-blocked');
    }

    public function reviewRelease(int $stateId): void
    {
        $state = LoginIpState::query()->findOrFail($stateId);
        Gate::authorize('update', $state);
        abort_unless($state->isBlocked(), 404);
        $this->confirmingReleaseId = $state->getKey();
        $this->releaseReason = '';
        $this->resetValidation('releaseReason');
    }

    public function cancelRelease(): void
    {
        $this->confirmingReleaseId = null;
        $this->releaseReason = '';
        $this->resetValidation('releaseReason');
    }

    public function releaseIp(LoginSecurityService $security): void
    {
        abort_unless($this->confirmingReleaseId !== null, 404);
        $validated = $this->validate([
            'releaseReason' => ['nullable', 'string', 'max:500'],
        ]);
        $state = LoginIpState::query()->findOrFail($this->confirmingReleaseId);
        $security->release($this->actor(), $state, $validated['releaseReason'] ?: null);
        $this->cancelRelease();
        $this->dispatch('ip-released');
    }

    public function render(): View
    {
        Gate::authorize('viewAny', LoginIpState::class);

        $now = now();
        $windowMinutes = max(1, (int) config('login-security.attempt_window_minutes', 15));
        $term = '%'.str_replace(['%', '_'], ['\\%', '\\_'], trim($this->search)).'%';

        $states = LoginIpState::query()
            ->with(['latestAttempt', 'blocker:id,name', 'releaser:id,name'])
            ->when($this->search !== '', fn (Builder $query) => $query->where(function (Builder $matches) use ($term): void {
                $matches->where('ip_address', 'like', $term)
                    ->orWhereHas('attempts', fn (Builder $attempts) => $attempts->where('attempted_username', 'like', $term));
            }))
            ->when($this->status === 'blocked', fn (Builder $query) => $query
                ->whereNull('released_at')
                ->where('blocked_until', '>', $now))
            ->when($this->status === 'observing', fn (Builder $query) => $query
                ->whereNull('released_at')
                ->where(fn (Builder $notBlocked) => $notBlocked
                    ->whereNull('blocked_until')
                    ->orWhere('blocked_until', '<=', $now))
                ->where('window_started_at', '>', $now->copy()->subMinutes($windowMinutes))
                ->where('failure_count', '>', 0))
            ->when($this->status === 'released', fn (Builder $query) => $query->whereNotNull('released_at'))
            ->when($this->status === 'expired', fn (Builder $query) => $query
                ->whereNull('released_at')
                ->whereNotNull('blocked_until')
                ->where('blocked_until', '<=', $now))
            ->orderByDesc('blocked_until')
            ->orderByDesc('updated_at')
            ->paginate(25);

        return view('livewire.settings.login-security', [
            'states' => $states,
            'activeBlocks' => LoginIpState::query()->whereNull('released_at')->where('blocked_until', '>', $now)->count(),
            'recentFailures' => LoginAttempt::query()->where('failure_reason', 'invalid_credentials')->where('created_at', '>=', $now->copy()->subDay())->count(),
            'attemptWindowMinutes' => $windowMinutes,
            'alertAfter' => (int) config('login-security.alert_after_failures', 3),
            'blockAfter' => (int) config('login-security.block_after_failures', 5),
            'blockHours' => (int) config('login-security.block_hours', 24),
        ])->layout('layouts.app', ['title' => 'Login security']);
    }

    private function actor(): User
    {
        /** @var User $user */
        $user = Auth::user();

        return $user;
    }
}
