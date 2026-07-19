<div class="ops-work-page" @if($activeTimer) wire:poll.60s @endif>
    <x-page-header title="My Work" description="The work that needs your next decision, in priority order.">
        <x-slot:actions>
            @if(Route::has('cases.index'))<x-button :href="route('cases.index')" variant="secondary" wire:navigate>View All Cases</x-button>@endif
        </x-slot:actions>
    </x-page-header>

    @if($activeTimer)
        @php($elapsed = (int) $activeTimer->started_at->diffInMinutes(now()))
        <section class="ops-running-strip mt-4" aria-label="Running timer">
            <div class="flex items-center gap-4">
                <span class="size-2.5 rounded-full bg-cobalt shadow-[0_0_0_4px_rgb(0_122_255/0.13)]" aria-hidden="true"></span>
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.12em] text-cobalt-dark">Timer Running</p>
                    <p class="mt-0.5 font-semibold text-ink">{{ \App\Support\UiText::recordNumber($activeTimer->jobSheet->job_number) }} · {{ $activeTimer->jobSheet->customer_name }}</p>
                </div>
            </div>
            <div class="mt-4 flex items-center justify-between gap-5 sm:mt-0 sm:justify-end">
                <div class="shrink-0 text-right">
                    <p class="ops-number text-2xl font-semibold tracking-[-0.03em] text-ink">{{ intdiv($elapsed, 60) }}h {{ $elapsed % 60 }}m</p>
                    <p class="ops-number mt-0.5 text-xs text-muted">Started {{ $activeTimer->started_at->timezone(config('app.display_timezone'))->format('d M, H:i') }}</p>
                </div>
                @if(Route::has('jobs.show'))<x-button :href="route('jobs.show', $activeTimer->jobSheet)" wire:navigate>Open Timer</x-button>@endif
            </div>
        </section>
    @endif

    <div class="ops-dashboard-surface ops-work-surface mt-5">
        <section class="ops-dashboard-section">
            <div class="flex items-baseline justify-between gap-4">
                <div>
                    <h2 class="text-xl font-semibold tracking-[-0.02em] text-ink">Needs Attention</h2>
                    <p class="mt-1 text-sm text-muted">Open work assigned to you.</p>
                </div>
                <span class="ops-tab-count ops-number">{{ $needsAttentionTotal }}</span>
            </div>

            @if($needsAttention->isEmpty())
                <x-empty-state compact class="ops-work-empty mt-4" title="You’re clear for now" description="Newly assigned or active cases will appear here." />
            @else
                <div class="mt-4 border-t border-line">
                    @foreach($needsAttention as $case)
                        <a href="{{ Route::has('cases.show') ? route('cases.show', $case) : '#' }}" class="ops-queue-row group -mx-2 grid min-h-[5.75rem] grid-cols-[minmax(0,1fr)_auto] gap-2 rounded-lg border-b border-line px-2 py-4 sm:grid-cols-[7.5rem_minmax(0,1fr)_8rem] sm:items-center" wire:navigate>
                            <div>
                                <p class="ops-number text-xs font-semibold text-cobalt">{{ \App\Support\UiText::recordNumber($case->case_number) }}</p>
                                <p class="mt-1 text-xs text-muted">{{ $case->reported_at->diffForHumans(short: true) }}</p>
                            </div>
                            <div class="col-span-2 min-w-0 sm:col-span-1">
                                <p class="truncate font-semibold text-ink group-hover:text-cobalt-dark">{{ \App\Support\UiText::title((string) $case->title) }}</p>
                                <p class="mt-1 truncate text-sm text-muted">{{ $case->customer_name }}@if($case->activities->first()) · {{ str($case->activities->first()->body)->limit(70) }}@endif</p>
                            </div>
                            <div class="col-start-2 row-start-1 text-right sm:col-start-auto sm:row-start-auto"><x-status :value="$case->status" :label="$case->status->label()" /></div>
                        </a>
                    @endforeach
                </div>
                @if($needsAttentionTotal > $needsAttention->count())
                    <div class="mt-4 flex justify-end">
                        <x-button :href="route('cases.index', ['scope' => 'mine'])" wire:navigate variant="secondary">View All {{ $needsAttentionTotal }} Cases</x-button>
                    </div>
                @endif
            @endif
        </section>

        <section class="ops-dashboard-section">
            <div class="flex items-baseline justify-between gap-4">
                <div>
                    <h2 class="text-xl font-semibold tracking-[-0.02em] text-ink">Pending Acceptance</h2>
                    <p class="mt-1 text-sm text-muted">Ready for an internal review.</p>
                </div>
                <span class="ops-tab-count ops-number">{{ $pendingAcceptanceTotal }}</span>
            </div>

            @if($pendingAcceptance->isEmpty())
                <x-empty-state compact class="ops-work-empty mt-4" title="No jobs awaiting acceptance" description="Jobs appear here after all readiness checks pass." />
            @else
                <div class="mt-4 border-t border-line">
                    @foreach($pendingAcceptance as $job)
                        <a href="{{ Route::has('jobs.show') ? route('jobs.show', $job) : '#' }}" class="ops-queue-row group -mx-2 flex min-h-[5.5rem] items-center justify-between gap-4 rounded-lg border-b border-line px-2 py-4" wire:navigate>
                            <div class="min-w-0">
                                <p class="ops-number text-xs font-semibold text-cobalt">{{ \App\Support\UiText::recordNumber($job->job_number) }}</p>
                                <p class="mt-1 truncate font-semibold text-ink group-hover:text-cobalt-dark">{{ \App\Support\UiText::title((string) $job->customer_name) }}</p>
                                <p class="mt-0.5 text-xs text-muted">{{ $job->engineer?->name }} · {{ $job->acceptance_requested_at?->diffForHumans() }}</p>
                            </div>
                            <x-status :value="$job->status" :label="$job->status->label()" />
                        </a>
                    @endforeach
                </div>
                @if($pendingAcceptanceTotal > $pendingAcceptance->count())
                    <div class="mt-4 flex justify-end">
                        <x-button :href="route('jobs.index', ['scope' => 'pending'])" wire:navigate variant="secondary">View All {{ $pendingAcceptanceTotal }} Jobs</x-button>
                    </div>
                @endif
            @endif
        </section>

        <section class="ops-dashboard-section">
            <div class="flex items-baseline justify-between gap-4">
                <div>
                    <h2 class="text-xl font-semibold tracking-[-0.02em] text-ink">Followed Cases</h2>
                    <p class="mt-1 text-sm text-muted">Recent movement outside your assignment queue.</p>
                </div>
                <span class="ops-tab-count ops-number">{{ $followedCasesTotal }}</span>
            </div>

            @if($followedCases->isEmpty())
                <x-empty-state compact class="ops-work-empty mt-4" title="No followed cases have new activity" description="Viewed updates disappear from this queue until someone adds new activity." />
            @else
                <div class="mt-4 grid border-t border-line md:grid-cols-2 md:gap-x-10">
                    @foreach($followedCases as $case)
                        <a href="{{ Route::has('cases.show') ? route('cases.show', $case) : '#' }}" class="ops-queue-row group -mx-2 grid min-h-[5.5rem] min-w-0 grid-cols-[minmax(0,1fr)_auto] items-center gap-3 rounded-lg border-b border-line px-2 py-4" wire:navigate>
                            <div class="min-w-0">
                                <p class="truncate font-semibold text-ink group-hover:text-cobalt-dark">{{ \App\Support\UiText::title((string) $case->title) }}</p>
                                <p class="mt-1 truncate text-sm text-muted"><span class="ops-number text-cobalt">{{ \App\Support\UiText::recordNumber($case->case_number) }}</span> · {{ $case->customer_name }}</p>
                                @if($case->activities->first())
                                    <p class="mt-1 truncate text-xs text-muted">{{ str($case->activities->first()->body)->limit(80) }} · {{ $case->activities->first()->created_at->diffForHumans() }}</p>
                                @endif
                            </div>
                            <x-status :value="$case->status" :label="$case->status->label()" />
                        </a>
                    @endforeach
                </div>
                @if($followedCasesTotal > $followedCases->count())
                    <div class="mt-4 flex justify-end">
                        <x-button :href="route('cases.index', ['scope' => 'all', 'following' => true])" wire:navigate variant="secondary">View All {{ $followedCasesTotal }} Followed Cases</x-button>
                    </div>
                @endif
            @endif
        </section>
    </div>
</div>
