<div>
    <x-page-header title="Cases" description="Scan ownership, waiting state, customer and latest activity.">
        <x-slot:actions>
            @can('create', \App\Models\CaseRecord::class)
                <x-button href="{{ route('cases.create') }}" wire:navigate>New Case</x-button>
            @endcan
        </x-slot:actions>
    </x-page-header>

    <section class="ops-filter-surface mt-4" aria-label="Case filters">
        <div class="ops-segmented max-w-full overflow-x-auto" role="group" aria-label="Case scope">
            @foreach ($this->scopeOptions() as $value => $label)
                <button type="button" wire:click="$set('scope', '{{ $value }}')" class="ops-segment shrink-0" aria-pressed="{{ $scope === $value ? 'true' : 'false' }}">
                    {{ \App\Support\UiText::title((string) $label) }}
                </button>
            @endforeach
        </div>

        <div class="mt-4 grid items-start gap-3 md:grid-cols-[minmax(220px,1fr)_minmax(220px,280px)_180px]">
            <div>
                <label for="case-search" class="sr-only">Search cases</label>
                <x-input id="case-search" type="search" wire:model.live.debounce.300ms="search" placeholder="Search number, title or customer" />
            </div>
            <x-combobox id="case-customer-filter" label="Customer" model="customerSearch" placeholder="All customers" :label-hidden="true">
                <x-slot:options>
                    <button type="button" class="ops-combobox-option" role="option" aria-selected="{{ $customer === '' ? 'true' : 'false' }}" wire:click="clearCustomer" @click="open = false" @keydown.arrow-down.prevent="$el.nextElementSibling?.focus()">
                        <span>All Customers</span>
                        @if($customer === '')<svg class="ops-combobox-option-check" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m4 10 4 4 8-9"/></svg>@endif
                    </button>
                    @forelse ($this->customers as $customerOption)
                        <button type="button" class="ops-combobox-option" role="option" aria-selected="{{ $customer === (string) $customerOption->id ? 'true' : 'false' }}" wire:key="case-filter-customer-{{ $customerOption->id }}" wire:click="selectCustomer({{ $customerOption->id }})" @click="open = false" @keydown.arrow-down.prevent="$el.nextElementSibling?.focus()" @keydown.arrow-up.prevent="$el.previousElementSibling?.focus()">
                            <span class="truncate">{{ \App\Support\UiText::title((string) $customerOption->name) }}</span>
                            @if($customer === (string) $customerOption->id)<svg class="ops-combobox-option-check" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m4 10 4 4 8-9"/></svg>@endif
                        </button>
                    @empty
                        <p class="ops-combobox-empty">No matching customers.</p>
                    @endforelse
                </x-slot:options>
            </x-combobox>
            <div>
                <label for="case-priority" class="sr-only">Priority</label>
                <x-select id="case-priority" wire:model.live="priority">
                    <option value="">All Priorities</option>
                    <option value="risk">High &amp; Urgent</option>
                    @foreach (\App\Domain\Cases\Enums\Priority::cases() as $priorityOption)
                        <option value="{{ $priorityOption->value }}">{{ $priorityOption->label() }}</option>
                    @endforeach
                </x-select>
            </div>
        </div>
        @if($following)
            <div class="mt-3 flex items-center gap-2 text-sm text-muted">
                <span>Showing followed cases with new activity.</span>
                <button type="button" wire:click="$set('following', false)" class="min-h-11 rounded-lg px-2 font-semibold text-cobalt hover:bg-cobalt/5">Clear</button>
            </div>
        @endif
    </section>

    <div wire:loading.delay class="ops-loading-inline hidden min-h-11 items-center py-3 text-sm text-muted" role="status" aria-live="polite">Updating cases…</div>

    @if ($this->cases->isEmpty())
        <x-empty-state title="No cases match this view" description="Adjust the scope or filters. New support work will appear here as soon as it is recorded.">
            @can('create', \App\Models\CaseRecord::class)
                <x-slot:actions><x-button href="{{ route('cases.create') }}" wire:navigate variant="secondary">Create The First Case</x-button></x-slot:actions>
            @endcan
        </x-empty-state>
    @else
        <section class="ops-list-surface mt-4 hidden overflow-hidden px-3 pb-1 md:block" aria-label="Case results">
            <table class="w-full table-fixed text-left">
                <thead class="ops-table-head">
                    <tr>
                        <th class="w-[5%] px-2 py-3">No.</th>
                        <th class="w-[16%] px-2 py-3">Case</th>
                        <th class="w-[28%] px-2 py-3">Issue</th>
                        <th class="w-[18%] px-2 py-3">Customer</th>
                        <th class="w-[14%] px-2 py-3">Owner</th>
                        <th class="w-[19%] px-2 py-3">Activity</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($this->cases as $caseItem)
                        <tr
                            wire:key="case-{{ $caseItem->public_id }}"
                            @class(['ops-table-row ops-row group align-top', 'is-clickable' => ! $caseItem->trashed()])
                            @unless($caseItem->trashed())
                                tabindex="0"
                                aria-label="Open {{ $caseItem->case_number }}"
                                x-on:click="window.opsNavigateRow($event, @js(route('cases.show', $caseItem)))"
                                x-on:keydown.enter.self="window.opsNavigateRow($event, @js(route('cases.show', $caseItem)))"
                            @endunless
                        >
                            <td class="ops-number px-2 py-4 text-sm font-semibold text-muted">{{ ($this->cases->firstItem() ?? 1) + $loop->index }}</td>
                            <td class="px-2 py-4">
                                @if($caseItem->trashed())
                                    <span class="ops-number font-mono text-sm font-semibold text-muted">{{ \App\Support\UiText::recordNumber($caseItem->case_number) }}</span>
                                @else
                                    <a href="{{ route('cases.show', $caseItem) }}" wire:navigate class="ops-number font-mono text-sm font-semibold text-cobalt">{{ \App\Support\UiText::recordNumber($caseItem->case_number) }}</a>
                                @endif
                                <div class="mt-1 text-xs text-muted">{{ $caseItem->priority->label() }} priority</div>
                            </td>
                            <td class="px-2 py-4">
                                <div class="line-clamp-2 text-sm font-medium text-ink">{{ \App\Support\UiText::title((string) $caseItem->title) }}</div>
                                <div class="mt-2"><x-status :value="$caseItem->status" :label="$caseItem->status->label()" /></div>
                            </td>
                            <td class="px-2 py-4 text-sm text-muted">{{ $caseItem->customer_name }}</td>
                            <td class="px-2 py-4 text-sm text-muted">{{ $caseItem->handler?->name ?? 'Unassigned' }}</td>
                            <td class="px-2 py-4 text-sm text-muted">
                                @if($caseItem->trashed())
                                    <div>Archived {{ $caseItem->deleted_at->diffForHumans() }}</div>
                                    @can('restore', $caseItem)
                                        <x-button class="mt-2" type="button" wire:click="restoreCase('{{ $caseItem->public_id }}')" wire:loading.attr="disabled" wire:target="restoreCase('{{ $caseItem->public_id }}')" variant="secondary" size="compact">Restore</x-button>
                                    @endcan
                                @else
                                    <div>{{ $caseItem->activities_max_created_at ? \Illuminate\Support\Carbon::parse($caseItem->activities_max_created_at)->diffForHumans() : 'No update yet' }}</div>
                                    <div class="mt-1 text-xs">Opened {{ $caseItem->reported_at->diffForHumans() }}</div>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>

        <section class="ops-list-surface mt-4 divide-y divide-line px-4 md:hidden" aria-label="Case results">
            @foreach ($this->cases as $caseItem)
                <article
                    wire:key="mobile-case-{{ $caseItem->public_id }}"
                    @class(['ops-mobile-row ops-row -mx-2 block min-h-11 rounded-lg px-2 py-5', 'is-clickable' => ! $caseItem->trashed()])
                    @unless($caseItem->trashed())
                        tabindex="0"
                        aria-label="Open {{ $caseItem->case_number }}"
                        x-on:click="window.opsNavigateRow($event, @js(route('cases.show', $caseItem)))"
                        x-on:keydown.enter.self="window.opsNavigateRow($event, @js(route('cases.show', $caseItem)))"
                    @endunless
                >
                    <div class="flex items-start justify-between gap-4">
                        <div class="flex min-w-0 items-center gap-3">
                            <span class="ops-number text-xs font-semibold text-muted">No. {{ ($this->cases->firstItem() ?? 1) + $loop->index }}</span>
                            @if($caseItem->trashed())
                                <span class="ops-number truncate font-mono text-sm font-semibold text-muted">{{ \App\Support\UiText::recordNumber($caseItem->case_number) }}</span>
                            @else
                                <a href="{{ route('cases.show', $caseItem) }}" wire:navigate class="ops-number truncate font-mono text-sm font-semibold text-cobalt">{{ \App\Support\UiText::recordNumber($caseItem->case_number) }}</a>
                            @endif
                        </div>
                        <x-status :value="$caseItem->status" :label="$caseItem->status->label()" />
                    </div>
                    <p class="mt-2 line-clamp-2 text-sm font-semibold text-ink">{{ \App\Support\UiText::title((string) $caseItem->title) }}</p>
                    <p class="mt-1 text-xs text-muted">{{ $caseItem->customer_name }} · {{ $caseItem->handler?->name ?? 'Unassigned' }}</p>
                    <p class="mt-1 text-xs text-muted">{{ $caseItem->priority->label() }} priority · opened {{ $caseItem->reported_at->diffForHumans() }}</p>
                    @if($caseItem->trashed())
                        <p class="mt-2 text-xs text-muted">Archived {{ $caseItem->deleted_at->diffForHumans() }}</p>
                        @can('restore', $caseItem)<x-button class="mt-3" type="button" wire:click="restoreCase('{{ $caseItem->public_id }}')" variant="secondary" size="compact">Restore Case</x-button>@endcan
                    @endif
                </article>
            @endforeach
        </section>

        @if($this->cases->hasPages())
            <div class="pt-5">{{ $this->cases->links('components.pagination') }}</div>
        @endif
    @endif
</div>
