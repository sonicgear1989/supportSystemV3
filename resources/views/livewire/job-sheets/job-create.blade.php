<div class="ops-create-page min-w-0 w-full">
    <x-page-header title="New job sheet" description="Capture the service context first. Cases and time logs are linked from the job workspace after creation." />

    @if ($errors->any())
        <div class="ops-form-error mt-6" role="alert" tabindex="-1" data-ops-validation-summary>
            <p class="font-semibold">Review the highlighted fields before creating this job sheet.</p>
        </div>
    @endif

    <form wire:submit="save" class="ops-command-surface mt-4" novalidate>
        <div class="ops-command-primary space-y-6">
            <section aria-labelledby="customer-context-heading">
                <h2 id="customer-context-heading" class="text-lg font-semibold text-ink">Customer Context</h2>
                <div class="mt-4 grid gap-5 sm:grid-cols-2">
                    <x-combobox
                        id="job-customer-search"
                        label="Customer"
                        model="customerSearch"
                        placeholder="Search or select a customer"
                        required
                        :error="$errors->first('customerId')"
                    >
                        <x-slot:options>
                            @forelse ($this->customers as $customer)
                                <button
                                    type="button"
                                    class="ops-combobox-option"
                                    role="option"
                                    aria-selected="{{ $customerId === (string) $customer->id ? 'true' : 'false' }}"
                                    wire:key="job-customer-option-{{ $customer->id }}"
                                    wire:click="selectCustomer({{ $customer->id }})"
                                    @click="open = false"
                                    @keydown.arrow-down.prevent="$el.nextElementSibling?.focus()"
                                    @keydown.arrow-up.prevent="$el.previousElementSibling?.focus()"
                                >
                                    <span class="truncate">{{ \App\Support\UiText::title((string) $customer->name) }}</span>
                                    @if($customerId === (string) $customer->id)
                                        <svg class="ops-combobox-option-check" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m4 10 4 4 8-9"/></svg>
                                    @endif
                                </button>
                            @empty
                                <p class="ops-combobox-empty">No matching customers.</p>
                            @endforelse
                        </x-slot:options>
                    </x-combobox>

                    <x-combobox
                        id="job-contact-search"
                        label="Contact / PIC"
                        model="contactSearch"
                        :placeholder="$customerId === '' ? 'Select a customer first' : 'Search or select a contact'"
                        :disabled="$customerId === ''"
                        :hint="$customerId === '' ? null : 'Optional'"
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
                            @forelse ($this->contacts as $contact)
                                <button
                                    type="button"
                                    class="ops-combobox-option"
                                    role="option"
                                    aria-selected="{{ $contactId === (string) $contact->id ? 'true' : 'false' }}"
                                    wire:key="job-contact-option-{{ $contact->id }}"
                                    wire:click="selectContact({{ $contact->id }})"
                                    @click="open = false"
                                    @keydown.arrow-down.prevent="$el.nextElementSibling?.focus()"
                                    @keydown.arrow-up.prevent="$el.previousElementSibling?.focus()"
                                >
                                    <span class="min-w-0 truncate">{{ \App\Support\UiText::title((string) $contact->name) }}{{ $contact->is_default ? ' · Default' : '' }}</span>
                                    @if($contactId === (string) $contact->id)
                                        <svg class="ops-combobox-option-check" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m4 10 4 4 8-9"/></svg>
                                    @endif
                                </button>
                            @empty
                                <p class="ops-combobox-empty">No active contacts for this customer.</p>
                            @endforelse
                        </x-slot:options>
                    </x-combobox>
                </div>
            </section>

            <section class="border-t border-line pt-6" aria-labelledby="service-heading">
                <h2 id="service-heading" class="text-lg font-semibold text-ink">Service</h2>
                <div class="mt-4 grid gap-5 sm:grid-cols-2">
                    <x-field label="Service type" for="job-service-type" required :error="$errors->first('serviceType')">
                        <x-select id="job-service-type" wire:model="serviceType" :invalid="$errors->has('serviceType')">
                            @foreach (\App\Domain\JobSheets\Enums\ServiceType::cases() as $type)
                                <option value="{{ $type->value }}">{{ $type->label() }} · {{ $type->minimumMinutes() }} Min Minimum</option>
                            @endforeach
                        </x-select>
                    </x-field>
                    <x-field label="Planned service time" for="job-service-at" :error="$errors->first('serviceAt')">
                        <x-input id="job-service-at" type="datetime-local" wire:model="serviceAt" :invalid="$errors->has('serviceAt')" />
                    </x-field>
                    <x-field label="Owner" for="job-engineer" :error="$errors->first('engineerId')" class="sm:col-span-2">
                        <x-select id="job-engineer" wire:model="engineerId" :invalid="$errors->has('engineerId')">
                            <option value="">Assign To Me</option>
                            @foreach ($this->engineers as $engineer)
                                <option value="{{ $engineer->id }}">{{ \App\Support\UiText::title((string) $engineer->name) }} · {{ $engineer->role->label() }}</option>
                            @endforeach
                        </x-select>
                    </x-field>
                    <x-field label="Work brief" for="job-remarks" hint="Keep this concise; detailed work belongs in the time logs." :error="$errors->first('remarks')" class="sm:col-span-2">
                        <x-textarea id="job-remarks" wire:model="remarks" :invalid="$errors->has('remarks')" placeholder="What work is expected?">{{ $remarks }}</x-textarea>
                    </x-field>
                </div>
            </section>

            <div class="flex flex-wrap items-center gap-3 border-t border-line pt-6">
                <x-button type="submit" wire:loading.attr="disabled" wire:target="save">
                    <span wire:loading.remove wire:target="save">Create Job Sheet</span>
                    <span wire:loading wire:target="save">Creating…</span>
                </x-button>
                <x-button href="{{ route('jobs.index') }}" wire:navigate variant="quiet">Cancel</x-button>
            </div>
        </div>

        <aside class="ops-command-secondary" aria-labelledby="next-heading">
            <h2 id="next-heading" class="text-sm font-semibold uppercase tracking-[0.08em] text-muted">What Happens Next</h2>
            <ol class="mt-4 space-y-5 text-sm text-muted">
                <li><span class="mr-2 font-mono font-semibold text-cobalt">01</span> Link one or more open cases for this customer.</li>
                <li><span class="mr-2 font-mono font-semibold text-cobalt">02</span> Start and explicitly stop the work timer.</li>
                <li><span class="mr-2 font-mono font-semibold text-cobalt">03</span> Review billing and satisfy the acceptance checklist.</li>
            </ol>
            <p class="mt-6 border-l-2 border-caution pl-3 text-sm text-muted">Acceptance never stops a timer for you. Active work must be ended deliberately.</p>
        </aside>
    </form>
</div>
