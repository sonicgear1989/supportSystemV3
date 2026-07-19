<div>
    <x-settings-page-header title="Customer Groups" description="Organise related customers for browsing and reporting.">
        <x-slot:actions>
            @can('create', \App\Models\CustomerGroup::class)<x-button wire:click="createNew"><span class="text-lg leading-none">+</span> New Group</x-button>@endcan
        </x-slot:actions>
    </x-settings-page-header>

    <div class="ops-settings-workspace mt-7 max-w-5xl">
        <aside class="ops-settings-collection" aria-label="Customer groups">
            <header class="ops-settings-collection-head">
                <div>
                    <p class="ops-settings-section-kicker">Organisation</p>
                    <h2>Ordered groups</h2>
                </div>
                <span class="ops-settings-count">{{ $groups->total() }}</span>
            </header>

            <div class="border-b border-line p-3">
                <label for="group-search" class="sr-only">Search customer groups</label>
                <x-input id="group-search" type="search" wire:model.live.debounce.250ms="search" placeholder="Search groups…" />
            </div>

            <div class="ops-settings-records">
                @forelse($groups as $group)
                    <button type="button" wire:click="edit({{ $group->id }})" class="ops-settings-record group {{ $editingId === $group->id ? 'is-selected' : '' }}" aria-pressed="{{ $editingId === $group->id ? 'true' : 'false' }}">
                        <span class="ops-settings-order">{{ $group->sort_order }}</span>
                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-[0.84rem] font-semibold text-ink group-hover:text-cobalt-dark">{{ \App\Support\UiText::title((string) $group->name) }}</span>
                            <span class="mt-0.5 block text-[0.7rem] text-muted">{{ $group->customers_count }} {{ \Illuminate\Support\Str::plural('customer', $group->customers_count) }}</span>
                        </span>
                        <x-status :value="$group->is_active ? 'active' : 'cancelled'" :label="$group->is_active ? 'Active' : 'Inactive'" />
                    </button>
                @empty
                    <x-empty-state title="No customer groups found" :description="$search !== '' ? 'Try a different group name.' : 'Add the first group to organise the customer directory.'" />
                @endforelse
            </div>
            <p wire:loading.delay wire:target="search" class="px-4 py-3 text-sm text-muted" role="status">Updating groups…</p>
            @if($groups->hasPages())<div class="border-t border-line p-3">{{ $groups->links('components.pagination') }}</div>@endif
        </aside>

        <section class="ops-settings-editor" aria-labelledby="group-editor-title">
            <header class="ops-settings-editor-head">
                <div>
                    <p class="ops-settings-section-kicker">{{ $editingId ? 'Selected group' : 'New group' }}</p>
                    <h2 id="group-editor-title">{{ $editingId ? 'Edit Group' : 'Create Group' }}</h2>
                    <p>{{ $editingId ? 'Update its display name, order or availability.' : 'Add a stable group to the customer directory.' }}</p>
                </div>
            </header>

            <form wire:submit="save" class="ops-settings-form">
                <div class="grid gap-5 sm:grid-cols-[minmax(0,1fr)_8rem]">
                    <x-field label="Group name" for="group-name" :error="$errors->first('name')" required><x-input id="group-name" wire:model="name" :invalid="$errors->has('name')" /></x-field>
                    <x-field label="Order" for="group-order" :error="$errors->first('sortOrder')" hint="Lower appears first"><x-input id="group-order" type="number" min="0" wire:model="sortOrder" :invalid="$errors->has('sortOrder')" /></x-field>
                </div>

                <label class="ops-settings-toggle-row">
                    <input type="checkbox" wire:model="isActive" class="size-4 rounded border-line text-cobalt focus:ring-cobalt">
                    <span><span class="block text-sm font-semibold text-ink">Active Group</span><span class="mt-0.5 block text-xs text-muted">Inactive groups remain attached to existing customers.</span></span>
                </label>

                @if($confirmingDeactivation)
                    <div class="ops-destructive-review" role="alert">
                        <p class="font-semibold">Deactivate this group?</p>
                        <p class="mt-1 text-sm">Existing customers keep the group, but it will not be available for new assignments.</p>
                        <div class="mt-3 flex flex-wrap gap-2">
                            <x-button type="submit" wire:loading.attr="disabled" wire:target="save" variant="danger">Confirm &amp; Save</x-button>
                            <x-button type="button" wire:click="$set('confirmingDeactivation', false)" variant="quiet">Go Back</x-button>
                        </div>
                    </div>
                @else
                    <div class="ops-settings-form-actions"><x-button type="submit" wire:loading.attr="disabled" wire:target="save"><span wire:loading.remove wire:target="save">Save Group</span><span wire:loading wire:target="save">Saving…</span></x-button></div>
                @endif
            </form>
        </section>
    </div>
</div>
