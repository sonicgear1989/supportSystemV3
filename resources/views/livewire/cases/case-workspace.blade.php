<div aria-labelledby="case-heading">
    <x-record-header
        :back-href="route('cases.index')"
        back-label="All Cases"
        avatar="CS"
        :identifier="\App\Support\UiText::recordNumber($caseRecord->case_number)"
        :title="$caseRecord->title"
        heading-id="case-heading"
    >
        <x-slot:badge>
            <x-status :value="$caseRecord->status" :label="$caseRecord->status->label()" />
            <span class="inline-flex items-center gap-1.5 text-xs font-medium text-muted"><span class="size-1.5 rounded-full bg-current opacity-50" aria-hidden="true"></span>{{ $caseRecord->priority->label() }} Priority</span>
        </x-slot:badge>
        <x-slot:meta>
            <span class="font-medium text-ink">{{ $caseRecord->customer_name }}</span>
            <span aria-hidden="true">·</span>
            <span>{{ $caseRecord->contact_name ?? 'No Contact Selected' }}</span>
            <span aria-hidden="true">·</span>
            <span>Owner {{ $caseRecord->handler?->name ?? 'Unassigned' }}</span>
        </x-slot:meta>
        <x-slot:actions>
                <x-button :href="route('cases.print', $caseRecord)" target="_blank" variant="secondary">
                    <svg class="size-4" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M5.5 7V3.5h9V7M5 14H3.5V8.5h13V14H15M5.5 11.5h9v5h-9z"/></svg>
                    Print
                </x-button>
                <x-button type="button" wire:click="toggleFollowing" wire:loading.attr="disabled" wire:target="toggleFollowing" variant="secondary" aria-pressed="{{ $this->isFollowing ? 'true' : 'false' }}">
                    <svg class="size-4" viewBox="0 0 20 20" fill="{{ $this->isFollowing ? 'currentColor' : 'none' }}" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="m10 2.8 2.15 4.36 4.81.7-3.48 3.39.82 4.79L10 13.78l-4.3 2.26.82-4.79L3.04 7.86l4.81-.7z"/></svg>
                    {{ $this->isFollowing ? 'Following' : 'Follow Case' }}
                </x-button>
        </x-slot:actions>
    </x-record-header>

    <div class="ops-record-layout ops-record-layout-wide-inspector mt-4">
        <section
            class="ops-chat-shell min-w-0 overflow-hidden"
            aria-labelledby="conversation-heading"
            x-data
            x-init="$nextTick(() => $refs.chatLog.scrollTop = $refs.chatLog.scrollHeight)"
            x-on:case-activity-added.window="$nextTick(() => $refs.chatLog.scrollTo({ top: $refs.chatLog.scrollHeight, behavior: 'smooth' }))"
        >
            <header class="flex min-h-[4.75rem] items-center justify-between gap-4 border-b border-black/10 px-4 py-3 sm:px-5">
                <div class="flex min-w-0 items-center gap-3">
                    <span class="grid size-10 shrink-0 place-items-center rounded-full bg-gradient-to-b from-[#64a9ff] to-[#1478e8] text-sm font-semibold text-white shadow-[inset_0_1px_rgb(255_255_255/0.45),0_5px_14px_rgb(0_90_190/0.2)]" aria-hidden="true">{{ Str::upper(Str::substr($caseRecord->contact_name ?: $caseRecord->customer_name, 0, 1)) }}</span>
                    <div class="min-w-0">
                        <h2 id="conversation-heading" class="truncate font-semibold text-ink">Customer Conversation</h2>
                        <p class="mt-0.5 truncate text-xs text-muted">{{ $caseRecord->contact_name ?? 'Customer contact' }} · {{ $caseRecord->customer_name }}</p>
                    </div>
                </div>
                <div @class(['flex shrink-0 items-center gap-2 text-xs font-medium', 'text-positive' => $caseRecord->customer_visible, 'text-caution' => ! $caseRecord->customer_visible])>
                    <span @class(['size-2 rounded-full shadow-[0_0_0_3px_rgb(36_138_61/0.1)]', 'bg-positive' => $caseRecord->customer_visible, 'bg-caution' => ! $caseRecord->customer_visible]) aria-hidden="true"></span>
                    <span class="hidden sm:inline">{{ $caseRecord->customer_visible ? 'Customer Record' : 'Internal Case' }}</span>
                    <span wire:loading.delay role="status" aria-live="polite" class="ops-loading-inline hidden text-muted">Updating…</span>
                </div>
            </header>

            <div x-ref="chatLog" class="ops-chat-log min-h-[28rem] max-h-[58svh] space-y-5 overflow-y-auto px-4 py-5 sm:px-5 sm:py-6" role="log" aria-live="polite" aria-label="Case conversation">
                <article class="flex items-end gap-2.5">
                    <span class="grid size-8 shrink-0 place-items-center rounded-full bg-white text-xs font-semibold text-[#41627e] shadow-sm ring-1 ring-black/5" aria-hidden="true">{{ Str::upper(Str::substr($caseRecord->contact_name ?: $caseRecord->customer_name, 0, 1)) }}</span>
                    <div class="max-w-[82%] sm:max-w-[76%]">
                        <p class="mb-1 px-1 text-[0.68rem] font-semibold text-[#607285]">{{ $caseRecord->contact_name ?? $caseRecord->customer_name }}</p>
                        <div class="ops-chat-bubble ops-chat-bubble-incoming">
                            <p class="whitespace-pre-wrap text-[0.92rem] leading-6 text-ink">{{ $caseRecord->description }}</p>
                            <div class="mt-2 flex flex-wrap items-center justify-end gap-x-2 text-[0.64rem] text-[#7a8792]">
                                <span>Initial Report</span>
                                <time>{{ $caseRecord->reported_at->timezone(config('app.display_timezone'))->format('j M, g:i a') }}</time>
                            </div>
                        </div>
                    </div>
                </article>

                @if($this->activityTotal > $this->activities->count())
                    <div class="flex justify-center">
                        <x-button type="button" wire:click="loadEarlierActivity" wire:loading.attr="disabled" wire:target="loadEarlierActivity" variant="secondary">
                            <span wire:loading.remove wire:target="loadEarlierActivity">View Earlier Activity ({{ $this->activities->count() }} of {{ $this->activityTotal }})</span>
                            <span wire:loading wire:target="loadEarlierActivity">Loading…</span>
                        </x-button>
                    </div>
                @endif

                @forelse ($this->activities as $activity)
                    @if ($activity->type === \App\Domain\Cases\Enums\ActivityType::CustomerReply)
                        <article wire:key="activity-{{ $activity->public_id }}" class="flex justify-end">
                            <div class="max-w-[82%] sm:max-w-[76%]">
                                <p class="mb-1 px-1 text-right text-[0.68rem] font-semibold text-[#56718d]">{{ $activity->author?->name ?? 'Support team' }}</p>
                                <div class="ops-chat-bubble ops-chat-bubble-outgoing">
                                    @if ($activity->is_important)
                                        <span class="mb-2 inline-flex rounded-full bg-white/15 px-2 py-0.5 text-[0.65rem] font-semibold text-white">Important</span>
                                    @endif
                                    <p class="whitespace-pre-wrap text-[0.92rem] leading-6">{{ $activity->body }}</p>
                                    <div class="mt-2 flex items-center justify-end gap-1.5 text-[0.64rem] text-white/75">
                                        <time>{{ $activity->created_at->timezone(config('app.display_timezone'))->format('j M, g:i a') }}</time>
                                        <svg class="size-3.5" viewBox="0 0 18 14" fill="none" stroke="currentColor" stroke-width="1.6" aria-label="Visible to customer"><path d="m1.5 7 3 3 5-6M7 9.5l1 1 7-7"/></svg>
                                    </div>
                                </div>
                            </div>
                        </article>
                    @elseif ($activity->type === \App\Domain\Cases\Enums\ActivityType::InternalNote)
                        <article wire:key="activity-{{ $activity->public_id }}" class="ops-chat-note mx-auto max-w-[92%] p-3.5 sm:p-4">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex items-center gap-2 text-xs font-semibold text-[#81520e]">
                                    <svg class="size-3.5" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><rect x="4.5" y="8.5" width="11" height="8" rx="2"/><path d="M7 8.5V6a3 3 0 0 1 6 0v2.5"/></svg>
                                    <span>Internal Note · Staff Only</span>
                                    @if ($activity->is_important)<span class="rounded-full bg-[#8c5c12]/10 px-2 py-0.5">Important</span>@endif
                                </div>
                                <time class="text-[0.68rem] text-[#8a704b]">{{ $activity->created_at->timezone(config('app.display_timezone'))->format('j M, g:i a') }}</time>
                            </div>
                            <p class="mt-2 whitespace-pre-wrap text-sm leading-6 text-[#54380e]">{{ $activity->body }}</p>
                            <p class="mt-2 text-[0.68rem] text-[#8a704b]">{{ $activity->author?->name ?? 'Support team' }}</p>
                        </article>
                    @else
                        <article wire:key="activity-{{ $activity->public_id }}" class="flex justify-center px-4">
                            <div class="ops-chat-event max-w-[90%] text-center">
                                <span>{{ $activity->body }}</span>
                                <time class="ml-1 opacity-70">{{ $activity->created_at->timezone(config('app.display_timezone'))->format('j M, g:i a') }}</time>
                            </div>
                        </article>
                    @endif
                @empty
                    <div class="flex justify-center px-4">
                        <p class="ops-chat-event">No Replies Or Internal Notes Yet</p>
                    </div>
                @endforelse
            </div>

            @can('addActivity', $caseRecord)
                <form wire:submit="postActivity" class="border-t border-black/10 bg-white/80 px-4 py-4 backdrop-blur-xl sm:px-5" aria-labelledby="composer-heading">
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <h3 id="composer-heading" class="text-sm font-semibold text-ink">New Message</h3>
                            <p @class(['mt-0.5 text-xs', 'text-positive' => $composerType === 'customer_reply', 'text-caution' => $composerType === 'internal_note'])>
                                {{ $composerType === 'customer_reply' ? 'Visible to the customer.' : 'Private to your support team.' }}
                            </p>
                        </div>
                        <fieldset class="ops-segmented grid w-full grid-cols-2 sm:w-auto">
                            <legend class="sr-only">Message Audience</legend>
                            <label class="ops-segment cursor-default" aria-pressed="{{ $composerType === 'customer_reply' ? 'true' : 'false' }}">
                                <input type="radio" wire:model.live="composerType" value="customer_reply" class="sr-only">
                                <span>Reply To Customer</span>
                            </label>
                            <label class="ops-segment cursor-default" aria-pressed="{{ $composerType === 'internal_note' ? 'true' : 'false' }}">
                                <input type="radio" wire:model.live="composerType" value="internal_note" class="sr-only">
                                <span>Internal Note</span>
                            </label>
                        </fieldset>
                    </div>
                    @error('composerType') <p class="mt-2 text-sm text-danger">{{ $message }}</p> @enderror

                    <div @class(['mt-3 rounded-[1rem] border p-2 shadow-sm', 'border-black/10 bg-white' => $composerType === 'customer_reply', 'border-[#e7c88e] bg-[#fffaf0]' => $composerType === 'internal_note'])>
                        <label for="case-message" class="sr-only">Message</label>
                        <x-textarea id="case-message" wire:model="message" rows="3" maxlength="20000" :placeholder="$composerType === 'customer_reply' ? 'Write a reply the customer can understand…' : 'Add a private operational note…'" class="min-h-24 resize-none border-0 bg-transparent shadow-none focus:shadow-none" :invalid="$errors->has('message')">{{ $message }}</x-textarea>
                        @error('message') <p class="px-2 pb-1 text-sm text-danger">{{ $message }}</p> @enderror

                        <div class="flex flex-col gap-2 border-t border-black/[0.07] px-1 pt-2 sm:flex-row sm:items-center sm:justify-between">
                            <label class="inline-flex min-h-11 items-center gap-2 px-1 text-xs font-medium text-muted">
                                <input type="checkbox" wire:model="important" class="size-4 rounded border-line text-cobalt focus:ring-cobalt">
                                Mark Important
                            </label>
                            <x-button type="submit" wire:loading.attr="disabled" wire:target="postActivity" class="w-full sm:w-auto">
                                <span wire:loading.remove wire:target="postActivity" class="inline-flex items-center gap-2">
                                    {{ $composerType === 'customer_reply' ? 'Send Reply' : 'Add Note' }}
                                    <svg class="size-4" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m3 3 14 7-14 7 2-7zM5 10h12"/></svg>
                                </span>
                                <span wire:loading wire:target="postActivity">Sending…</span>
                            </x-button>
                        </div>
                    </div>
                </form>
            @endcan
        </section>

        <aside class="ops-record-inspector overflow-hidden lg:sticky lg:top-24 lg:self-start" aria-labelledby="case-context-heading">
            <div class="p-5">
            <div class="flex items-center justify-between gap-3">
                <div>
                    <h2 id="case-context-heading" class="text-lg font-semibold text-ink">Case Details</h2>
                    <p class="mt-0.5 text-xs text-muted">Customer, ownership and workflow.</p>
                </div>
                @can('update', $caseRecord)
                    @if(! $editingDetails && $caseRecord->status !== \App\Domain\Cases\Enums\CaseStatus::Closed)
                        <x-button type="button" wire:click="beginEditingDetails" size="compact" variant="secondary">Edit Details</x-button>
                    @endif
                @endcan
            </div>

            @if($editingDetails)
                <form wire:submit="saveDetails" class="mt-5 space-y-5 border-y border-line py-5" aria-label="Edit case details">
                    <x-field label="Case title" for="edit-case-title" required :error="$errors->first('editTitle')">
                        <x-input id="edit-case-title" wire:model="editTitle" :invalid="$errors->has('editTitle')" />
                    </x-field>

                    <x-field label="Initial report" for="edit-case-description" required :error="$errors->first('editDescription')">
                        <x-textarea id="edit-case-description" wire:model="editDescription" rows="5" :invalid="$errors->has('editDescription')">{{ $editDescription }}</x-textarea>
                    </x-field>

                    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-1 xl:grid-cols-2">
                        <x-field label="Priority" for="edit-case-priority" required :error="$errors->first('editPriority')">
                            <x-select id="edit-case-priority" wire:model="editPriority" :invalid="$errors->has('editPriority')">
                                @foreach(\App\Domain\Cases\Enums\Priority::cases() as $priorityOption)
                                    <option value="{{ $priorityOption->value }}">{{ $priorityOption->label() }}</option>
                                @endforeach
                            </x-select>
                        </x-field>
                        <x-field label="Reported at" for="edit-case-reported" required :error="$errors->first('editReportedAt')">
                            <x-input id="edit-case-reported" type="datetime-local" wire:model="editReportedAt" :invalid="$errors->has('editReportedAt')" />
                        </x-field>
                    </div>

                    @can('reassign', $caseRecord)
                        <x-field label="Owner" for="edit-case-handler" required :error="$errors->first('editHandlerId')">
                            <x-select id="edit-case-handler" wire:model="editHandlerId" :invalid="$errors->has('editHandlerId')">
                                @foreach($this->availableHandlers as $handlerOption)
                                    <option value="{{ $handlerOption->id }}">{{ \App\Support\UiText::title((string) $handlerOption->name) }} · {{ $handlerOption->role->label() }}</option>
                                @endforeach
                            </x-select>
                        </x-field>
                    @else
                        <div><p class="text-sm font-semibold text-ink">Owner</p><p class="mt-1 text-sm text-muted">{{ $caseRecord->handler?->name ?? 'Unassigned' }}</p></div>
                    @endcan

                    <x-field label="Contact / PIC" for="edit-case-contact" hint="Saved with this case when you update." :error="$errors->first('editContactId')">
                        <x-select id="edit-case-contact" wire:model="editContactId" :invalid="$errors->has('editContactId')">
                            <option value="">No Contact Selected</option>
                            @foreach($this->availableContacts as $contactOption)
                                <option value="{{ $contactOption->id }}">{{ \App\Support\UiText::title((string) $contactOption->name) }}{{ $contactOption->is_default ? ' · Default' : '' }}</option>
                            @endforeach
                        </x-select>
                    </x-field>

                    <x-field label="Document number" for="edit-case-document" :error="$errors->first('editDocumentNumber')">
                        <x-input id="edit-case-document" wire:model="editDocumentNumber" :invalid="$errors->has('editDocumentNumber')" placeholder="Optional reference" />
                    </x-field>

                    <label class="flex min-h-11 items-start gap-3 rounded-lg border border-line bg-surface p-3 text-sm">
                        <input type="checkbox" wire:model="editCustomerVisible" class="mt-0.5 size-4 rounded border-line text-cobalt focus:ring-cobalt">
                        <span><span class="block font-semibold text-ink">Include In Customer Job Records</span><span class="mt-0.5 block text-xs leading-5 text-muted">Turn this off only when the case itself is internal.</span></span>
                    </label>

                    <div class="flex flex-wrap gap-2">
                        <x-button type="submit" wire:loading.attr="disabled" wire:target="saveDetails">
                            <span wire:loading.remove wire:target="saveDetails">Save Details</span>
                            <span wire:loading wire:target="saveDetails">Saving…</span>
                        </x-button>
                        <x-button type="button" wire:click="cancelEditingDetails" variant="quiet">Cancel</x-button>
                    </div>
                </form>
            @else
                <div class="mt-5 flex items-center gap-3 border-y border-black/10 py-4">
                    <span class="grid size-11 shrink-0 place-items-center rounded-full bg-[#eaf3ff] text-sm font-semibold text-cobalt ring-1 ring-cobalt/10" aria-hidden="true">{{ Str::upper(Str::substr($caseRecord->contact_name ?: $caseRecord->customer_name, 0, 1)) }}</span>
                    <div class="min-w-0">
                        <p class="truncate font-semibold text-ink">{{ $caseRecord->customer_name }}</p>
                        <p class="mt-0.5 truncate text-sm text-muted">{{ $caseRecord->contact_name ?? 'No contact selected' }}</p>
                    </div>
                </div>

                <dl class="grid grid-cols-2 gap-x-4 gap-y-5 py-5 text-sm">
                    <div><dt class="text-xs text-muted">Owner</dt><dd class="mt-1 font-medium text-ink">{{ $caseRecord->handler?->name ?? 'Unassigned' }}</dd></div>
                    <div><dt class="text-xs text-muted">Reported</dt><dd class="mt-1 text-ink">{{ $caseRecord->reported_at->timezone(config('app.display_timezone'))->format('j M, g:i a') }}</dd></div>
                    <div><dt class="text-xs text-muted">Customer Record</dt><dd class="mt-1 font-medium {{ $caseRecord->customer_visible ? 'text-positive' : 'text-caution' }}">{{ $caseRecord->customer_visible ? 'Included' : 'Internal Only' }}</dd></div>
                    <div><dt class="text-xs text-muted">Reference</dt><dd class="mt-1 text-ink">{{ $caseRecord->document_number ?: 'None' }}</dd></div>
                </dl>

                <div class="space-y-3 border-t border-black/10 pt-4 text-sm">
                    <div class="flex items-start gap-3">
                        <svg class="mt-0.5 size-4 shrink-0 text-muted" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M5.2 3.5h2l1 3-1.4 1.3a12 12 0 0 0 5.4 5.4l1.3-1.4 3 1v2c0 .8-.7 1.5-1.5 1.5A11.5 11.5 0 0 1 3.7 5c0-.8.7-1.5 1.5-1.5Z"/></svg>
                        @if($caseRecord->phone)<a href="tel:{{ $caseRecord->phone }}" class="break-words text-ink hover:text-cobalt">{{ $caseRecord->phone }}</a>@else<span class="text-muted">No phone recorded</span>@endif
                    </div>
                    <div class="flex items-start gap-3">
                        <svg class="mt-0.5 size-4 shrink-0 text-muted" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><rect x="2.5" y="4" width="15" height="12" rx="2"/><path d="m3.5 5 6.5 5 6.5-5"/></svg>
                        @if($caseRecord->email)<a href="mailto:{{ $caseRecord->email }}" class="break-all text-ink hover:text-cobalt">{{ $caseRecord->email }}</a>@else<span class="text-muted">No email recorded</span>@endif
                    </div>
                    <div class="flex items-start gap-3">
                        <svg class="mt-0.5 size-4 shrink-0 text-muted" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M10 17s5-4.4 5-9a5 5 0 0 0-10 0c0 4.6 5 9 5 9Z"/><circle cx="10" cy="8" r="1.7"/></svg>
                        <span class="whitespace-pre-wrap text-ink">{{ $caseRecord->address ?? 'No address recorded' }}</span>
                    </div>
                </div>
            @endif

            @can('transition', $caseRecord)
                <section class="mt-6 border-t border-black/10 pt-6" aria-labelledby="status-change-heading">
                    <h3 id="status-change-heading" class="text-base font-semibold text-ink">Change Status</h3>
                    <p class="mt-1 text-sm text-muted">Choose the next valid workflow state.</p>

                    <div class="mt-4 space-y-4">
                        <x-field label="Change to" for="target-status" required :error="$errors->first('targetStatus')">
                            <x-select id="target-status" wire:model.live="targetStatus" :invalid="$errors->has('targetStatus')">
                                <option value="">Select Next Status</option>
                                @foreach ($this->allowedStatuses as $statusOption)
                                    <option value="{{ $statusOption->value }}">{{ $statusOption->label() }}</option>
                                @endforeach
                            </x-select>
                        </x-field>
                        <x-field label="Reason" for="transition-reason" hint="Required for hold, close or reopen." :error="$errors->first('transitionReason')">
                            <x-textarea id="transition-reason" wire:model="transitionReason" rows="3" maxlength="2000" :invalid="$errors->has('transitionReason')">{{ $transitionReason }}</x-textarea>
                        </x-field>
                    </div>
                    <x-button type="button" wire:click="reviewTransition" wire:loading.attr="disabled" wire:target="reviewTransition" :disabled="$targetStatus === ''" class="mt-3 w-full" variant="secondary">
                        <span wire:loading.remove wire:target="reviewTransition">Review Status Change</span>
                        <span wire:loading wire:target="reviewTransition">Reviewing…</span>
                    </x-button>

                    @if ($confirmingTransition)
                        <div class="mt-4 rounded-xl border border-[#efd1a6] bg-[#fff6e8] p-4 shadow-sm" role="region" aria-live="polite" aria-labelledby="confirm-status-heading">
                            <h4 id="confirm-status-heading" class="font-semibold text-[#70400f]">Confirm Workflow Change</h4>
                            <p class="mt-2 text-sm text-[#70400f]">This moves the case from <strong>{{ $caseRecord->status->label() }}</strong> to <strong>{{ \App\Domain\Cases\Enums\CaseStatus::from($targetStatus)->label() }}</strong>. Closing records an explicit closed time; reopening clears it.</p>
                            <div class="mt-4 flex gap-2">
                                <x-button type="button" wire:click="cancelTransition" class="flex-1" variant="quiet">Keep Current</x-button>
                                <x-button type="button" wire:click="applyTransition" wire:loading.attr="disabled" wire:target="applyTransition" class="flex-1">Confirm Change</x-button>
                            </div>
                        </div>
                    @endif
                </section>
            @endcan

            @if($caseRecord->status === \App\Domain\Cases\Enums\CaseStatus::Closed)
                @can('delete', $caseRecord)
                    <section class="mt-6 border-t border-line pt-6" aria-labelledby="archive-case-heading">
                        <h3 id="archive-case-heading" class="text-sm font-semibold text-danger">Archive Case</h3>
                        <p class="mt-2 text-sm text-muted">Removes this closed case from active lists. An admin can restore it later.</p>
                        @if($confirmingArchive)
                            <div class="ops-destructive-review mt-4" role="alert">
                                <p class="font-semibold">Archive {{ \App\Support\UiText::recordNumber($caseRecord->case_number) }}?</p>
                                <p class="mt-1 text-sm">The case must not be linked to an active job.</p>
                                <div class="mt-3 flex flex-wrap gap-2">
                                    <x-button wire:click="archiveCase" wire:loading.attr="disabled" wire:target="archiveCase" variant="danger">Confirm Archive</x-button>
                                    <x-button wire:click="$set('confirmingArchive', false)" variant="quiet">Keep Case</x-button>
                                </div>
                            </div>
                        @else
                            <x-button class="mt-4" wire:click="$set('confirmingArchive', true)" variant="quiet">Review Archive</x-button>
                        @endif
                        @error('archive')<p class="mt-3 text-sm text-danger" role="alert">{{ $message }}</p>@enderror
                    </section>
                @endcan
            @endif
            </div>
        </aside>
    </div>
</div>
