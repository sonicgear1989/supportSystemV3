<div>
    <x-settings-page-header title="Audit Log" description="Review the append-only history of important workspace actions." />

    <section class="ops-settings-audit mt-7 max-w-5xl" aria-labelledby="audit-activity-title">
        <header class="ops-settings-audit-head">
            <div>
                <p class="ops-settings-section-kicker">Accountability</p>
                <h2 id="audit-activity-title">Workspace activity</h2>
                <p>Entries cannot be edited or removed.</p>
            </div>
            <span class="ops-settings-count">{{ $logs->total() }}</span>
        </header>

        <div class="ops-settings-audit-toolbar">
            <label class="ops-settings-audit-filter ops-settings-audit-filter-search">
                <span class="ops-settings-filter-label">Search</span>
                <x-input type="search" wire:model.live.debounce.300ms="search" placeholder="Action, subject or person…" />
            </label>
            <label class="ops-settings-audit-filter ops-settings-audit-filter-action">
                <span class="ops-settings-filter-label">Action</span>
                <x-select wire:model.live="action"><option value="">All Actions</option>@foreach($actions as $actionName)<option value="{{ $actionName }}">{{ str($actionName)->replace(['.', '-', '_'], ' ')->title() }}</option>@endforeach</x-select>
            </label>
            <label class="ops-settings-audit-filter ops-settings-audit-filter-from">
                <span class="ops-settings-filter-label">From</span>
                <x-input id="audit-from" type="datetime-local" wire:model.live="from" :invalid="$errors->has('from')" aria-describedby="audit-from-error" />
                @error('from')<span id="audit-from-error" class="ops-form-error">{{ $message }}</span>@enderror
            </label>
            <label class="ops-settings-audit-filter ops-settings-audit-filter-to">
                <span class="ops-settings-filter-label">To</span>
                <x-input id="audit-to" type="datetime-local" wire:model.live="to" :invalid="$errors->has('to')" aria-describedby="audit-to-error" />
                @error('to')<span id="audit-to-error" class="ops-form-error">{{ $message }}</span>@enderror
            </label>
            <div class="ops-settings-audit-filter-clear">
                <x-button type="button" variant="quiet" size="compact" wire:click="clearDateRange" :disabled="$from === '' && $to === ''">Clear dates</x-button>
            </div>
        </div>
        <p wire:loading.delay wire:target="search,action,from,to,clearDateRange" class="px-4 py-3 text-sm text-muted" role="status">Updating audit entries…</p>

        <div class="ops-settings-audit-list">
            @forelse($logs as $log)
                <details class="ops-settings-audit-entry group">
                    <summary>
                        <span class="ops-settings-audit-mark" aria-hidden="true"></span>
                        <span class="min-w-0">
                            <span class="block text-[0.84rem] font-semibold text-ink">{{ str($log->action)->replace(['.', '-', '_'], ' ')->title() }}</span>
                            <span class="mt-0.5 block truncate text-[0.7rem] text-muted">{{ class_basename($log->auditable_type ?? 'System') }} @if($log->auditable_id)#{{ $log->auditable_id }}@endif</span>
                        </span>
                        <span class="truncate text-[0.76rem] text-muted">{{ $log->actor?->name ?? 'System' }}</span>
                        <time class="text-[0.7rem] text-muted" datetime="{{ $log->created_at->toIso8601String() }}">{{ $log->created_at->diffForHumans() }}</time>
                        <span class="ops-settings-audit-chevron" aria-hidden="true"><svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="m4 6 4 4 4-4"/></svg></span>
                    </summary>
                    <div class="ops-settings-audit-diff">
                        <div><p>Before</p><pre>{{ json_encode($log->old_values, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: '—' }}</pre></div>
                        <div><p>After</p><pre>{{ json_encode($log->new_values, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: '—' }}</pre></div>
                    </div>
                </details>
            @empty
                <x-empty-state title="No audit entries found" description="Try a different search, action or date range." />
            @endforelse
        </div>

        @if($logs->hasPages())<div class="ops-settings-pagination">{{ $logs->links('components.pagination') }}</div>@endif
    </section>
</div>
