<div class="ops-create-page min-w-0 w-full">
    <x-page-header title="New case" description="Capture the customer report, preserve its service context, and make the first owner explicit." />

    @if ($errors->any())
        <div class="ops-form-error mt-6" role="alert" tabindex="-1" data-ops-validation-summary>
            <p class="font-semibold">Review the highlighted fields before creating this case.</p>
        </div>
    @endif

    <form wire:submit="save" class="ops-command-surface mt-4" novalidate>
        <div class="ops-command-primary space-y-7">
            <section aria-label="Case details">
                <div class="grid gap-5 sm:grid-cols-2">
                    <x-combobox
                        id="customer-search"
                        label="Customer"
                        model="customerSearch"
                        placeholder="Search or select a customer"
                        required
                        :error="$errors->first('customerId')"
                    >
                        <x-slot:options>
                            @forelse ($this->customers as $customerOption)
                                <button
                                    type="button"
                                    class="ops-combobox-option"
                                    role="option"
                                    aria-selected="{{ $customerId === (string) $customerOption->id ? 'true' : 'false' }}"
                                    wire:key="case-customer-option-{{ $customerOption->id }}"
                                    wire:click="selectCustomer({{ $customerOption->id }})"
                                    @click="open = false"
                                    @keydown.arrow-down.prevent="$el.nextElementSibling?.focus()"
                                    @keydown.arrow-up.prevent="$el.previousElementSibling?.focus()"
                                >
                                    <span class="truncate">{{ \App\Support\UiText::title((string) $customerOption->name) }}</span>
                                    @if($customerId === (string) $customerOption->id)
                                        <svg class="ops-combobox-option-check" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m4 10 4 4 8-9"/></svg>
                                    @endif
                                </button>
                            @empty
                                <p class="ops-combobox-empty">No matching customers.</p>
                            @endforelse
                        </x-slot:options>
                    </x-combobox>

                    <x-combobox
                        id="contact-search"
                        label="Contact / PIC"
                        model="contactSearch"
                        :placeholder="$customerId === '' ? 'Select a customer first' : 'Search or select a contact'"
                        :disabled="$customerId === ''"
                        :error="$errors->first('contactId')"
                    >
                        <x-slot:options>
                            <button
                                type="button"
                                class="ops-combobox-option"
                                role="option"
                                aria-selected="{{ $contactId === '' ? 'true' : 'false' }}"
                                wire:click="clearContact"
                                @click="open = false"
                                @keydown.arrow-down.prevent="$el.nextElementSibling?.focus()"
                            >
                                <span>No Named Contact</span>
                                @if($contactId === '')
                                    <svg class="ops-combobox-option-check" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m4 10 4 4 8-9"/></svg>
                                @endif
                            </button>
                            @forelse ($this->contacts as $contactOption)
                                <button
                                    type="button"
                                    class="ops-combobox-option"
                                    role="option"
                                    aria-selected="{{ $contactId === (string) $contactOption->id ? 'true' : 'false' }}"
                                    wire:key="case-contact-option-{{ $contactOption->id }}"
                                    wire:click="selectContact({{ $contactOption->id }})"
                                    @click="open = false"
                                    @keydown.arrow-down.prevent="$el.nextElementSibling?.focus()"
                                    @keydown.arrow-up.prevent="$el.previousElementSibling?.focus()"
                                >
                                    <span class="min-w-0 truncate">{{ \App\Support\UiText::title((string) $contactOption->name) }}{{ $contactOption->is_default ? ' · Default' : '' }}</span>
                                    @if($contactId === (string) $contactOption->id)
                                        <svg class="ops-combobox-option-check" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m4 10 4 4 8-9"/></svg>
                                    @endif
                                </button>
                            @empty
                                <p class="ops-combobox-empty">No active contacts for this customer.</p>
                            @endforelse
                        </x-slot:options>
                    </x-combobox>
                    @if ($this->selectedCustomer?->suspension_message)
                        <div class="ops-service-alert sm:col-span-2" role="status">
                            <span class="font-semibold">Customer Notice:</span> {{ $this->selectedCustomer->suspension_message }}
                        </div>
                    @endif

                    <x-field label="Issue title" for="case-title" required :error="$errors->first('title')" class="sm:col-span-2">
                        <x-input id="case-title" wire:model="title" maxlength="180" :invalid="$errors->has('title')" aria-describedby="case-title-error" />
                    </x-field>

                    <x-field label="Initial report" for="case-description" required :error="$errors->first('description')" class="sm:col-span-2">
                        <x-textarea id="case-description" wire:model="description" rows="7" maxlength="20000" :invalid="$errors->has('description')" aria-describedby="case-description-error">{{ $description }}</x-textarea>
                    </x-field>

                    <x-field label="Assign to" for="case-handler" required :error="$errors->first('handlerId')">
                        <x-select id="case-handler" wire:model="handlerId" :invalid="$errors->has('handlerId')">
                            @foreach ($this->handlers as $handlerOption)
                                <option value="{{ $handlerOption->id }}">{{ \App\Support\UiText::title((string) $handlerOption->name) }} · {{ $handlerOption->role->label() }}</option>
                            @endforeach
                        </x-select>
                    </x-field>

                    <x-field label="Priority" for="case-priority" :error="$errors->first('priority')">
                        <x-select id="case-priority" wire:model="priority" :invalid="$errors->has('priority')">
                            @foreach (\App\Domain\Cases\Enums\Priority::cases() as $priorityOption)
                                <option value="{{ $priorityOption->value }}">{{ $priorityOption->label() }}</option>
                            @endforeach
                        </x-select>
                    </x-field>

                    <x-field label="Reported at" for="reported-at" hint="Displayed in the operations timezone." required :error="$errors->first('reportedAt')">
                        <x-input id="reported-at" type="datetime-local" wire:model="reportedAt" :invalid="$errors->has('reportedAt')" />
                    </x-field>

                    <x-field label="External reference" for="document-number" hint="Optional customer or vendor reference." :error="$errors->first('documentNumber')">
                        <x-input id="document-number" wire:model="documentNumber" maxlength="64" :invalid="$errors->has('documentNumber')" />
                    </x-field>
                </div>
            </section>

            <div class="flex flex-wrap items-center gap-3 border-t border-line pt-6">
                <x-button type="submit" wire:loading.attr="disabled" wire:target="save">
                    <span wire:loading.remove wire:target="save">Create Case</span>
                    <span wire:loading wire:target="save" role="status">Creating…</span>
                </x-button>
                <x-button href="{{ route('cases.index') }}" wire:navigate variant="quiet">Cancel</x-button>
            </div>
        </div>

        <aside class="ops-command-secondary" aria-labelledby="case-next-heading">
            <h2 id="case-next-heading" class="text-sm font-semibold uppercase tracking-[0.08em] text-muted">What Happens Next</h2>
            <ol class="mt-4 space-y-5 text-sm text-muted">
                <li><span class="mr-2 font-mono font-semibold text-cobalt">01</span> The owner receives the case in their work queue.</li>
                <li><span class="mr-2 font-mono font-semibold text-cobalt">02</span> Replies and internal notes build one chronological record.</li>
                <li><span class="mr-2 font-mono font-semibold text-cobalt">03</span> Link the case to a job sheet when work needs timing or billing.</li>
            </ol>
            <p class="mt-6 border-l-2 border-caution pl-3 text-sm text-muted">Customer replies may be emailed to the saved contact. Internal notes always remain staff-only.</p>
        </aside>
    </form>
</div>
