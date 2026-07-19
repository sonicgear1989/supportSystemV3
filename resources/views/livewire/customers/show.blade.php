<div>
    <x-record-header
        :back-href="route('customers.index')"
        back-label="All Customers"
        :avatar="str($customer->name)->trim()->substr(0, 2)->upper()"
        identifier="Customer Account"
        :title="$customer->name"
    >
        <x-slot:badge><x-status :value="$customer->is_active ? 'active' : 'inactive'" :label="$customer->is_active ? 'Active Customer' : 'Inactive Customer'" /></x-slot:badge>
        <x-slot:meta>
            <span>{{ $customer->group?->name ?? 'No group' }}</span>
            <span class="text-black/20" aria-hidden="true">•</span>
            <span>{{ $customer->preferredHandler?->name ? 'Handled by '.$customer->preferredHandler->name : 'No preferred handler' }}</span>
        </x-slot:meta>
        @if ($customer->suspension_message)
            <x-slot:alert>
                <div class="ops-service-alert max-w-2xl" role="note">
                    <svg class="mt-0.5 size-4 shrink-0" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M10 3.25 17.25 16H2.75L10 3.25Z"/><path d="M10 7v4.5M10 14.2v.1"/></svg>
                    <p><span class="font-semibold">Service Alert</span><span class="mx-1 text-black/25">·</span>{{ $customer->suspension_message }}</p>
                </div>
            </x-slot:alert>
        @endif
    </x-record-header>

    <nav class="ops-record-tabs ops-scroll-tabs mt-3 overflow-x-auto" aria-label="Customer sections" tabindex="0">
        @foreach (['overview' => 'Overview', 'contacts' => 'Contacts', 'notes' => 'Notes', 'coverage' => 'Coverage', 'history' => 'Cases & Jobs'] as $tabKey => $tabLabel)
            <button type="button" wire:click="selectTab('{{ $tabKey }}')" class="ops-record-tab shrink-0" aria-pressed="{{ $tab === $tabKey ? 'true' : 'false' }}">
                {{ \App\Support\UiText::title((string) $tabLabel) }}
                @if ($tabKey === 'contacts' && $contactsTotal > 0)<span class="ops-tab-count">{{ $contactsTotal }}</span>@endif
            </button>
        @endforeach
    </nav>

    <div wire:loading.delay class="py-3 text-sm text-muted" role="status">Updating customer workspace…</div>

    @if ($tab === 'overview')
        <section class="ops-customer-panel mt-7" aria-labelledby="customer-details-title">
            <div class="ops-customer-overview-head">
                <div class="flex min-w-0 items-center gap-3">
                    <span class="ops-section-symbol" aria-hidden="true">
                        <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path d="M4 20V7l8-4 8 4v13"/><path d="M8 20v-7h8v7M3 20h18"/></svg>
                    </span>
                    <div class="min-w-0">
                        <h2 id="customer-details-title" class="text-lg font-semibold tracking-[-0.015em] text-ink">{{ $editingCustomer ? 'Edit Customer Details' : 'Account Information' }}</h2>
                        <p class="mt-0.5 text-xs text-muted">{{ $editingCustomer ? 'Update the customer record used across cases and job sheets.' : 'Core service and ownership details for this customer.' }}</p>
                    </div>
                </div>
                @can('update', $customer)
                    @unless($editingCustomer)
                        <x-button type="button" wire:click="beginCustomerEdit" variant="secondary" size="compact">
                            <svg class="size-3.5" viewBox="0 0 18 18" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="m12.75 2.75 2.5 2.5L6 14.5l-3.25.75L3.5 12l9.25-9.25Z"/></svg>
                            Edit
                        </x-button>
                    @endunless
                @endcan
            </div>

            <div class="{{ $editingCustomer ? 'ops-customer-overview-editing' : 'ops-customer-overview-body' }}">
                @if($editingCustomer)
                    <form wire:submit="saveCustomer" class="grid gap-5 sm:grid-cols-2" novalidate>
                        <x-field label="Customer name" for="detail-name" required :error="$errors->first('name')" class="sm:col-span-2">
                            <x-input id="detail-name" wire:model="name" required :invalid="$errors->has('name')" />
                        </x-field>
                        <x-field label="Group" for="detail-group" :error="$errors->first('group_id')">
                            <x-select id="detail-group" wire:model="group_id" :invalid="$errors->has('group_id')">
                                <option value="">No Group</option>
                                @foreach ($groups as $groupOption)
                                    <option value="{{ $groupOption->id }}">{{ \App\Support\UiText::title((string) $groupOption->name) }}</option>
                                @endforeach
                            </x-select>
                        </x-field>
                        <x-field label="Preferred handler" for="detail-handler" :error="$errors->first('preferred_handler_id')">
                            <x-select id="detail-handler" wire:model="preferred_handler_id" :invalid="$errors->has('preferred_handler_id')">
                                <option value="">Not Assigned</option>
                                @foreach ($handlers as $handler)
                                    <option value="{{ $handler->id }}">{{ \App\Support\UiText::title((string) $handler->name) }}</option>
                                @endforeach
                            </x-select>
                        </x-field>
                        <x-field label="Main phone" for="detail-phone" :error="$errors->first('phone')">
                            <x-input id="detail-phone" wire:model="phone" :invalid="$errors->has('phone')" />
                        </x-field>
                        <x-field label="Address" for="detail-address" :error="$errors->first('address')" class="sm:row-span-2">
                            <x-textarea id="detail-address" wire:model="address" rows="5" :invalid="$errors->has('address')">{{ $address }}</x-textarea>
                        </x-field>
                        <x-field label="Service alert" for="detail-alert" hint="Shown prominently before service work." :error="$errors->first('suspension_message')">
                            <x-textarea id="detail-alert" wire:model="suspension_message" rows="3" :invalid="$errors->has('suspension_message')">{{ $suspension_message }}</x-textarea>
                        </x-field>
                        <label class="flex min-h-11 items-center gap-3 text-sm font-semibold text-ink">
                            <input wire:model="is_active" type="checkbox" class="size-4 rounded border-line text-cobalt focus:ring-cobalt">
                            Active Customer
                        </label>
                        @if($confirmingCustomerDeactivation)
                            <div class="ops-destructive-review sm:col-span-2" role="alert">
                                <p class="font-semibold">Deactivate this customer?</p>
                                <p class="mt-1 text-sm">Existing cases and job sheets stay available, but new work cannot select this customer.</p>
                                <div class="mt-3 flex flex-wrap gap-2">
                                    <x-button type="button" wire:click="confirmCustomerDeactivation" wire:loading.attr="disabled" wire:target="confirmCustomerDeactivation" variant="danger">Confirm Deactivation</x-button>
                                    <x-button type="button" wire:click="$set('confirmingCustomerDeactivation', false)" variant="quiet">Go Back</x-button>
                                </div>
                            </div>
                        @endif
                        <div class="flex items-center gap-3 sm:col-span-2">
                            <x-button type="submit" wire:loading.attr="disabled" wire:target="saveCustomer">
                                <span wire:loading.remove wire:target="saveCustomer">Save Customer</span>
                                <span wire:loading wire:target="saveCustomer">Saving…</span>
                            </x-button>
                            <x-button type="button" wire:click="cancelCustomerEdit" variant="quiet">Cancel</x-button>
                            <p x-data="{ shown: false }" x-on:customer-saved.window="shown = true; setTimeout(() => shown = false, 2600)" x-show="shown" x-cloak class="text-sm text-positive" role="status">Customer saved.</p>
                        </div>
                    </form>
                @else
                    <dl class="ops-customer-facts">
                        <div class="ops-customer-fact">
                            <span class="ops-fact-icon" aria-hidden="true"><svg class="size-4" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M3.5 16.5V7.2L10 3.5l6.5 3.7v9.3"/><path d="M7 16.5v-5h6v5M2.5 16.5h15"/></svg></span>
                            <div><dt>Group</dt><dd>{{ $customer->group?->name ?? 'No group' }}</dd></div>
                        </div>
                        <div class="ops-customer-fact">
                            <span class="ops-fact-icon" aria-hidden="true"><svg class="size-4" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6"><circle cx="10" cy="6.5" r="3"/><path d="M4.5 16.5c.6-3 2.5-4.5 5.5-4.5s4.9 1.5 5.5 4.5"/></svg></span>
                            <div><dt>Preferred Handler</dt><dd>{{ $customer->preferredHandler?->name ?? 'Not assigned' }}</dd></div>
                        </div>
                        <div class="ops-customer-fact">
                            <span class="ops-fact-icon" aria-hidden="true"><svg class="size-4" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M6.3 3.5 8 7 6 8.5c1 2.4 3.1 4.5 5.5 5.5l1.5-2 3.5 1.7v2.1c0 .9-.7 1.7-1.7 1.7C8 17.5 2.5 12 2.5 5.2c0-.9.8-1.7 1.7-1.7h2.1Z"/></svg></span>
                            <div>
                                <dt>Main Phone</dt>
                                <dd>@if($customer->phone)<a href="tel:{{ $customer->phone }}" class="text-cobalt hover:text-cobalt-dark">{{ $customer->phone }}</a>@else<span class="font-normal text-muted">Not added</span>@endif</dd>
                            </div>
                        </div>
                        <div class="ops-customer-fact ops-customer-fact-wide">
                            <span class="ops-fact-icon" aria-hidden="true"><svg class="size-4" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M16.5 8.4c0 4.8-6.5 8.1-6.5 8.1S3.5 13.2 3.5 8.4a6.5 6.5 0 1 1 13 0Z"/><circle cx="10" cy="8" r="2"/></svg></span>
                            <div><dt>Service Address</dt><dd class="whitespace-pre-line">{{ $customer->address ?: 'Not added' }}</dd></div>
                        </div>
                    </dl>

                    <aside class="ops-customer-snapshot" aria-labelledby="support-snapshot-title">
                        <div>
                            <p class="text-[0.68rem] font-semibold uppercase tracking-[0.08em] text-cobalt">Workspace</p>
                            <h3 id="support-snapshot-title" class="mt-1 text-base font-semibold text-ink">Support Snapshot</h3>
                        </div>
                        <div class="mt-5 grid grid-cols-2 divide-x divide-black/[0.08]">
                            <button type="button" wire:click="selectTab('contacts')" class="ops-customer-stat text-left">
                                <span class="ops-number block text-2xl font-semibold tracking-[-0.04em] text-ink">{{ $contactsTotal }}</span>
                                <span class="mt-1 block text-xs text-muted">Contacts</span>
                            </button>
                            <button type="button" wire:click="selectTab('coverage')" class="ops-customer-stat pl-5 text-left">
                                <span class="ops-number block text-2xl font-semibold tracking-[-0.04em] text-ink">{{ $customer->coverageEngineers->count() }}</span>
                                <span class="mt-1 block text-xs text-muted">Coverage</span>
                            </button>
                        </div>
                        <div class="mt-5 border-t border-black/[0.08] pt-4">
                            <p class="text-xs text-muted">Last Updated</p>
                            <p class="mt-1 text-sm font-medium text-ink">{{ $customer->updated_at->timezone(config('app.display_timezone'))->format('j M Y, H:i') }}</p>
                        </div>
                    </aside>
                @endif
            </div>
        </section>
    @endif

    @if ($tab === 'contacts')
        <section class="ops-customer-panel mt-7" aria-labelledby="contacts-title">
            <div class="ops-customer-tab-head">
                <div class="flex min-w-0 items-center gap-3">
                    <span class="ops-section-symbol" aria-hidden="true">
                        <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><circle cx="9" cy="8" r="3"/><path d="M3.5 19c.6-4 2.5-6 5.5-6s4.9 2 5.5 6M16 7h5M16 11h5M17 15h4"/></svg>
                    </span>
                    <div class="min-w-0">
                        <h2 id="contacts-title" class="text-lg font-semibold tracking-[-0.015em] text-ink">Contacts</h2>
                        <p class="mt-0.5 text-xs text-muted">People and communication details used during support work.</p>
                    </div>
                </div>
                <span class="ops-tab-count ops-number">{{ $contactsTotal }}</span>
            </div>

            <div @class(['ops-customer-tab-layout', 'ops-customer-tab-layout-with-aside' => auth()->user()->can('manageContacts', $customer)])>
                <div class="ops-customer-tab-main">
                    <div class="divide-y divide-line">
                    @forelse ($customer->contacts as $contact)
                        <article class="ops-row -mx-2 grid min-h-[5.5rem] gap-3 rounded-lg px-2 py-4 sm:grid-cols-[minmax(180px,1fr)_minmax(210px,1fr)_auto] sm:items-start">
                            <div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <h3 class="font-semibold text-ink">{{ \App\Support\UiText::title((string) $contact->name) }}</h3>
                                    @if ($contact->is_default)<x-status value="active" label="Default PIC" />@endif
                                    @unless ($contact->is_active)<x-status value="inactive" label="Inactive" />@endunless
                                </div>
                                <p class="mt-1 text-sm text-muted">{{ $contact->email ?: 'No email' }}</p>
                            </div>
                            <div class="text-sm leading-6">
                                <p>{{ $contact->phone ?: 'No direct phone' }}</p>
                                <p class="text-muted">{{ $contact->mobile ?: 'No mobile number' }}</p>
                            </div>
                            @can('update', $contact)
                                <x-button type="button" wire:click="beginContactEdit({{ $contact->id }})" variant="quiet" size="compact">Edit</x-button>
                            @endcan
                            @if($editing_contact_id === $contact->id)
                                <form wire:submit="saveContact" class="grid gap-4 border-t border-line pt-4 sm:col-span-3 sm:grid-cols-2" novalidate>
                                    <x-field label="Name" for="edit-contact-name-{{ $contact->id }}" required :error="$errors->first('edit_contact_name')">
                                        <x-input id="edit-contact-name-{{ $contact->id }}" wire:model="edit_contact_name" required :invalid="$errors->has('edit_contact_name')" />
                                    </x-field>
                                    <x-field label="Email" for="edit-contact-email-{{ $contact->id }}" :error="$errors->first('edit_contact_email')">
                                        <x-input id="edit-contact-email-{{ $contact->id }}" wire:model="edit_contact_email" type="email" :invalid="$errors->has('edit_contact_email')" />
                                    </x-field>
                                    <x-field label="Phone" for="edit-contact-phone-{{ $contact->id }}" :error="$errors->first('edit_contact_phone')">
                                        <x-input id="edit-contact-phone-{{ $contact->id }}" wire:model="edit_contact_phone" :invalid="$errors->has('edit_contact_phone')" />
                                    </x-field>
                                    <x-field label="Mobile" for="edit-contact-mobile-{{ $contact->id }}" :error="$errors->first('edit_contact_mobile')">
                                        <x-input id="edit-contact-mobile-{{ $contact->id }}" wire:model="edit_contact_mobile" :invalid="$errors->has('edit_contact_mobile')" />
                                    </x-field>
                                    <div class="flex flex-wrap gap-x-5 gap-y-2 sm:col-span-2">
                                        <label class="flex min-h-11 items-center gap-2 text-sm font-medium text-ink"><input wire:model="edit_contact_is_default" type="checkbox" class="size-4 rounded border-line text-cobalt focus:ring-cobalt">Default PIC</label>
                                        <label class="flex min-h-11 items-center gap-2 text-sm font-medium text-ink"><input wire:model="edit_contact_is_active" type="checkbox" class="size-4 rounded border-line text-cobalt focus:ring-cobalt">Active Contact</label>
                                    </div>
                                    <div class="flex flex-wrap gap-2 sm:col-span-2">
                                        <x-button type="submit" wire:loading.attr="disabled" wire:target="saveContact">Save Contact</x-button>
                                        <x-button type="button" wire:click="cancelContactEdit" variant="quiet">Cancel</x-button>
                                    </div>
                                </form>
                            @endif
                        </article>
                    @empty
                        <div class="py-14 text-center">
                            <h3 class="font-semibold text-ink">No Contacts Recorded</h3>
                            <p class="mt-2 text-sm text-muted">Add the first point of contact before creating customer work.</p>
                        </div>
                    @endforelse
                    </div>
                    @if($contactsTotal > $customer->contacts->count())
                        <div class="mt-4 flex justify-center">
                            <x-button type="button" wire:click="loadMoreContacts" wire:loading.attr="disabled" wire:target="loadMoreContacts" variant="secondary">View More Contacts <span aria-hidden="true">({{ $customer->contacts->count() }} of {{ $contactsTotal }})</span></x-button>
                        </div>
                    @endif
                </div>

                @can('manageContacts', $customer)
                <aside class="ops-customer-tab-aside" aria-labelledby="add-contact-title">
                    <h2 id="add-contact-title" class="text-lg font-semibold">Add Contact</h2>
                    <p class="mt-1 text-sm text-muted">Create a contact that can be selected on cases and job sheets.</p>
                    <form wire:submit="addContact" class="mt-4 space-y-4" novalidate>
                        <x-field label="Name" for="contact-name" required :error="$errors->first('contact_name')"><x-input id="contact-name" wire:model="contact_name" required :invalid="$errors->has('contact_name')" /></x-field>
                        <x-field label="Email" for="contact-email" :error="$errors->first('contact_email')"><x-input id="contact-email" wire:model="contact_email" type="email" :invalid="$errors->has('contact_email')" /></x-field>
                        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-1 xl:grid-cols-2">
                            <x-field label="Phone" for="contact-phone" :error="$errors->first('contact_phone')"><x-input id="contact-phone" wire:model="contact_phone" :invalid="$errors->has('contact_phone')" /></x-field>
                            <x-field label="Mobile" for="contact-mobile" :error="$errors->first('contact_mobile')"><x-input id="contact-mobile" wire:model="contact_mobile" :invalid="$errors->has('contact_mobile')" /></x-field>
                        </div>
                        <label class="flex min-h-11 items-center gap-3 text-sm font-semibold text-ink"><input wire:model="contact_is_default" type="checkbox" class="size-4 rounded border-line text-cobalt focus:ring-cobalt">Set As Default PIC</label>
                        <x-button type="submit" wire:loading.attr="disabled" wire:target="addContact">Add Contact</x-button>
                    </form>
                </aside>
                @endcan
            </div>
        </section>
    @endif

    @if ($tab === 'notes')
        <section class="ops-customer-panel mt-7" aria-labelledby="notes-title">
            <div class="ops-customer-tab-head">
                <div class="flex min-w-0 items-center gap-3">
                    <span class="ops-section-symbol" aria-hidden="true">
                        <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path d="M5 3.5h11l3 3V20.5H5z"/><path d="M16 3.5v4h3M8 11h8M8 15h8"/></svg>
                    </span>
                    <div class="min-w-0">
                        <h2 id="notes-title" class="text-lg font-semibold tracking-[-0.015em] text-ink">Operational Notes</h2>
                        <p class="mt-0.5 text-xs text-muted">Durable internal context that stays with this customer.</p>
                    </div>
                </div>
                <span class="ops-tab-count ops-number">{{ $notesTotal }}</span>
            </div>

            <div @class(['ops-customer-tab-layout', 'ops-customer-tab-layout-with-aside' => auth()->user()->can('addNote', $customer)])>
                <div class="ops-customer-tab-main">
                    <div class="divide-y divide-line">
                    @forelse ($customer->notes as $note)
                        <article class="py-5 first:pt-1">
                            <p class="whitespace-pre-line text-sm leading-6 text-ink">{{ $note->body }}</p>
                            <p class="mt-3 text-xs text-muted">{{ $note->author?->name ?? 'Imported record' }} · {{ $note->created_at->timezone(config('app.display_timezone'))->format('j M Y, H:i') }}</p>
                        </article>
                    @empty
                        <div class="py-14 text-center"><h3 class="font-semibold text-ink">No Operational Notes</h3><p class="mt-2 text-sm text-muted">Capture durable context that should remain with this customer.</p></div>
                    @endforelse
                    </div>
                    @if($notesTotal > $customer->notes->count())
                        <div class="mt-4 flex justify-center">
                            <x-button type="button" wire:click="loadMoreNotes" wire:loading.attr="disabled" wire:target="loadMoreNotes" variant="secondary">View More Notes <span aria-hidden="true">({{ $customer->notes->count() }} of {{ $notesTotal }})</span></x-button>
                        </div>
                    @endif
                </div>

                @can('addNote', $customer)
                <aside class="ops-customer-tab-aside" aria-labelledby="add-note-title">
                    <h2 id="add-note-title" class="text-lg font-semibold">Add Note</h2>
                    <p class="mt-1 text-sm text-muted">Notes are internal and never sent to the customer.</p>
                    <form wire:submit="addNote" class="mt-4">
                        <label for="note-body" class="sr-only">Note</label>
                        <x-textarea id="note-body" wire:model="note_body" rows="7" placeholder="Add durable operational context…" :invalid="$errors->has('note_body')">{{ $note_body }}</x-textarea>
                        @error('note_body') <p class="mt-2 text-sm text-danger" role="alert">{{ $message }}</p> @enderror
                        <x-button type="submit" wire:loading.attr="disabled" wire:target="addNote" class="mt-4">Add Internal Note</x-button>
                    </form>
                </aside>
                @endcan
            </div>
        </section>
    @endif

    @if ($tab === 'coverage')
        <section class="ops-customer-panel mt-7" aria-labelledby="coverage-title">
            <div class="ops-customer-tab-head">
                <div class="flex min-w-0 items-center gap-3">
                    <span class="ops-section-symbol" aria-hidden="true">
                        <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><circle cx="8" cy="8" r="3"/><circle cx="17" cy="9" r="2.5"/><path d="M2.5 19c.7-4 2.5-6 5.5-6s4.8 2 5.5 6M14 14c2.9-.5 5.4 1.1 6.5 4.5"/></svg>
                    </span>
                    <div class="min-w-0">
                        <h2 id="coverage-title" class="text-lg font-semibold tracking-[-0.015em] text-ink">Team Coverage</h2>
                        <p class="mt-0.5 text-xs text-muted">Active users familiar with this customer; new cases are not assigned automatically.</p>
                    </div>
                </div>
                <span class="ops-tab-count ops-number">{{ $customer->coverageEngineers->count() }}</span>
            </div>

            <div class="ops-customer-tab-main">
                @can('manageCoverage', $customer)
                <form wire:submit="saveCoverage" class="max-w-4xl">
                    <fieldset class="divide-y divide-line">
                        <legend class="sr-only">Select Coverage Users</legend>
                        @forelse ($coverageUsers as $coverageUser)
                            <label class="ops-row -mx-2 flex min-h-16 cursor-pointer items-center justify-between gap-4 rounded-lg px-2 py-3">
                                <span><span class="block font-semibold text-ink">{{ \App\Support\UiText::title((string) $coverageUser->name) }}</span><span class="mt-1 block text-sm text-muted">{{ $coverageUser->role->label() }}</span></span>
                                <input wire:model="coverage_user_ids" type="checkbox" value="{{ $coverageUser->id }}" class="size-5 rounded border-line text-cobalt focus:ring-cobalt">
                            </label>
                        @empty
                            <p class="py-8 text-sm text-muted">No active users are available. An admin must activate a user account first.</p>
                        @endforelse
                    </fieldset>
                    <x-button type="submit" wire:loading.attr="disabled" wire:target="saveCoverage" class="mt-5">Save Coverage</x-button>
                </form>
                @else
                <ul class="max-w-4xl divide-y divide-line">
                    @forelse ($customer->coverageEngineers as $coverageUser)
                        <li class="py-4 first:pt-0"><span class="font-semibold text-ink">{{ \App\Support\UiText::title((string) $coverageUser->name) }}</span><span class="ml-2 text-sm text-muted">{{ $coverageUser->role->label() }}</span></li>
                    @empty
                        <li class="py-8 text-sm text-muted">No preferred team coverage has been set.</li>
                    @endforelse
                </ul>
                @endcan
            </div>
        </section>
    @endif

    @if ($tab === 'history')
        <section class="ops-customer-panel mt-7" aria-labelledby="history-title">
            <div class="ops-customer-tab-head">
                <div class="flex min-w-0 items-center gap-3">
                    <span class="ops-section-symbol" aria-hidden="true">
                        <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path d="M4 6h16M4 12h16M4 18h10"/><circle cx="18" cy="18" r="2"/></svg>
                    </span>
                    <div class="min-w-0">
                        <h2 id="history-title" class="text-lg font-semibold tracking-[-0.015em] text-ink">Cases &amp; Jobs</h2>
                        <p class="mt-0.5 text-xs text-muted">Recent support and service work for this customer.</p>
                    </div>
                </div>
            </div>

            <div class="ops-customer-history-grid">
                <section class="ops-customer-history-section" aria-labelledby="case-history-title">
                    <div class="flex items-center justify-between gap-4">
                        <h3 id="case-history-title" class="text-base font-semibold text-ink">Recent Cases</h3>
                        <span class="ops-tab-count ops-number">{{ $caseHistoryTotal }}</span>
                    </div>
                    <div class="mt-3 divide-y divide-line border-t border-line">
                    @forelse ($customer->cases as $caseItem)
                        <a href="{{ route('cases.show', $caseItem) }}" wire:navigate class="ops-row -mx-2 grid min-h-20 gap-2 rounded-lg px-2 py-4 sm:grid-cols-[1fr_auto] sm:items-center">
                            <div><span class="ops-number font-mono text-sm font-semibold text-cobalt">{{ \App\Support\UiText::recordNumber($caseItem->case_number) }}</span><h4 class="mt-1 font-semibold text-ink">{{ \App\Support\UiText::title((string) $caseItem->title) }}</h4></div>
                            <div class="sm:text-right"><x-status :value="$caseItem->status" :label="$caseItem->status->label()" /><p class="mt-1 text-xs text-muted">{{ $caseItem->reported_at->timezone(config('app.display_timezone'))->format('j M Y') }}</p></div>
                        </a>
                    @empty
                        <div class="py-14 text-center"><h3 class="font-semibold text-ink">No Cases Yet</h3><p class="mt-2 text-sm text-muted">New customer cases will appear here.</p></div>
                    @endforelse
                    </div>
                    @if($caseHistoryTotal > $customer->cases->count())
                        <div class="mt-4 flex justify-center">
                            <x-button type="button" wire:click="loadMoreCaseHistory" wire:loading.attr="disabled" wire:target="loadMoreCaseHistory" variant="secondary">View More Cases <span aria-hidden="true">({{ $customer->cases->count() }} of {{ $caseHistoryTotal }})</span></x-button>
                        </div>
                    @endif
                </section>
                <section class="ops-customer-history-section" aria-labelledby="job-history-title">
                    <div class="flex items-center justify-between gap-4">
                        <h3 id="job-history-title" class="text-base font-semibold text-ink">Recent Job Sheets</h3>
                        <span class="ops-tab-count ops-number">{{ $jobHistoryTotal }}</span>
                    </div>
                    <div class="mt-3 divide-y divide-line border-t border-line">
                    @forelse ($customer->jobSheets as $job)
                        <a href="{{ route('jobs.show', $job) }}" wire:navigate class="ops-row -mx-2 grid min-h-20 gap-2 rounded-lg px-2 py-4 sm:grid-cols-[1fr_auto] sm:items-center">
                            <div><span class="ops-number font-mono text-sm font-semibold text-cobalt">{{ \App\Support\UiText::recordNumber($job->job_number) }}</span><h4 class="mt-1 font-semibold text-ink">{{ $job->service_type->label() }} Service</h4></div>
                            <div class="sm:text-right"><x-status :value="$job->status" :label="$job->status->label()" /><p class="mt-1 text-xs text-muted">{{ $job->service_at?->timezone(config('app.display_timezone'))->format('j M Y') ?? 'Date not set' }}</p></div>
                        </a>
                    @empty
                        <div class="py-14 text-center"><h3 class="font-semibold text-ink">No Job Sheets Yet</h3><p class="mt-2 text-sm text-muted">Linked field and remote work will appear here.</p></div>
                    @endforelse
                    </div>
                    @if($jobHistoryTotal > $customer->jobSheets->count())
                        <div class="mt-4 flex justify-center">
                            <x-button type="button" wire:click="loadMoreJobHistory" wire:loading.attr="disabled" wire:target="loadMoreJobHistory" variant="secondary">View More Job Sheets <span aria-hidden="true">({{ $customer->jobSheets->count() }} of {{ $jobHistoryTotal }})</span></x-button>
                        </div>
                    @endif
                </section>
            </div>
        </section>
    @endif
</div>
