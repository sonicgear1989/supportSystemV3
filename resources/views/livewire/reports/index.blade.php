<div @if($exports->contains(fn ($export) => in_array($export->status, ['queued', 'processing'], true))) wire:poll.4s @endif>
    <x-page-header title="Reports" description="Generate operational and billing records. Files remain available for 30 days." />

    <section class="ops-report-studio mt-5" aria-label="Report export workspace">
        <aside class="ops-report-catalogue">
            <div class="ops-report-catalogue-header">
                <span class="ops-report-library-mark" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.65"><path d="M5 4.5h14v15H5z"/><path d="M8 8h8M8 11.5h8M8 15h5"/></svg>
                </span>
                <div class="min-w-0">
                    <h2 class="font-semibold text-ink">Report Library</h2>
                    <p class="mt-0.5 text-xs text-muted">{{ collect($catalog)->flatten()->count() }} export templates</p>
                </div>
            </div>

            <div class="ops-report-catalogue-groups">
                @foreach($catalog as $group => $types)
                    <section class="ops-report-catalogue-group" aria-labelledby="report-group-{{ Str::slug($group) }}">
                        <p id="report-group-{{ Str::slug($group) }}" class="ops-report-group-label">{{ \App\Support\UiText::title((string) $group) }}</p>
                        <div class="ops-report-options">
                            @foreach($types as $type)
                                <button
                                    type="button"
                                    wire:key="report-type-{{ $type->value }}"
                                    wire:click="selectType('{{ $type->value }}')"
                                    class="ops-report-option"
                                    @if($selectedType === $type->value) aria-current="true" @endif
                                >
                                    <span class="ops-report-option-icon ops-report-option-icon-{{ $type->format() }}" aria-hidden="true">
                                        @if($type->format() === 'pdf')
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path d="M7 3.5h7l4 4v13H7z"/><path d="M14 3.5v4h4M9.5 15.5h5M9.5 12h5"/></svg>
                                        @else
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><rect x="4" y="4" width="16" height="16" rx="2"/><path d="M4 10h16M10 4v16M15 10v10"/></svg>
                                        @endif
                                    </span>
                                    <span class="min-w-0">
                                        <span class="block text-sm font-medium leading-tight">{{ \App\Support\UiText::title($type->label()) }}</span>
                                        <span class="mt-0.5 block text-[0.65rem] text-muted">{{ str($type->description())->limit(42) }}</span>
                                    </span>
                                    <span class="ops-report-option-format">{{ strtoupper($type->format()) }}</span>
                                    <svg class="ops-report-option-chevron" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="m6 3.5 4.5 4.5L6 12.5"/></svg>
                                </button>
                            @endforeach
                        </div>
                    </section>
                @endforeach
            </div>
        </aside>

        <div class="ops-report-canvas">
            <header wire:key="report-selection-{{ $selectedType }}" class="ops-report-selection">
                <span class="ops-report-file-icon ops-report-file-icon-{{ $selected->format() }}" aria-hidden="true">
                    @if($selected->format() === 'pdf')
                        <svg viewBox="0 0 28 28" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M7.5 3.5h8l5 5v16h-13z"/><path d="M15.5 3.5v5h5M10.5 17h7M10.5 13h7"/></svg>
                    @else
                        <svg viewBox="0 0 28 28" fill="none" stroke="currentColor" stroke-width="1.6"><rect x="4" y="4" width="20" height="20" rx="3"/><path d="M4 11h20M11 4v20M17.5 11v13"/></svg>
                    @endif
                </span>

                <div class="min-w-0 flex-1">
                    <p class="text-[0.68rem] font-semibold uppercase tracking-[0.12em] text-cobalt">{{ strtoupper($selected->format()) }} template</p>
                    <h2 class="mt-1 text-[1.65rem] font-semibold leading-tight tracking-[-0.035em] text-ink">{{ \App\Support\UiText::title($selected->label()) }}</h2>
                    <p class="mt-1 max-w-2xl text-sm leading-5 text-muted">{{ $selected->description() }}</p>
                </div>

                <span class="ops-report-retention">
                    <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><circle cx="10" cy="10" r="7"/><path d="M10 6v4l2.5 1.5"/></svg>
                    30-day retention
                </span>
            </header>

            <form wire:submit="generate" class="ops-report-generator">
                <div class="ops-report-generator-heading">
                    <div>
                        <p class="text-sm font-semibold text-ink">Reporting Period</p>
                        <p class="mt-0.5 text-xs text-muted">Choose the inclusive date range for this export.</p>
                    </div>
                    <span class="ops-report-background-state"><span></span>Runs In Background</span>
                </div>

                @error('selectedType')
                    <div class="mt-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-danger" role="alert">{{ $message }}</div>
                @enderror

                <div class="mt-5 grid items-start gap-4 md:grid-cols-2 xl:grid-cols-3">
                    <x-combobox id="report-customer-search" label="Customer" model="customerSearch" :placeholder="$selected->isMonthly() ? 'Search or select a customer' : 'All accessible customers'" :required="$selected->isMonthly()" :hint="$selected->isMonthly() ? 'Monthly reports are prepared for one customer.' : null" :error="$errors->first('customer')">
                        <x-slot:options>
                            <button type="button" class="ops-combobox-option" role="option" aria-selected="{{ $customer === '' ? 'true' : 'false' }}" wire:click="clearCustomer" @click="open = false" @keydown.arrow-down.prevent="$el.nextElementSibling?.focus()">
                                <span>{{ $selected->isMonthly() ? 'Select A Customer' : 'All Accessible Customers' }}</span>
                                @if($customer === '')<svg class="ops-combobox-option-check" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m4 10 4 4 8-9"/></svg>@endif
                            </button>
                            @forelse($customers as $customerOption)
                                <button type="button" class="ops-combobox-option" role="option" aria-selected="{{ $customer === (string) $customerOption->public_id ? 'true' : 'false' }}" wire:key="report-customer-option-{{ $customerOption->public_id }}" wire:click="selectCustomer('{{ $customerOption->public_id }}')" @click="open = false" @keydown.arrow-down.prevent="$el.nextElementSibling?.focus()" @keydown.arrow-up.prevent="$el.previousElementSibling?.focus()">
                                    <span class="truncate">{{ \App\Support\UiText::title((string) $customerOption->name) }}</span>
                                    @if($customer === (string) $customerOption->public_id)<svg class="ops-combobox-option-check" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m4 10 4 4 8-9"/></svg>@endif
                                </button>
                            @empty
                                <p class="ops-combobox-empty">No matching customers.</p>
                            @endforelse
                        </x-slot:options>
                    </x-combobox>

                    <x-field label="Number or title" for="report-search" :error="$errors->first('search')">
                        <x-input id="report-search" wire:model="search" placeholder="Optional search" :invalid="$errors->has('search')" />
                    </x-field>

                    <x-field label="{{ $selected->isCaseReport() ? 'Handler' : 'Engineer' }}" for="report-assignee" :error="$errors->first('assignee')">
                        <x-select id="report-assignee" wire:model="assignee" :invalid="$errors->has('assignee')">
                            <option value="">All {{ $selected->isCaseReport() ? 'handlers' : 'engineers' }}</option>
                            @foreach($assignees as $assigneeOption)
                                <option value="{{ $assigneeOption->public_id }}">{{ $assigneeOption->name }}</option>
                            @endforeach
                        </x-select>
                    </x-field>

                    <x-field label="Status" for="report-status" :error="$errors->first('status')">
                        <x-select id="report-status" wire:model="status" :invalid="$errors->has('status')">
                            <option value="">All statuses</option>
                            @foreach($selected->isCaseReport() ? \App\Domain\Cases\Enums\CaseStatus::cases() : \App\Domain\JobSheets\Enums\JobStatus::cases() as $statusOption)
                                <option value="{{ $statusOption->value }}">{{ $statusOption->label() }}</option>
                            @endforeach
                        </x-select>
                    </x-field>

                    @if($selected->isCaseReport())
                        <x-field label="Priority" for="report-priority" :error="$errors->first('priority')">
                            <x-select id="report-priority" wire:model="priority" :invalid="$errors->has('priority')">
                                <option value="">All priorities</option>
                                @foreach(\App\Domain\Cases\Enums\Priority::cases() as $priorityOption)
                                    <option value="{{ $priorityOption->value }}">{{ $priorityOption->label() }}</option>
                                @endforeach
                            </x-select>
                        </x-field>
                    @endif
                </div>

                <div class="mt-5 grid items-end gap-4 md:grid-cols-2 xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto]">
                    <x-field label="From" for="report-from" :error="$errors->first('from')" required>
                        <x-input id="report-from" type="date" wire:model="from" :invalid="$errors->has('from')" aria-describedby="report-from-error" />
                    </x-field>
                    <x-field label="To" for="report-to" :error="$errors->first('to')" required>
                        <x-input id="report-to" type="date" wire:model="to" :invalid="$errors->has('to')" aria-describedby="report-to-error" />
                    </x-field>
                    <x-button type="submit" wire:loading.attr="disabled" wire:target="generate" class="w-full md:col-span-2 xl:col-span-1 xl:w-auto">
                        <svg wire:loading.remove wire:target="generate" class="size-4" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M10 3v9m0 0 3.5-3.5M10 12 6.5 8.5M4 15.5h12"/></svg>
                        <svg wire:loading wire:target="generate" class="size-4 animate-spin" viewBox="0 0 20 20" fill="none" aria-hidden="true"><circle cx="10" cy="10" r="7" stroke="currentColor" stroke-opacity=".25" stroke-width="2"/><path d="M17 10a7 7 0 0 0-7-7" stroke="currentColor" stroke-width="2"/></svg>
                        <span wire:loading.remove wire:target="generate">Generate {{ strtoupper($selected->format()) }}</span>
                        <span wire:loading wire:target="generate">Queueing…</span>
                    </x-button>
                </div>
            </form>

            <section class="ops-report-history" aria-labelledby="recent-exports-heading">
                <div class="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h2 id="recent-exports-heading" class="text-lg font-semibold tracking-[-0.015em] text-ink">Recent Exports</h2>
                        <p class="mt-0.5 text-xs text-muted">Files generated from your account.</p>
                    </div>
                    <span class="ops-report-refresh-state">
                        <svg viewBox="0 0 18 18" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M14.5 7A6 6 0 1 0 15 10"/><path d="M11.5 4.5H15V8"/></svg>
                        Auto-refresh
                    </span>
                </div>

                @if($exports->isEmpty())
                    <x-empty-state class="mt-4" title="No reports generated yet" description="Choose a template and reporting period above." />
                @else
                    <div class="ops-report-history-list mt-4" aria-live="polite">
                        @foreach($exports as $export)
                            <div class="ops-report-history-row">
                                <span class="ops-report-history-icon ops-report-option-icon-{{ $export->type->format() }}" aria-hidden="true">
                                    @if($export->type->format() === 'pdf')
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path d="M7 3.5h7l4 4v13H7z"/><path d="M14 3.5v4h4M9.5 15.5h5M9.5 12h5"/></svg>
                                    @else
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><rect x="4" y="4" width="16" height="16" rx="2"/><path d="M4 10h16M10 4v16M15 10v10"/></svg>
                                    @endif
                                </span>

                                <div class="min-w-0">
                                    <p class="truncate text-sm font-semibold text-ink">{{ \App\Support\UiText::title($export->type->label()) }}</p>
                                    <p class="mt-0.5 text-xs text-muted">
                                        {{ \Illuminate\Support\Carbon::parse(data_get($export->filters, 'from'))->format('d M Y') }}
                                        <span class="mx-1 text-black/20">→</span>
                                        {{ \Illuminate\Support\Carbon::parse(data_get($export->filters, 'to'))->format('d M Y') }}
                                        <span class="mx-1 text-black/20">·</span>
                                        {{ $export->created_at->diffForHumans() }}
                                    </p>
                                </div>

                                <div class="ops-report-history-status"><x-status :value="$export->status" /></div>

                                <div class="ops-report-history-action">
                                    @if($export->isReady() && Route::has('reports.download'))
                                        <a href="{{ route('reports.download', $export) }}" class="ops-report-download">
                                            Download
                                            <svg viewBox="0 0 18 18" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M9 3v9m0 0 3-3m-3 3L6 9M3.5 14.5h11"/></svg>
                                        </a>
                                    @elseif($export->status === 'failed')
                                        <span class="text-sm font-medium text-danger">Generation Failed</span>
                                    @elseif($export->status === 'expired')
                                        <span class="text-sm text-muted">File Removed</span>
                                    @else
                                        <span class="text-sm text-muted">{{ $export->status === 'processing' ? 'Generating…' : 'Waiting…' }}</span>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                    <div class="mt-5">{{ $exports->links('components.pagination') }}</div>
                @endif
            </section>
        </div>
    </section>
</div>
