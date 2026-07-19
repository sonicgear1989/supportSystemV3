<div>
    <x-settings-page-header title="Login Security" description="Review failed sign-ins and control IP addresses blocked from authentication." />

    <div class="mt-7 grid max-w-6xl items-start gap-5 xl:grid-cols-[minmax(0,1fr)_19rem]">
        <section class="ops-settings-audit" aria-labelledby="login-security-activity-title">
            <header class="ops-settings-audit-head">
                <div>
                    <p class="ops-settings-section-kicker">Authentication protection</p>
                    <h2 id="login-security-activity-title">IP activity</h2>
                    <p>{{ $alertAfter }} failures alert admins; {{ $blockAfter }} failures within {{ $attemptWindowMinutes }} minutes block sign-in for {{ $blockHours }} hours.</p>
                </div>
                <div class="flex items-center gap-3 text-right">
                    <span><strong class="ops-number block text-base font-semibold text-ink">{{ $recentFailures }}</strong><span class="block text-[0.66rem] text-muted">24h failures</span></span>
                    <span><strong class="ops-number block text-base font-semibold text-ink">{{ $activeBlocks }}</strong><span class="block text-[0.66rem] text-muted">Blocked now</span></span>
                </div>
            </header>

            <div class="grid gap-3 border-b border-line p-4 sm:grid-cols-[minmax(0,1fr)_12rem]">
                <label class="grid gap-1.5">
                    <span class="ops-settings-filter-label">Search IP or username</span>
                    <x-input type="search" wire:model.live.debounce.300ms="search" placeholder="203.0.113.25 or username" />
                </label>
                <label class="grid gap-1.5">
                    <span class="ops-settings-filter-label">State</span>
                    <x-select wire:model.live="status">
                        <option value="all">All Activity</option>
                        <option value="blocked">Blocked</option>
                        <option value="observing">Monitoring</option>
                        <option value="released">Released</option>
                        <option value="expired">Expired</option>
                    </x-select>
                </label>
            </div>

            <p wire:loading.delay wire:target="search,status" class="px-4 py-3 text-sm text-muted" role="status">Updating IP activity…</p>

            <div class="max-h-[42rem] overflow-y-auto overscroll-contain px-3">
                @forelse($states as $state)
                    @php
                        $isBlocked = $state->isBlocked();
                        $isReleased = $state->released_at !== null;
                        $isExpired = !$isReleased && $state->blocked_until !== null && !$isBlocked;
                        $windowActive = $state->window_started_at?->gt(now()->subMinutes($attemptWindowMinutes)) ?? false;
                        $windowFailures = $windowActive ? $state->failure_count : 0;
                    @endphp
                    <article class="border-b border-line py-4 last:border-b-0" wire:key="login-ip-state-{{ $state->id }}">
                        <div class="grid items-center gap-3 md:grid-cols-[minmax(11rem,1fr)_7.5rem_minmax(10rem,0.8fr)_auto]">
                            <div class="min-w-0">
                                <p class="ops-number truncate text-sm font-semibold text-ink">{{ $state->ip_address }}</p>
                                <p class="mt-1 truncate text-xs text-muted">{{ $state->latestAttempt?->attempted_username ?? 'Manually added' }} · {{ $state->latestAttempt?->created_at?->diffForHumans() ?? 'No failed attempts' }}</p>
                            </div>
                            <div>
                                <span class="inline-flex rounded-full border px-2.5 py-1 text-[0.68rem] font-semibold {{ $isBlocked ? 'border-red-200 bg-red-50 text-danger' : ($isReleased ? 'border-emerald-200 bg-emerald-50 text-emerald-700' : 'border-blue-200 bg-blue-50 text-cobalt-dark') }}">
                                    {{ $isBlocked ? 'Blocked' : ($isReleased ? 'Released' : ($isExpired ? 'Expired' : 'Monitoring')) }}
                                </span>
                                <p class="mt-1 text-[0.68rem] text-muted">{{ $windowFailures }} window failures</p>
                            </div>
                            <div class="min-w-0 text-xs text-muted">
                                @if($isBlocked)
                                    <p class="font-semibold text-ink">Until {{ $state->blocked_until->timezone(config('app.display_timezone'))->format('d M, h:i A') }}</p>
                                    <p class="mt-1 truncate">{{ ucfirst($state->block_source ?? 'automatic') }} · {{ $state->blocker?->name ?? 'System' }}</p>
                                @elseif($isReleased)
                                    <p class="font-semibold text-ink">Released {{ $state->released_at->diffForHumans() }}</p>
                                    <p class="mt-1 truncate">{{ $state->releaser?->name ?? 'System' }}</p>
                                @elseif($isExpired)
                                    <p class="font-semibold text-ink">Expired {{ $state->blocked_until->diffForHumans() }}</p>
                                    <p class="mt-1 truncate">{{ ucfirst($state->block_source ?? 'automatic') }}</p>
                                @else
                                    <p class="font-semibold text-ink">Below block threshold</p>
                                    <p class="mt-1">Window resets after {{ $attemptWindowMinutes }} minutes</p>
                                @endif
                            </div>
                            <div class="justify-self-start md:justify-self-end">
                                @if($isBlocked)
                                    <x-button type="button" variant="secondary" size="compact" wire:click="reviewRelease({{ $state->id }})">Release</x-button>
                                @else
                                    <span class="text-xs text-muted">No action</span>
                                @endif
                            </div>
                        </div>

                        @if($confirmingReleaseId === $state->id)
                            <div class="ops-destructive-review mt-4" role="region" aria-labelledby="release-ip-{{ $state->id }}">
                                <p id="release-ip-{{ $state->id }}" class="font-semibold">Release {{ $state->ip_address }} now?</p>
                                <p class="mt-1 text-sm">This IP can attempt to sign in immediately after release.</p>
                                <div class="mt-3 max-w-xl">
                                    <x-field label="Release note" for="release-reason-{{ $state->id }}" :error="$errors->first('releaseReason')">
                                        <x-input id="release-reason-{{ $state->id }}" wire:model="releaseReason" maxlength="500" placeholder="Optional reason" :invalid="$errors->has('releaseReason')" />
                                    </x-field>
                                </div>
                                <div class="mt-3 flex flex-wrap gap-2">
                                    <x-button type="button" wire:click="releaseIp" wire:loading.attr="disabled" wire:target="releaseIp">Confirm Release</x-button>
                                    <x-button type="button" wire:click="cancelRelease" variant="quiet">Keep Blocked</x-button>
                                </div>
                            </div>
                        @endif
                    </article>
                @empty
                    <x-empty-state title="No Login Activity Found" description="Failed sign-ins and manually blocked IP addresses will appear here." />
                @endforelse
            </div>

            @if($states->hasPages())<div class="ops-settings-pagination">{{ $states->links('components.pagination') }}</div>@endif
        </section>

        <aside class="ops-settings-audit" aria-labelledby="manual-block-title">
            <header class="ops-settings-audit-head">
                <div>
                    <p class="ops-settings-section-kicker">Admin control</p>
                    <h2 id="manual-block-title">Block an IP</h2>
                    <p>Manual blocks use the same {{ $blockHours }}-hour duration.</p>
                </div>
            </header>
            <form wire:submit="blockIp" class="space-y-5 p-5">
                <x-field label="IP address" for="manual-block-ip" :error="$errors->first('manualIp')" required>
                    <x-input id="manual-block-ip" wire:model="manualIp" autocomplete="off" placeholder="203.0.113.25" :invalid="$errors->has('manualIp')" />
                </x-field>
                <x-field label="Reason" for="manual-block-reason" :error="$errors->first('manualReason')" required>
                    <x-textarea id="manual-block-reason" wire:model="manualReason" rows="4" maxlength="500" placeholder="Why should this IP be blocked?" :invalid="$errors->has('manualReason')">{{ $manualReason }}</x-textarea>
                </x-field>
                <div class="border-t border-line pt-4">
                    <p class="mb-3 text-xs leading-5 text-muted">The address will be unable to authenticate until it expires or an Admin releases it.</p>
                    <x-button type="submit" variant="danger" wire:loading.attr="disabled" wire:target="blockIp" class="w-full">
                        <span wire:loading.remove wire:target="blockIp">Block for {{ $blockHours }} Hours</span>
                        <span wire:loading wire:target="blockIp">Applying Block…</span>
                    </x-button>
                </div>
            </form>
        </aside>
    </div>
</div>
