<?php

namespace App\Livewire\Settings;

use App\Models\AuditLog;
use App\Models\CustomerGroup;
use App\Models\LoginIpState;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class Index extends Component
{
    public function mount(): void
    {
        abort_unless(Auth::user()->canManage(), 403);
    }

    public function render(): View
    {
        abort_unless(Auth::user()->canManage(), 403);

        return view('livewire.settings.index', [
            'activeUsers' => User::query()->active()->count(),
            'activeGroups' => CustomerGroup::query()->active()->count(),
            'activeLoginBlocks' => LoginIpState::query()->whereNull('released_at')->where('blocked_until', '>', now())->count(),
            'lastAuditAt' => AuditLog::query()->latest()->value('created_at'),
        ])->layout('layouts.app', ['title' => 'Settings']);
    }
}
