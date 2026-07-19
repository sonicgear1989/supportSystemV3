<?php

namespace App\Livewire\Work;

use App\Domain\Cases\Enums\CaseStatus;
use App\Domain\JobSheets\Enums\JobStatus;
use App\Models\CaseRecord;
use App\Models\JobSheet;
use App\Models\TimeLog;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class Index extends Component
{
    public function render(): View
    {
        $user = Auth::user();
        $activeTimer = TimeLog::query()
            ->with('jobSheet:id,public_id,job_number,customer_name,status')
            ->where('user_id', $user->getKey())
            ->whereNull('ended_at')
            ->first();

        $needsAttentionQuery = CaseRecord::query()
            ->with(['handler:id,name', 'activities' => fn ($query) => $query->latest()->limit(1)])
            ->where('handler_id', $user->getKey())
            ->whereIn('status', [CaseStatus::Open->value, CaseStatus::Acknowledged->value, CaseStatus::InProgress->value])
            ->orderByRaw("case priority when 'U' then 1 when 'H' then 2 when 'N' then 3 else 4 end")
            ->oldest('reported_at');
        $needsAttentionTotal = (clone $needsAttentionQuery)->count();
        $needsAttention = $needsAttentionQuery
            ->limit(7)
            ->get();

        $pendingAcceptanceQuery = JobSheet::query()
            ->with('engineer:id,name')
            ->where('status', JobStatus::PendingAcceptance->value)
            ->when(! $user->canManage(), fn ($query) => $query->where('engineer_id', $user->getKey()))
            ->oldest('acceptance_requested_at');
        $pendingAcceptanceTotal = (clone $pendingAcceptanceQuery)->count();
        $pendingAcceptance = $pendingAcceptanceQuery
            ->limit(6)
            ->get();

        $followedCasesQuery = CaseRecord::query()
            ->with(['handler:id,name', 'activities' => fn ($query) => $query->latest()->limit(1)])
            ->withMax('activities', 'created_at')
            ->followedWithChangesFor($user)
            ->where('status', '!=', CaseStatus::Closed->value)
            ->orderByDesc('activities_max_created_at');
        $followedCasesTotal = (clone $followedCasesQuery)->count();
        $followedCases = $followedCasesQuery
            ->limit(6)
            ->get();

        return view('livewire.work.index', compact(
            'activeTimer',
            'followedCases',
            'followedCasesTotal',
            'needsAttention',
            'needsAttentionTotal',
            'pendingAcceptance',
            'pendingAcceptanceTotal',
        ))
            ->layout('layouts.app', ['title' => 'My Work']);
    }
}
