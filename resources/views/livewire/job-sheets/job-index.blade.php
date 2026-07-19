<div>
    <x-page-header title="Job sheets" description="Track live work, linked cases, acceptance readiness and the final billable duration.">
        <x-slot:actions>
            @can('create', \App\Models\JobSheet::class)
                <x-button href="{{ route('jobs.create') }}" wire:navigate>New Job Sheet</x-button>
            @endcan
        </x-slot:actions>
    </x-page-header>

    <section class="ops-filter-surface mt-4" aria-label="Job sheet filters">
        <div class="ops-segmented max-w-full overflow-x-auto" role="group" aria-label="Job sheet scope">
            @foreach ($this->scopeOptions() as $value => $label)
                <button type="button" wire:click="$set('scope', '{{ $value }}')" class="ops-segment shrink-0" aria-pressed="{{ $scope === $value ? 'true' : 'false' }}">
                    {{ \App\Support\UiText::title((string) $label) }}
                </button>
            @endforeach
        </div>

        <div class="mt-4 grid items-start gap-3 md:grid-cols-[minmax(240px,1fr)_minmax(220px,280px)]">
            <div>
                <label for="job-search" class="sr-only">Search job sheets</label>
                <x-input id="job-search" type="search" wire:model.live.debounce.300ms="search" placeholder="Search job number, customer or contact" />
            </div>
            <x-combobox id="job-customer-filter" label="Customer" model="customerSearch" placeholder="All customers" :label-hidden="true">
                <x-slot:options>
                    <button type="button" class="ops-combobox-option" role="option" aria-selected="{{ $customer === '' ? 'true' : 'false' }}" wire:click="clearCustomer" @click="open = false" @keydown.arrow-down.prevent="$el.nextElementSibling?.focus()">
                        <span>All Customers</span>
                        @if($customer === '')<svg class="ops-combobox-option-check" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m4 10 4 4 8-9"/></svg>@endif
                    </button>
                    @forelse ($this->customers as $customerOption)
                        <button type="button" class="ops-combobox-option" role="option" aria-selected="{{ $customer === (string) $customerOption->id ? 'true' : 'false' }}" wire:key="job-filter-customer-{{ $customerOption->id }}" wire:click="selectCustomer({{ $customerOption->id }})" @click="open = false" @keydown.arrow-down.prevent="$el.nextElementSibling?.focus()" @keydown.arrow-up.prevent="$el.previousElementSibling?.focus()">
                            <span class="truncate">{{ \App\Support\UiText::title((string) $customerOption->name) }}</span>
                            @if($customer === (string) $customerOption->id)<svg class="ops-combobox-option-check" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m4 10 4 4 8-9"/></svg>@endif
                        </button>
                    @empty
                        <p class="ops-combobox-empty">No matching customers.</p>
                    @endforelse
                </x-slot:options>
            </x-combobox>
        </div>
        @if($timer || $month !== '')
            <div class="mt-3 flex flex-wrap items-center gap-2 text-sm text-muted">
                @if($timer)<span>Running timers only.</span>@endif
                @if($month !== '')<span>Service month: {{ $month }}.</span>@endif
                <button type="button" wire:click="clearOperationalFilters" class="min-h-11 rounded-lg px-2 font-semibold text-cobalt hover:bg-cobalt/5">Clear</button>
            </div>
        @endif
    </section>

    <div wire:loading.delay class="ops-loading-inline hidden min-h-11 items-center py-3 text-sm text-muted" role="status" aria-live="polite">Updating job sheets…</div>

    @if ($this->jobs->isEmpty())
        <x-empty-state title="No job sheets match this view" description="Adjust the filters, or create a job sheet when support work is ready to be timed.">
            @can('create', \App\Models\JobSheet::class)
                <x-slot:actions><x-button href="{{ route('jobs.create') }}" wire:navigate variant="secondary">Create The First Job Sheet</x-button></x-slot:actions>
            @endcan
        </x-empty-state>
    @else
        <section class="ops-list-surface mt-4 hidden overflow-hidden px-3 pb-1 md:block" aria-label="Job sheet results">
            <table class="w-full table-fixed text-left">
                <thead class="ops-table-head">
                    <tr>
                        <th class="w-[5%] px-2 py-3">No.</th>
                        <th class="w-[16%] px-2 py-3">Job</th>
                        <th class="w-[20%] px-2 py-3">Customer</th>
                        <th class="w-[14%] px-2 py-3">Owner</th>
                        <th class="w-[17%] px-2 py-3">Service</th>
                        <th class="w-[10%] px-2 py-3 text-right">Billable</th>
                        <th class="w-[18%] px-2 py-3">State</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($this->jobs as $job)
                        <tr
                            wire:key="job-{{ $job->public_id }}"
                            @class(['ops-table-row ops-row group align-top', 'is-clickable' => ! $job->trashed()])
                            @unless($job->trashed())
                                tabindex="0"
                                aria-label="Open {{ $job->job_number }}"
                                x-on:click="window.opsNavigateRow($event, @js(route('jobs.show', $job)))"
                                x-on:keydown.enter.self="window.opsNavigateRow($event, @js(route('jobs.show', $job)))"
                            @endunless
                        >
                            <td class="ops-number px-2 py-4 text-sm font-semibold text-muted">{{ ($this->jobs->firstItem() ?? 1) + $loop->index }}</td>
                            <td class="px-2 py-4">
                                @if($job->trashed())
                                    <span class="ops-number font-mono text-sm font-semibold text-muted">{{ \App\Support\UiText::recordNumber($job->job_number) }}</span>
                                @else
                                    <a href="{{ route('jobs.show', $job) }}" wire:navigate class="ops-number font-mono text-sm font-semibold text-cobalt">{{ \App\Support\UiText::recordNumber($job->job_number) }}</a>
                                @endif
                                @if ($job->has_running_timer)
                                    <p class="mt-1 text-xs font-semibold text-positive">Timer Running</p>
                                @endif
                            </td>
                            <td class="px-2 py-4">
                                <div class="text-sm font-medium text-ink">{{ \App\Support\UiText::title((string) $job->customer_name) }}</div>
                                <div class="mt-1 text-xs text-muted">{{ $job->contact_name ?: 'No contact selected' }}</div>
                            </td>
                            <td class="px-2 py-4 text-sm text-muted">{{ $job->engineer?->name ?? 'Unassigned' }}</td>
                            <td class="px-2 py-4 text-sm text-muted">
                                <div>{{ $job->service_type->label() }}</div>
                                <div class="mt-1 text-xs">{{ $job->service_at?->timezone(config('app.display_timezone', config('app.timezone')))->format('d M Y, H:i') ?? 'Not scheduled' }}</div>
                            </td>
                            <td class="ops-number px-2 py-4 text-right text-sm font-semibold text-ink">{{ intdiv($job->billable_minutes, 60) }}h {{ $job->billable_minutes % 60 }}m</td>
                            <td class="px-2 py-4">
                                <x-status :value="$job->status" :label="$job->status->label()" />
                                @if($job->trashed())
                                    <p class="mt-2 text-xs text-muted">Archived {{ $job->deleted_at->diffForHumans() }}</p>
                                    @can('restore', $job)<x-button class="mt-2" type="button" wire:click="restoreJob('{{ $job->public_id }}')" variant="secondary" size="compact">Restore</x-button>@endcan
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>

        <section class="ops-list-surface mt-4 divide-y divide-line px-4 md:hidden" aria-label="Job sheet results">
            @foreach ($this->jobs as $job)
                <article
                    wire:key="mobile-job-{{ $job->public_id }}"
                    @class(['ops-mobile-row ops-row -mx-2 block min-h-11 rounded-lg px-2 py-5', 'is-clickable' => ! $job->trashed()])
                    @unless($job->trashed())
                        tabindex="0"
                        aria-label="Open {{ $job->job_number }}"
                        x-on:click="window.opsNavigateRow($event, @js(route('jobs.show', $job)))"
                        x-on:keydown.enter.self="window.opsNavigateRow($event, @js(route('jobs.show', $job)))"
                    @endunless
                >
                    <div class="flex items-start justify-between gap-4">
                        <div class="flex min-w-0 items-center gap-3">
                            <span class="ops-number text-xs font-semibold text-muted">No. {{ ($this->jobs->firstItem() ?? 1) + $loop->index }}</span>
                            @if($job->trashed())
                                <span class="ops-number truncate font-mono text-sm font-semibold text-muted">{{ \App\Support\UiText::recordNumber($job->job_number) }}</span>
                            @else
                                <a href="{{ route('jobs.show', $job) }}" wire:navigate class="ops-number truncate font-mono text-sm font-semibold text-cobalt">{{ \App\Support\UiText::recordNumber($job->job_number) }}</a>
                            @endif
                        </div>
                        <x-status :value="$job->status" :label="$job->status->label()" />
                    </div>
                    <p class="mt-2 text-sm font-semibold text-ink">{{ \App\Support\UiText::title((string) $job->customer_name) }}</p>
                    <p class="mt-1 text-xs text-muted">{{ $job->service_type->label() }} · {{ $job->engineer?->name ?? 'Unassigned' }}</p>
                    <p class="mt-1 text-xs text-muted">{{ $job->service_at?->timezone(config('app.display_timezone', config('app.timezone')))->format('d M Y, H:i') ?? 'Not scheduled' }} · {{ intdiv($job->billable_minutes, 60) }}h {{ $job->billable_minutes % 60 }}m billable</p>
                    @if ($job->has_running_timer)<p class="mt-2 text-xs font-semibold text-positive">Timer Running</p>@endif
                    @if($job->trashed())
                        <p class="mt-2 text-xs text-muted">Archived {{ $job->deleted_at->diffForHumans() }}</p>
                        @can('restore', $job)<x-button class="mt-3" type="button" wire:click="restoreJob('{{ $job->public_id }}')" variant="secondary" size="compact">Restore Job</x-button>@endcan
                    @endif
                </article>
            @endforeach
        </section>

        @if($this->jobs->hasPages())
            <div class="pt-5">{{ $this->jobs->links('components.pagination') }}</div>
        @endif
    @endif
</div>
