<div wire:poll.60s class="ops-dashboard-page">
    <x-page-header title="Dashboard" description="Live workload, service risk and performance across your visible workspace.">
        <x-slot:actions>
            @if(Route::has('work.index'))<x-button :href="route('work.index')" variant="secondary" wire:navigate>Open My Work</x-button>@endif
        </x-slot:actions>
    </x-page-header>

    <div class="ops-dashboard-workspace mt-4">
    <section class="ops-dashboard-kpi-band" aria-label="Workspace summary">
        <a href="{{ Route::has('cases.index') ? route('cases.index', ['scope' => 'open']) : '#' }}" class="ops-dashboard-kpi group" wire:navigate>
            <span class="ops-dashboard-kpi-icon ops-dashboard-kpi-icon-blue"><x-nav-icon name="case" /></span>
            <span class="min-w-0">
                <span class="block text-[0.68rem] font-semibold text-muted">Open Cases</span>
                <span class="ops-number mt-1 block text-[1.75rem] font-semibold tracking-[-0.04em] text-ink">{{ $metrics['open_cases'] }}</span>
                <span class="mt-0.5 block text-[0.68rem] text-muted">Across Visible Customers</span>
            </span>
        </a>
        <a href="{{ Route::has('cases.index') ? route('cases.index', ['scope' => 'open', 'priority' => 'risk']) : '#' }}" class="ops-dashboard-kpi group" wire:navigate>
            <span class="ops-dashboard-kpi-icon ops-dashboard-kpi-icon-red">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 3.5 21 20H3L12 3.5Z"/><path d="M12 9v4.5M12 17h.01"/></svg>
            </span>
            <span class="min-w-0">
                <span class="block text-[0.68rem] font-semibold text-muted">High Priority</span>
                <span class="ops-number mt-1 block text-[1.75rem] font-semibold tracking-[-0.04em] text-ink">{{ $metrics['high_priority'] }}</span>
                <span class="mt-0.5 block text-[0.68rem] text-muted">High And Urgent Cases</span>
            </span>
        </a>
        <a href="{{ Route::has('jobs.index') ? route('jobs.index', ['scope' => 'all', 'timer' => true]) : '#' }}" class="ops-dashboard-kpi group" wire:navigate>
            <span class="ops-dashboard-kpi-icon ops-dashboard-kpi-icon-green"><x-nav-icon name="job" /></span>
            <span class="min-w-0">
                <span class="block text-[0.68rem] font-semibold text-muted">Active Timers</span>
                <span class="ops-number mt-1 block text-[1.75rem] font-semibold tracking-[-0.04em] text-ink">{{ $metrics['active_timers'] }}</span>
                <span class="mt-0.5 block text-[0.68rem] text-muted">{{ $metrics['pending_acceptance'] }} Awaiting Acceptance</span>
            </span>
        </a>
        <a href="{{ Route::has('jobs.index') ? route('jobs.index', ['scope' => 'accepted', 'month' => now(config('app.display_timezone'))->format('Y-m')]) : '#' }}" class="ops-dashboard-kpi group" wire:navigate>
            <span class="ops-dashboard-kpi-icon ops-dashboard-kpi-icon-violet">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M5 19V9M10 19V5M15 19v-7M20 19V3"/></svg>
            </span>
            <span class="min-w-0">
                <span class="block text-[0.68rem] font-semibold text-muted">Billable This Month</span>
                <span class="ops-number mt-1 block text-[1.75rem] font-semibold tracking-[-0.04em] text-ink">{{ intdiv($metrics['billable_minutes'], 60) }}h {{ $metrics['billable_minutes'] % 60 }}m</span>
                <span class="mt-0.5 block text-[0.68rem] text-muted">Accepted Job Sheets</span>
            </span>
        </a>
    </section>

    <div class="ops-dashboard-analysis-grid">
        <section class="ops-dashboard-panel ops-dashboard-trend-panel" aria-labelledby="case-trend-title">
            <div class="ops-dashboard-panel-header">
                <div>
                    <p class="text-[0.67rem] font-semibold text-cobalt">Last 7 Days</p>
                    <h2 id="case-trend-title" class="mt-0.5 text-lg font-semibold tracking-[-0.025em] text-ink">Case Flow</h2>
                </div>
                <div class="flex items-center gap-4 text-[0.68rem] font-medium text-muted">
                    <span class="flex items-center gap-1.5"><span class="size-2 rounded-full bg-cobalt"></span>Opened</span>
                    <span class="flex items-center gap-1.5"><span class="size-2 rounded-full bg-positive"></span>Closed</span>
                </div>
            </div>
            <div class="ops-dashboard-chart-wrap">
                <svg class="ops-dashboard-chart" viewBox="0 0 684 176" role="img" aria-label="Opened and closed case trend">
                    <defs>
                        <linearGradient id="openedArea" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#007aff" stop-opacity=".22"/><stop offset="1" stop-color="#007aff" stop-opacity="0"/></linearGradient>
                    </defs>
                    <g class="ops-dashboard-chart-grid"><line x1="24" y1="38" x2="660" y2="38"/><line x1="24" y1="90" x2="660" y2="90"/><line x1="24" y1="142" x2="660" y2="142"/></g>
                    <polygon points="{{ $openedArea }}" fill="url(#openedArea)"/>
                    <polyline points="{{ $openedPoints }}" class="ops-dashboard-chart-line ops-dashboard-chart-line-opened"/>
                    <polyline points="{{ $closedPoints }}" class="ops-dashboard-chart-line ops-dashboard-chart-line-closed"/>
                    @foreach($trend as $index => $day)
                        @php($x = 24 + ($index * 106))
                        @php($openedY = 142 - (($day['opened'] / $trendMax) * 104))
                        @php($closedY = 142 - (($day['closed'] / $trendMax) * 104))
                        <circle cx="{{ $x }}" cy="{{ $openedY }}" r="3.5" class="ops-dashboard-chart-point ops-dashboard-chart-point-opened"><title>{{ $day['date'] }}: {{ $day['opened'] }} opened</title></circle>
                        <circle cx="{{ $x }}" cy="{{ $closedY }}" r="3.5" class="ops-dashboard-chart-point ops-dashboard-chart-point-closed"><title>{{ $day['date'] }}: {{ $day['closed'] }} closed</title></circle>
                    @endforeach
                </svg>
                <div class="ops-dashboard-chart-labels">
                    @foreach($trend as $day)<span><strong>{{ $day['label'] }}</strong><small>{{ $day['date'] }}</small></span>@endforeach
                </div>
            </div>
        </section>

        <section class="ops-dashboard-panel ops-dashboard-status-panel" aria-labelledby="status-title">
            <div class="ops-dashboard-panel-header">
                <div>
                    <p class="text-[0.67rem] font-semibold text-cobalt">All Visible Cases</p>
                    <h2 id="status-title" class="mt-0.5 text-lg font-semibold tracking-[-0.025em] text-ink">Status Distribution</h2>
                </div>
                <span class="ops-tab-count ops-number">{{ $caseStatuses->sum('count') }}</span>
            </div>
            <div class="ops-dashboard-status-list">
                @forelse($caseStatuses as $status)
                    <div class="ops-dashboard-status-row">
                        <div class="flex items-center justify-between gap-3 text-[0.72rem]"><span class="font-medium text-ink">{{ $status['label'] }}</span><span class="ops-number text-muted">{{ $status['count'] }}</span></div>
                        <div class="ops-dashboard-meter"><span class="ops-dashboard-meter-fill ops-dashboard-meter-{{ $status['tone'] }}" style="width: {{ $status['percentage'] }}%"></span></div>
                    </div>
                @empty
                    <x-empty-state title="No case data yet" description="Case status will appear after the first case is created." />
                @endforelse
            </div>
        </section>
    </div>

    <section class="ops-dashboard-operations" aria-label="Operational overview">
        <div class="ops-dashboard-operation-section">
            <div class="ops-dashboard-panel-header">
                <div><p class="text-[0.67rem] font-semibold text-danger">Priority Watch</p><h2 class="mt-0.5 text-lg font-semibold tracking-[-0.025em] text-ink">At-Risk Cases</h2></div>
                <span class="ops-tab-count ops-number">{{ $atRiskCases->count() }}</span>
            </div>
            <div class="mt-3">
                @forelse($atRiskCases as $case)
                    <a href="{{ Route::has('cases.show') ? route('cases.show', $case) : '#' }}" class="ops-dashboard-risk-row group" wire:navigate>
                        <span class="ops-dashboard-priority-dot {{ $case->priority === \App\Domain\Cases\Enums\Priority::Urgent ? 'is-urgent' : '' }}"></span>
                        <span class="min-w-0 flex-1"><span class="block truncate text-[0.76rem] font-semibold text-ink group-hover:text-cobalt-dark">{{ \App\Support\UiText::title((string) $case->title) }}</span><span class="mt-0.5 block truncate text-[0.67rem] text-muted">{{ \App\Support\UiText::recordNumber($case->case_number) }} · {{ $case->handler?->name ?? 'Unassigned' }}</span></span>
                        <span class="text-[0.65rem] text-muted">{{ $case->reported_at->diffForHumans(short: true) }}</span>
                    </a>
                @empty
                    <x-empty-state title="No high-risk cases" description="High and urgent open cases will be surfaced here." />
                @endforelse
            </div>
        </div>

        <div class="ops-dashboard-operation-section">
            <div class="ops-dashboard-panel-header"><div><p class="text-[0.67rem] font-semibold text-cobalt">Live Capacity</p><h2 class="mt-0.5 text-lg font-semibold tracking-[-0.025em] text-ink">Team Workload</h2></div></div>
            <div class="mt-3 space-y-1">
                @foreach($teamLoad as $member)
                    <div class="ops-dashboard-team-row">
                        <span class="ops-dashboard-team-avatar">
                            @if($member['avatar_url'])<img src="{{ $member['avatar_url'] }}" alt="">@else{{ str($member['initials'])->upper() }}@endif
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="flex items-center justify-between gap-3"><span class="truncate text-[0.74rem] font-semibold text-ink">{{ $member['name'] }}</span><span class="ops-number text-[0.65rem] text-muted">{{ $member['open_cases'] }} cases · {{ $member['open_jobs'] }} jobs</span></span>
                            <span class="ops-dashboard-meter mt-1.5"><span class="ops-dashboard-meter-fill ops-dashboard-meter-blue" style="width: {{ $member['percentage'] }}%"></span></span>
                        </span>
                        @if($member['running'])<span class="size-2 rounded-full bg-positive shadow-[0_0_0_3px_rgb(36_138_61/0.12)]" title="Timer running"></span>@endif
                    </div>
                @endforeach
            </div>
        </div>

        <div class="ops-dashboard-operation-section">
            <div class="ops-dashboard-panel-header"><div><p class="text-[0.67rem] font-semibold text-cobalt">Just Now</p><h2 class="mt-0.5 text-lg font-semibold tracking-[-0.025em] text-ink">Latest Activity</h2></div></div>
            <div class="mt-3">
                @forelse($recentActivity as $activity)
                    <a href="{{ Route::has('cases.show') ? route('cases.show', $activity->supportCase) : '#' }}" class="ops-dashboard-activity-row group" wire:navigate>
                        <span class="ops-dashboard-activity-dot"></span>
                        <span class="min-w-0 flex-1"><span class="block truncate text-[0.74rem] font-semibold text-ink group-hover:text-cobalt-dark">{{ str($activity->body)->ucfirst()->limit(60) }}</span><span class="mt-0.5 block truncate text-[0.65rem] text-muted">{{ \App\Support\UiText::recordNumber($activity->supportCase->case_number) }} · {{ $activity->author?->name ?? $activity->type->label() }}</span></span>
                        <span class="text-[0.63rem] text-muted">{{ $activity->created_at->diffForHumans(short: true) }}</span>
                    </a>
                @empty
                    <x-empty-state title="No recent activity" description="Case replies and workflow activity will appear here." />
                @endforelse
            </div>
        </div>
    </section>
    </div>
</div>
