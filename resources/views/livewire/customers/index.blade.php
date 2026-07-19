<div x-data @customer-create-closed.window="$nextTick(() => $refs.createTrigger?.focus())">
    <x-page-header title="Customers" description="Contacts, service context, coverage and complete work history.">
        <x-slot:actions>
            @can('create', \App\Models\Customer::class)
                <x-button x-ref="createTrigger" type="button" wire:click="openCreate">
                    <svg class="size-4" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M10 4v12M4 10h12"/></svg>
                    Add Customer
                </x-button>
            @endcan
        </x-slot:actions>
    </x-page-header>

    @if($showCreate)
        @teleport('body')
            <div
                class="ops-modal-backdrop fixed inset-0 z-[100] overflow-y-auto overscroll-contain p-2 sm:p-6"
                x-data="opsFocusScope()"
                x-init="activate($el); $nextTick(() => $refs.customerName.focus())"
                @keydown.tab="contain($event)"
                @keydown.escape.window.stop.prevent="deactivate(); $wire.closeCreate()"
            >
                <section class="ops-sheet mx-auto flex max-h-[calc(100svh-1rem)] w-full max-w-[46rem] flex-col overflow-hidden sm:my-[3svh] sm:max-h-[calc(94svh-3rem)]" role="dialog" aria-modal="true" aria-labelledby="new-customer-title" aria-describedby="new-customer-description">
                    <header class="flex shrink-0 items-start justify-between gap-6 border-b border-black/10 px-5 py-5 sm:px-7 sm:py-6">
                        <div class="flex min-w-0 items-start gap-3.5">
                            <span class="grid size-10 shrink-0 place-items-center rounded-[0.85rem] bg-cobalt text-white shadow-[inset_0_1px_rgb(255_255_255/0.35),0_7px_18px_rgb(0_90_190/0.2)]" aria-hidden="true">
                                <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 20V7.5L12 4l8 3.5V20M8 10h.01M12 10h.01M16 10h.01M8 14h.01M12 14h.01M16 14h.01M10 20v-3h4v3"/></svg>
                            </span>
                            <div class="min-w-0">
                                <h2 id="new-customer-title" class="text-xl font-semibold tracking-[-0.025em] text-ink">New Customer</h2>
                                <p id="new-customer-description" class="mt-1 text-sm leading-5 text-muted">Start with the account details. Contacts and coverage can be added next.</p>
                            </div>
                        </div>
                        <button type="button" wire:click="closeCreate" class="grid size-10 shrink-0 place-items-center rounded-full text-muted transition hover:bg-black/[0.055] hover:text-ink active:scale-90 max-sm:size-11" aria-label="Close new customer form">
                            <svg class="size-5" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="m5 5 10 10M15 5 5 15"/></svg>
                        </button>
                    </header>

                    <form wire:submit="createCustomer" class="flex min-h-0 flex-1 flex-col" novalidate>
                        <div class="min-h-0 flex-1 overflow-y-auto px-5 py-5 sm:px-7 sm:py-6">
                            @if($errors->any())
                                <div class="ops-form-error mb-5" role="alert" tabindex="-1" data-ops-validation-summary>
                                    <p class="font-semibold">Review the highlighted customer details.</p>
                                </div>
                            @endif
                            <div class="grid gap-4 sm:grid-cols-2">
                                <x-field label="Customer name" for="customer-name" required :error="$errors->first('name')" class="sm:col-span-2">
                                    <x-input x-ref="customerName" id="customer-name" wire:model="name" autocomplete="organization" placeholder="e.g. Northstar Manufacturing" required :invalid="$errors->has('name')" />
                                </x-field>
                                <x-field label="Group" for="customer-group" :error="$errors->first('group_id')">
                                    <x-select id="customer-group" wire:model="group_id" :invalid="$errors->has('group_id')">
                                        <option value="">No Group</option>
                                        @foreach($groups as $groupOption)<option value="{{ $groupOption->id }}">{{ \App\Support\UiText::title((string) $groupOption->name) }}</option>@endforeach
                                    </x-select>
                                </x-field>
                                <x-field label="Preferred handler" for="customer-handler" :error="$errors->first('preferred_handler_id')">
                                    <x-select id="customer-handler" wire:model="preferred_handler_id" :invalid="$errors->has('preferred_handler_id')">
                                        <option value="">Not Assigned</option>
                                        @foreach($handlers as $handler)<option value="{{ $handler->id }}">{{ \App\Support\UiText::title((string) $handler->name) }}</option>@endforeach
                                    </x-select>
                                </x-field>
                            </div>

                            <fieldset class="mt-6 border-t border-black/10 pt-6">
                                <legend class="text-sm font-semibold text-ink">Contact & Service</legend>
                                <p class="mt-0.5 text-xs leading-5 text-muted">Optional details help the team route and prepare for work.</p>
                                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                                    <x-field label="Main phone" for="customer-phone" :error="$errors->first('phone')">
                                        <x-input id="customer-phone" wire:model="phone" type="tel" autocomplete="tel" placeholder="e.g. +60 7-555 0188" :invalid="$errors->has('phone')" />
                                    </x-field>
                                    <x-field label="Address" for="customer-address" :error="$errors->first('address')">
                                        <x-textarea id="customer-address" wire:model="address" rows="3" autocomplete="street-address" placeholder="Street, city and state" :invalid="$errors->has('address')">{{ $address }}</x-textarea>
                                    </x-field>
                                    <x-field label="Service alert" for="customer-suspension" hint="Use only for an instruction technicians must see before work." :error="$errors->first('suspension_message')" class="sm:col-span-2">
                                        <x-textarea id="customer-suspension" wire:model="suspension_message" rows="3" placeholder="e.g. Call the site manager before arrival" :invalid="$errors->has('suspension_message')">{{ $suspension_message }}</x-textarea>
                                    </x-field>
                                </div>
                            </fieldset>
                        </div>

                        <footer class="flex shrink-0 flex-col-reverse gap-2 border-t border-black/10 bg-white/70 px-5 py-4 backdrop-blur-xl sm:flex-row sm:items-center sm:justify-between sm:px-7">
                            <p class="hidden text-xs text-muted sm:block">You can complete the customer profile after creation.</p>
                            <div class="flex flex-col-reverse gap-2 sm:flex-row">
                                <x-button type="button" wire:click="closeCreate" variant="secondary" class="w-full sm:w-auto">Cancel</x-button>
                                <x-button type="submit" wire:loading.attr="disabled" wire:target="createCustomer" class="w-full sm:w-auto">
                                    <span wire:loading.remove wire:target="createCustomer">Create Customer</span>
                                    <span wire:loading wire:target="createCustomer">Creating…</span>
                                </x-button>
                            </div>
                        </footer>
                    </form>
                </section>
            </div>
        @endteleport
    @endif

    <section class="ops-filter-surface mt-4" aria-label="Customer filters">
        <div class="grid gap-3 lg:grid-cols-[minmax(260px,1fr)_220px_190px]">
            <label><span class="sr-only">Search customers or contacts</span><x-input wire:model.live.debounce.300ms="search" type="search" placeholder="Search customers or contacts…" /></label>
            <label><span class="sr-only">Filter By Group</span><x-select wire:model.live="group"><option value="">All Groups</option>@foreach($groups as $groupOption)<option value="{{ $groupOption->id }}">{{ \App\Support\UiText::title((string) $groupOption->name) }}</option>@endforeach</x-select></label>
            <label><span class="sr-only">Filter By Account Status</span><x-select wire:model.live="status"><option value="active">Active Customers</option><option value="inactive">Inactive Customers</option><option value="all">All Customers</option></x-select></label>
        </div>
        <p wire:loading.delay class="mt-3 text-sm text-muted" role="status">Refreshing customer list…</p>
    </section>

    <section class="ops-list-surface mt-4 overflow-hidden px-3" aria-label="Customer list">
        @forelse($customers as $customer)
            <a href="{{ route('customers.show', $customer) }}" wire:navigate class="ops-list-link is-clickable ops-row group grid min-h-20 gap-2 border-b border-line px-2 py-4 sm:grid-cols-[minmax(220px,1.5fr)_minmax(160px,1fr)_160px_130px] sm:items-center">
                <div>
                    <div class="flex flex-wrap items-center gap-2"><h2 class="font-semibold text-ink group-hover:text-cobalt">{{ \App\Support\UiText::title((string) $customer->name) }}</h2>@unless($customer->is_active)<x-status value="inactive" label="Inactive" />@endunless</div>
                    <p class="mt-1 text-sm text-muted">{{ $customer->group?->name ?? 'No group' }}</p>
                </div>
                <div class="text-sm"><p class="text-ink">{{ $customer->preferredHandler?->name ?? 'No preferred handler' }}</p><p class="mt-1 text-muted">{{ $customer->phone ?: 'No main phone' }}</p></div>
                <p class="text-sm text-muted">{{ $customer->contacts_count }} {{ Str::plural('contact', $customer->contacts_count) }}</p>
                <p class="text-sm text-muted">Updated {{ $customer->updated_at->diffForHumans() }}</p>
            </a>
        @empty
            <x-empty-state title="No customers match this view" description="Clear a filter or create a customer to begin recording support work." />
        @endforelse
    </section>

    @if($customers->hasPages())<div class="py-6">{{ $customers->links('components.pagination') }}</div>@endif
</div>
