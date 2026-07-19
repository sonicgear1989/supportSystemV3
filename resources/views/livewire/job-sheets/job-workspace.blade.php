<div @if($this->runningTimers->isNotEmpty()) wire:poll.30s @endif>
    <x-record-header
        :back-href="route('jobs.index')"
        back-label="All Job Sheets"
        avatar="JS"
        :identifier="\App\Support\UiText::recordNumber($jobSheet->job_number)"
        :title="$jobSheet->customer_name"
    >
        <x-slot:badge><x-status :value="$jobSheet->status" :label="$jobSheet->status->label()" /></x-slot:badge>
        <x-slot:meta>
            <span>{{ $jobSheet->contact_name ?: 'No Contact Selected' }}</span>
            <span aria-hidden="true">·</span>
            <span>{{ $jobSheet->service_type->label() }} Service</span>
            <span aria-hidden="true">·</span>
            <span>Owner {{ $jobSheet->engineer?->name ?? 'Unassigned' }}</span>
        </x-slot:meta>
        <x-slot:actions>
            <x-button :href="route('jobs.print', $jobSheet)" target="_blank" variant="secondary">
                <svg class="size-4" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M5.5 7V3.5h9V7M5 14H3.5V8.5h13V14H15M5.5 11.5h9v5h-9z"/></svg>
                Print Job Sheet
            </x-button>
        </x-slot:actions>
    </x-record-header>

    <div wire:loading.delay class="ops-loading-inline hidden min-h-11 items-center text-sm text-muted" role="status" aria-live="polite">Updating job workspace…</div>

    <section class="ops-command-surface mt-4" aria-labelledby="timer-heading">
        <div class="ops-command-primary">
            <p class="text-xs font-semibold uppercase tracking-[0.09em] text-muted">Live Work</p>
            <h2 id="timer-heading" class="mt-1 text-xl font-semibold text-ink">Timer</h2>

            @if ($this->myRunningTimer)
                @php($elapsedMinutes = (int) $this->myRunningTimer->started_at->diffInMinutes(now()))
                <div class="mt-5 border-l-2 border-positive pl-5">
                    <div>
                        <p class="text-sm font-semibold text-positive">Running Now</p>
                        <p class="ops-number mt-1 text-3xl font-semibold tracking-[-0.04em] text-ink">{{ intdiv($elapsedMinutes, 60) > 0 ? intdiv($elapsedMinutes, 60).'h ' : '' }}{{ $elapsedMinutes % 60 }}m <span class="text-base font-medium tracking-normal text-muted">elapsed</span></p>
                        <p class="mt-1 text-sm text-muted">The timer will only stop when you explicitly stop it.</p>
                    </div>
                </div>
                <div class="mt-4 max-w-xl">
                    <x-field label="Work note" for="timer-remark" hint="Optional; saved with this completed log." :error="$errors->first('timerRemark')">
                        <x-input id="timer-remark" wire:model="timerRemark" :invalid="$errors->has('timerRemark')" placeholder="What was completed?" />
                    </x-field>
                    <x-button class="mt-3" wire:click="stopTimer" wire:loading.attr="disabled" wire:target="stopTimer" variant="secondary">
                        <span wire:loading.remove wire:target="stopTimer">Stop Timer & Save Log</span>
                        <span wire:loading wire:target="stopTimer">Stopping…</span>
                    </x-button>
                </div>
            @elseif ($jobSheet->status === \App\Domain\JobSheets\Enums\JobStatus::Active)
                <p class="mt-4 max-w-2xl text-sm text-muted">No timer is running for you on this job. Starting here is blocked if you already have a timer running on another job.</p>
                @can('manageTimer', $jobSheet)
                    <x-button class="mt-4" wire:click="startTimer" wire:loading.attr="disabled" wire:target="startTimer">Start Timer</x-button>
                @endcan
            @else
                <p class="mt-4 text-sm text-muted">Timers are locked once a job leaves Active state.</p>
            @endif

            @error('timer')<p class="mt-3 text-sm text-danger" role="alert">{{ $message }}</p>@enderror

            @can('forceStopTimer', $jobSheet)
                @if($this->runningTimers->isNotEmpty())
                    <section class="mt-6 border-t border-line pt-5" aria-labelledby="running-timers-heading">
                        <h3 id="running-timers-heading" class="text-sm font-semibold text-ink">Running Timers</h3>
                        <p class="mt-1 text-xs text-muted">Managers may force stop a timer only when its owner cannot stop it.</p>
                        <div class="mt-3 divide-y divide-line border-y border-line">
                            @foreach($this->runningTimers as $runningTimer)
                                <div class="grid min-h-16 gap-3 py-3 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-center" wire:key="running-timer-{{ $runningTimer->public_id }}">
                                    <div class="min-w-0">
                                        <p class="font-semibold text-ink">{{ $runningTimer->user?->name ?? 'Unknown user' }}</p>
                                        <p class="mt-0.5 text-xs text-muted">Started {{ $runningTimer->started_at->timezone(config('app.display_timezone'))->format('j M, H:i') }}@if(! $runningTimer->user?->is_active) · account inactive @endif</p>
                                    </div>
                                    <x-button type="button" wire:click="reviewForceStop({{ $runningTimer->id }})" variant="secondary" size="compact">Review Force Stop</x-button>
                                </div>
                            @endforeach
                        </div>

                        @if($forceStopLogId)
                            <div class="ops-destructive-review mt-4">
                                <x-field label="Force-stop reason" for="force-stop-reason" required hint="This reason is written to the work log and audit trail." :error="$errors->first('forceStopReason')">
                                    <x-textarea id="force-stop-reason" wire:model="forceStopReason" rows="3" :invalid="$errors->has('forceStopReason')">{{ $forceStopReason }}</x-textarea>
                                </x-field>
                                <div class="mt-3 flex flex-wrap gap-2">
                                    <x-button wire:click="forceStopTimer" wire:loading.attr="disabled" wire:target="forceStopTimer" variant="danger">Confirm Force Stop</x-button>
                                    <x-button wire:click="$set('forceStopLogId', null)" variant="quiet">Keep Running</x-button>
                                </div>
                            </div>
                        @endif
                        @error('forceStopReason')<p class="mt-3 text-sm text-danger" role="alert">{{ $message }}</p>@enderror
                    </section>
                @endif
            @endcan
        </div>

        <div class="ops-command-secondary" aria-labelledby="acceptance-heading">
            <p class="text-xs font-semibold uppercase tracking-[0.09em] text-muted">Next Decision</p>
            <h2 id="acceptance-heading" class="mt-1 text-lg font-semibold text-ink">Acceptance Readiness</h2>

            @if ($jobSheet->status === \App\Domain\JobSheets\Enums\JobStatus::Active)
                @if ($this->acceptanceReadiness->isReady())
                    <p class="mt-3 text-sm font-semibold text-positive">Ready To Request Acceptance</p>
                    <ul class="mt-3 space-y-2 text-sm text-muted">
                        <li>✓ At least one case is linked.</li>
                        <li>✓ Every linked case is waiting or complete.</li>
                        <li>✓ A completed work log exists.</li>
                        <li>✓ No timer is running.</li>
                    </ul>
                @else
                    <p class="mt-3 text-sm text-muted">Complete each condition before requesting acceptance.</p>
                    <ul class="mt-3 space-y-2 text-sm text-caution">
                        @foreach ($this->acceptanceReadiness->blockers as $blocker)
                            <li class="flex gap-2"><span aria-hidden="true">○</span><span>{{ $blocker }}</span></li>
                        @endforeach
                    </ul>
                @endif

                @can('requestAcceptance', $jobSheet)
                    @if ($confirmingAcceptance)
                        <div class="mt-5 border-l-2 border-cobalt bg-cobalt/[0.04] p-4">
                            <p class="text-sm font-semibold text-ink">Request Internal Acceptance?</p>
                            <p class="mt-1 text-sm text-muted">This locks timers, linked cases and billing changes. No customer link is created.</p>
                            <div class="mt-3 flex flex-wrap gap-2">
                                <x-button wire:click="requestAcceptance" wire:loading.attr="disabled" wire:target="requestAcceptance" :disabled="! $this->acceptanceReadiness->isReady()">Confirm Request</x-button>
                                <x-button wire:click="$set('confirmingAcceptance', false)" variant="quiet">Keep Editing</x-button>
                            </div>
                        </div>
                    @else
                        <x-button class="mt-5" wire:click="$set('confirmingAcceptance', true)" :disabled="! $this->acceptanceReadiness->isReady()">Request Acceptance</x-button>
                    @endif
                @endcan
            @elseif ($jobSheet->status === \App\Domain\JobSheets\Enums\JobStatus::PendingAcceptance)
                <p class="mt-3 text-sm text-muted">Requested {{ $jobSheet->acceptance_requested_at?->diffForHumans() }}. A manager or admin can accept this internal record.</p>
                <div class="mt-5 flex flex-wrap gap-2">
                    @can('accept', $jobSheet)
                        <x-button wire:click="acceptJob" wire:confirm="Accept this job? Only linked cases already marked Complete will be closed." wire:loading.attr="disabled" wire:target="acceptJob">Accept Job</x-button>
                    @endcan
                    @can('withdrawAcceptance', $jobSheet)
                        <x-button wire:click="withdrawAcceptance" wire:confirm="Withdraw this request and reopen the job for editing?" wire:loading.attr="disabled" wire:target="withdrawAcceptance" variant="secondary">Withdraw Request</x-button>
                    @endcan
                </div>
                @cannot('accept', $jobSheet)
                    <p class="mt-4 text-sm font-semibold text-caution">Waiting For Manager Review.</p>
                @endcannot
            @elseif ($jobSheet->status === \App\Domain\JobSheets\Enums\JobStatus::Accepted)
                <p class="mt-3 text-sm font-semibold text-positive">Accepted {{ $jobSheet->accepted_at?->diffForHumans() }}</p>
                <p class="mt-1 text-sm text-muted">Only linked cases that were Complete were closed.</p>
            @else
                <p class="mt-3 text-sm text-muted">Cancelled {{ $jobSheet->cancelled_at?->diffForHumans() }}.</p>
                <p class="mt-1 text-sm text-danger">{{ $jobSheet->cancellation_reason }}</p>
            @endif
            @error('acceptance')<p class="mt-3 text-sm text-danger" role="alert">{{ $message }}</p>@enderror
        </div>
    </section>

    <div class="ops-record-layout mt-7">
        <div class="ops-workspace-surface">
            <section class="ops-workspace-block" aria-labelledby="linked-cases-heading">
                <div class="flex flex-wrap items-end justify-between gap-4">
                    <div>
                        <h2 id="linked-cases-heading" class="text-lg font-semibold text-ink">Linked Cases</h2>
                        <p class="mt-1 text-sm text-muted">Linking stores the previous case status and moves it to In Progress.</p>
                    </div>
                    <span class="ops-number text-sm font-semibold text-muted">{{ $jobSheet->activeCaseLinks->count() }} Linked</span>
                </div>

                @if ($jobSheet->status === \App\Domain\JobSheets\Enums\JobStatus::Active)
                    @can('linkCases', $jobSheet)
                        <form wire:submit="linkCase" class="mt-4 grid gap-2 sm:grid-cols-[1fr_auto]">
                            <div>
                                <label for="link-case" class="sr-only">Case To Link</label>
                                <x-select id="link-case" wire:model="selectedCaseId" :invalid="$errors->has('selectedCaseId')">
                                    <option value="">Select An Open Case For {{ \App\Support\UiText::title((string) $jobSheet->customer_name) }}</option>
                                    @foreach ($this->availableCases as $case)
                                        <option value="{{ $case->id }}">{{ \App\Support\UiText::recordNumber($case->case_number) }} · {{ \App\Support\UiText::title((string) $case->title) }} · {{ $case->status->label() }}</option>
                                    @endforeach
                                </x-select>
                                @error('selectedCaseId')<p class="mt-1 text-sm text-danger">{{ $message }}</p>@enderror
                            </div>
                            <x-button type="submit" wire:loading.attr="disabled" wire:target="linkCase" variant="secondary" :disabled="$this->availableCases->isEmpty()">
                                <span wire:loading.remove wire:target="linkCase">Link Case</span>
                                <span wire:loading wire:target="linkCase">Linking…</span>
                            </x-button>
                        </form>
                    @endcan
                @endif

                @if ($jobSheet->activeCaseLinks->isEmpty())
                    <x-empty-state class="mt-5" title="No cases linked" description="A linked case is required before acceptance can be requested." />
                @else
                    <div class="mt-5 divide-y divide-line border-y border-line">
                        @foreach ($jobSheet->activeCaseLinks as $link)
                            <div wire:key="link-{{ $link->public_id }}" x-data="{ confirming: false }" class="py-4">
                                <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                                    <div>
                                        <div class="flex flex-wrap items-center gap-2">
                                            <a href="{{ route('cases.show', $link->caseRecord) }}" wire:navigate class="ops-number font-mono text-sm font-semibold text-cobalt">{{ \App\Support\UiText::recordNumber($link->caseRecord->case_number) }}</a>
                                            <x-status :value="$link->caseRecord->status" :label="$link->caseRecord->status->label()" />
                                        </div>
                                        <p class="mt-2 text-sm font-medium text-ink">{{ $link->caseRecord->title }}</p>
                                        <p class="mt-1 text-xs text-muted">Previous state: {{ $link->previous_status->label() }} · linked {{ $link->linked_at->diffForHumans() }}</p>
                                    </div>
                                    @if ($jobSheet->status === \App\Domain\JobSheets\Enums\JobStatus::Active)
                                        @can('linkCases', $jobSheet)
                                            <x-button x-show="! confirming" x-on:click="confirming = true" variant="quiet" size="compact">Unlink</x-button>
                                        @endcan
                                    @endif
                                </div>
                                <div x-cloak x-show="confirming" class="mt-3 border-l-2 border-caution pl-4">
                                    <p class="text-sm text-ink">Unlinking restores <strong>{{ $link->previous_status->label() }}</strong> on this case.</p>
                                    <div class="mt-2 flex gap-2">
                                        <x-button wire:click="unlinkCase({{ $link->case_record_id }})" wire:loading.attr="disabled" wire:target="unlinkCase({{ $link->case_record_id }})" variant="secondary" size="compact">Confirm Unlink</x-button>
                                        <x-button x-on:click="confirming = false" variant="quiet" size="compact">Keep Linked</x-button>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
                @error('linkedCases')<p class="mt-3 text-sm text-danger" role="alert">{{ $message }}</p>@enderror
            </section>

            <section class="ops-workspace-block" aria-labelledby="work-logs-heading">
                <div class="flex items-end justify-between gap-4">
                    <div>
                        <h2 id="work-logs-heading" class="text-lg font-semibold text-ink">Work Logs</h2>
                        <p class="mt-1 text-sm text-muted">Completed timer sessions form the actual service duration.</p>
                    </div>
                    <span class="ops-number text-sm font-semibold text-ink">{{ $jobSheet->actual_minutes }} min actual</span>
                </div>

                @if ($jobSheet->timeLogs->isEmpty())
                    <x-empty-state class="mt-5" title="No work logged" description="Start the timer above when work begins." />
                @else
                    <div class="mt-5 divide-y divide-line border-y border-line md:hidden">
                        @foreach ($jobSheet->timeLogs as $log)
                            <article wire:key="mobile-log-{{ $log->public_id }}" class="py-4">
                                <div class="flex items-start justify-between gap-4">
                                    <p class="font-semibold text-ink">{{ $log->user->name }}</p>
                                    <p class="ops-number shrink-0 font-semibold text-ink">{{ $log->duration_minutes !== null ? $log->duration_minutes.' min' : 'Running' }}</p>
                                </div>
                                <p class="ops-number mt-1 text-xs text-muted">{{ $log->started_at->timezone(config('app.display_timezone'))->format('d M, H:i') }} → {{ $log->ended_at?->timezone(config('app.display_timezone'))->format('d M, H:i') ?? 'now' }}</p>
                                @if($log->remark)<p class="mt-2 text-sm leading-6 text-muted">{{ $log->remark }}</p>@endif
                            </article>
                        @endforeach
                    </div>
                    <div class="mt-5 hidden overflow-x-auto border-y border-line md:block">
                        <table class="w-full text-left text-sm">
                            <thead class="ops-table-head"><tr><th class="px-2 py-3">Engineer</th><th class="px-2 py-3">Started</th><th class="px-2 py-3">Ended</th><th class="px-2 py-3 text-right">Duration</th><th class="px-2 py-3">Note</th></tr></thead>
                            <tbody>
                                @foreach ($jobSheet->timeLogs as $log)
                                    <tr wire:key="log-{{ $log->public_id }}" class="ops-table-row">
                                        <td class="px-2 py-3 font-medium text-ink">{{ $log->user->name }}</td>
                                        <td class="ops-number px-2 py-3 text-muted">{{ $log->started_at->timezone(config('app.display_timezone'))->format('d M, H:i') }}</td>
                                        <td class="ops-number px-2 py-3 text-muted">{{ $log->ended_at?->timezone(config('app.display_timezone'))->format('d M, H:i') ?? 'Running' }}</td>
                                        <td class="ops-number px-2 py-3 text-right font-semibold text-ink">{{ $log->duration_minutes !== null ? $log->duration_minutes.' min' : '—' }}</td>
                                        <td class="max-w-xs px-2 py-3 text-muted">{{ $log->remark ?: '—' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>

            @if($jobSheet->transitions->isNotEmpty())
                <section class="ops-workspace-block" aria-labelledby="job-history-heading">
                    <div class="flex items-end justify-between gap-4">
                        <div>
                            <h2 id="job-history-heading" class="text-lg font-semibold text-ink">Lifecycle History</h2>
                            <p class="mt-1 text-sm text-muted">Status decisions recorded for this job sheet.</p>
                        </div>
                        <span class="ops-tab-count ops-number">{{ $jobSheet->transitions->count() }}</span>
                    </div>
                    <ol class="ops-history-list mt-5">
                        @foreach($jobSheet->transitions->sortByDesc('occurred_at') as $transition)
                            <li wire:key="transition-{{ $transition->public_id }}" class="ops-history-item">
                                <span class="ops-history-dot" aria-hidden="true"></span>
                                <div class="min-w-0 flex-1">
                                    <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1">
                                        <p class="text-sm font-semibold text-ink">{{ str($transition->event)->after('job.')->replace('.', ' ')->headline() }}</p>
                                        <time class="ops-number text-xs text-muted">{{ $transition->occurred_at->timezone(config('app.display_timezone'))->format('d M Y, H:i') }}</time>
                                    </div>
                                    <p class="mt-1 text-xs text-muted">
                                        {{ $transition->from_status ? $transition->from_status->label().' → ' : '' }}{{ $transition->to_status->label() }} · {{ $transition->actor?->name ?? 'System' }}
                                    </p>
                                    @if($transition->reason)<p class="mt-2 text-sm leading-6 text-muted">{{ $transition->reason }}</p>@endif
                                </div>
                            </li>
                        @endforeach
                    </ol>
                </section>
            @endif
        </div>

        <aside class="ops-record-inspector overflow-hidden lg:sticky lg:top-24 lg:self-start">
            @php($billing = $jobSheet->billingSummary())
            <section class="ops-inspector-section" aria-labelledby="billing-heading">
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <h2 id="billing-heading" class="text-lg font-semibold text-ink">Billing Minutes</h2>
                        <p class="mt-0.5 text-xs text-muted">Actual, adjusted and minimum service time.</p>
                    </div>
                    @if ($jobSheet->status === \App\Domain\JobSheets\Enums\JobStatus::Active)
                        @can('update', $jobSheet)
                            @unless($editingBilling)<x-button wire:click="beginEditingBilling" variant="secondary" size="compact">Edit Billing</x-button>@endunless
                        @endcan
                    @endif
                </div>
                <dl class="mt-4 divide-y divide-line border-y border-line text-sm">
                    <div class="flex justify-between gap-4 py-3"><dt class="text-muted">Actual Work</dt><dd class="ops-number font-semibold text-ink">{{ $billing->actualMinutes }} min</dd></div>
                    <div class="flex justify-between gap-4 py-3"><dt class="text-muted">Discount</dt><dd class="ops-number font-semibold text-danger">− {{ $billing->discountMinutes }} min</dd></div>
                    <div class="flex justify-between gap-4 py-3"><dt class="text-muted">After Discount</dt><dd class="ops-number font-semibold text-ink">{{ $billing->adjustedMinutes }} min</dd></div>
                    <div class="flex justify-between gap-4 py-3"><dt class="text-muted">{{ $jobSheet->service_type->label() }} Minimum</dt><dd class="ops-number font-semibold text-ink">{{ $billing->minimumMinutes }} min</dd></div>
                    <div class="flex justify-between gap-4 py-3 text-base"><dt class="font-semibold text-ink">Billable</dt><dd class="ops-number font-semibold text-ink">{{ $billing->billableMinutes }} min</dd></div>
                </dl>

                @if ($jobSheet->status === \App\Domain\JobSheets\Enums\JobStatus::Active)
                    @can('update', $jobSheet)
                        @if($editingBilling)
                            <form wire:submit="updateDiscount" class="mt-5 space-y-4">
                                <x-field label="Discount minutes" for="discount-minutes" hint="A reason is required for any non-zero discount." :error="$errors->first('discountMinutes')">
                                    <x-input id="discount-minutes" type="number" min="0" step="1" wire:model="discountMinutes" :invalid="$errors->has('discountMinutes')" />
                                </x-field>
                                <x-field label="Discount reason" for="discount-reason" :error="$errors->first('discountReason')">
                                    <x-textarea id="discount-reason" wire:model="discountReason" :invalid="$errors->has('discountReason')" class="min-h-24">{{ $discountReason }}</x-textarea>
                                </x-field>
                                <div class="flex flex-wrap gap-2">
                                    <x-button type="submit" wire:loading.attr="disabled" wire:target="updateDiscount">
                                        <span wire:loading.remove wire:target="updateDiscount">Save Billing</span>
                                        <span wire:loading wire:target="updateDiscount">Saving…</span>
                                    </x-button>
                                    <x-button type="button" wire:click="cancelEditingBilling" variant="quiet">Cancel</x-button>
                                </div>
                            </form>
                        @endif
                    @endcan
                @elseif ($jobSheet->discount_minutes > 0)
                    <p class="mt-4 text-sm text-muted"><span class="font-semibold text-ink">Reason:</span> {{ $jobSheet->discount_reason }}</p>
                @endif
            </section>

            <section class="ops-inspector-section" aria-labelledby="context-heading">
                <div class="flex items-center justify-between gap-3">
                    <h2 id="context-heading" class="text-lg font-semibold text-ink">Service Context</h2>
                    @can('update', $jobSheet)
                        @unless($editingDetails)<x-button wire:click="beginEditingDetails" variant="secondary" size="compact">Edit Details</x-button>@endunless
                    @endcan
                </div>

                @if($editingDetails)
                    <form wire:submit="saveDetails" class="mt-5 space-y-4" novalidate>
                        <x-field label="Service time" for="detail-service-at" :error="$errors->first('detailServiceAt')">
                            <x-input id="detail-service-at" type="datetime-local" wire:model="detailServiceAt" :invalid="$errors->has('detailServiceAt')" />
                        </x-field>
                        <x-field label="Service type" for="detail-service-type" required :error="$errors->first('detailServiceType')">
                            <x-select id="detail-service-type" wire:model="detailServiceType" :invalid="$errors->has('detailServiceType')">
                                @foreach(\App\Domain\JobSheets\Enums\ServiceType::cases() as $serviceTypeOption)
                                    <option value="{{ $serviceTypeOption->value }}">{{ $serviceTypeOption->label() }}</option>
                                @endforeach
                            </x-select>
                        </x-field>
                        @can('manageAssignments', \App\Models\JobSheet::class)
                            <x-field label="Owner" for="detail-engineer" required :error="$errors->first('detailEngineerId')">
                                <x-select id="detail-engineer" wire:model="detailEngineerId" :invalid="$errors->has('detailEngineerId')">
                                    @foreach($this->jobEngineers as $engineerOption)<option value="{{ $engineerOption->id }}">{{ \App\Support\UiText::title((string) $engineerOption->name) }} · {{ $engineerOption->role->label() }}</option>@endforeach
                                </x-select>
                            </x-field>
                        @else
                            <div><p class="text-sm font-semibold text-ink">Owner</p><p class="mt-1 text-sm text-muted">{{ $jobSheet->engineer?->name ?? 'Unassigned' }}</p></div>
                        @endcan
                        <x-field label="Contact / PIC" for="detail-job-contact" :error="$errors->first('detailContactId')">
                            <x-select id="detail-job-contact" wire:model="detailContactId" :invalid="$errors->has('detailContactId')">
                                <option value="">No Contact Selected</option>
                                @foreach($this->jobContacts as $contactOption)<option value="{{ $contactOption->id }}">{{ \App\Support\UiText::title((string) $contactOption->name) }}{{ $contactOption->is_default ? ' · Default' : '' }}</option>@endforeach
                            </x-select>
                        </x-field>
                        <x-field label="Work brief" for="detail-job-remarks" :error="$errors->first('detailRemarks')">
                            <x-textarea id="detail-job-remarks" wire:model="detailRemarks" rows="4" :invalid="$errors->has('detailRemarks')">{{ $detailRemarks }}</x-textarea>
                        </x-field>
                        @error('details')<p class="text-sm text-danger" role="alert">{{ $message }}</p>@enderror
                        <div class="flex flex-wrap gap-2">
                            <x-button type="submit" wire:loading.attr="disabled" wire:target="saveDetails">Save Details</x-button>
                            <x-button type="button" wire:click="cancelEditingDetails" variant="quiet">Cancel</x-button>
                        </div>
                    </form>
                @else
                    <dl class="ops-detail-list mt-4">
                        <div><dt>Service Time</dt><dd>{{ $jobSheet->service_at?->timezone(config('app.display_timezone'))->format('d M Y, H:i') ?? 'Not scheduled' }}</dd></div>
                        <div><dt>Service Address</dt><dd class="whitespace-pre-line">{{ $jobSheet->address ?: 'Not provided' }}</dd></div>
                        <div><dt>Contact Details</dt><dd>{{ $jobSheet->contact_name ?: 'No contact selected' }}<br>{{ $jobSheet->email ?: 'No email' }}<br>{{ $jobSheet->phone ?: 'No phone' }}</dd></div>
                        @if ($jobSheet->remarks)<div><dt>Work Brief</dt><dd class="whitespace-pre-line">{{ $jobSheet->remarks }}</dd></div>@endif
                    </dl>
                @endif
            </section>

            @can('cancel', $jobSheet)
                <section class="ops-inspector-section" aria-labelledby="cancel-heading">
                    <h2 id="cancel-heading" class="text-sm font-semibold text-danger">Cancel Job Sheet</h2>
                    <p class="mt-2 text-sm text-muted">Available only after every case is unlinked and every timer is stopped.</p>
                    @if ($confirmingCancellation)
                        <div class="mt-4 space-y-3">
                            <x-field label="Cancellation reason" for="cancellation-reason" required :error="$errors->first('cancellationReason')">
                                <x-textarea id="cancellation-reason" wire:model="cancellationReason" :invalid="$errors->has('cancellationReason')">{{ $cancellationReason }}</x-textarea>
                            </x-field>
                            <div class="flex flex-wrap gap-2">
                                <x-button wire:click="cancelJob" wire:loading.attr="disabled" wire:target="cancelJob" variant="danger">
                                    <span wire:loading.remove wire:target="cancelJob">Confirm Cancellation</span>
                                    <span wire:loading wire:target="cancelJob">Cancelling…</span>
                                </x-button>
                                <x-button wire:click="$set('confirmingCancellation', false)" variant="quiet">Keep Job</x-button>
                            </div>
                        </div>
                    @else
                        <x-button class="mt-4" wire:click="$set('confirmingCancellation', true)" variant="quiet">Review Cancellation</x-button>
                    @endif
                </section>
            @endcan

            @if($jobSheet->status->isTerminal())
                @can('delete', $jobSheet)
                    <section class="ops-inspector-section" aria-labelledby="archive-job-heading">
                        <h2 id="archive-job-heading" class="text-sm font-semibold text-danger">Archive Job Sheet</h2>
                        <p class="mt-2 text-sm text-muted">Removes this terminal job from active lists. An admin can restore it later.</p>
                        @if($confirmingArchive)
                            <div class="ops-destructive-review mt-4" role="alert">
                                <p class="font-semibold">Archive {{ \App\Support\UiText::recordNumber($jobSheet->job_number) }}?</p>
                                <div class="mt-3 flex flex-wrap gap-2">
                                    <x-button wire:click="archiveJob" wire:loading.attr="disabled" wire:target="archiveJob" variant="danger">Confirm Archive</x-button>
                                    <x-button wire:click="$set('confirmingArchive', false)" variant="quiet">Keep Job</x-button>
                                </div>
                            </div>
                        @else
                            <x-button class="mt-4" wire:click="$set('confirmingArchive', true)" variant="quiet">Review Archive</x-button>
                        @endif
                        @error('archive')<p class="mt-3 text-sm text-danger" role="alert">{{ $message }}</p>@enderror
                    </section>
                @endcan
            @endif
        </aside>
    </div>
</div>
