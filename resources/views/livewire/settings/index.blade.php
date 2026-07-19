<div>
    <x-page-header title="Settings" description="Manage access, customer organisation, login security and the audit trail from one place." />

    <section class="ops-settings-hub mt-7 max-w-6xl" aria-labelledby="settings-hub-title">
        <header class="ops-settings-hub-head">
            <div>
                <p class="text-[0.68rem] font-semibold uppercase tracking-[0.13em] text-cobalt">Workspace controls</p>
                <h2 id="settings-hub-title" class="mt-1 text-lg font-semibold tracking-[-0.025em] text-ink">Administration Directory</h2>
                <p class="mt-1 max-w-xl text-[0.8rem] leading-5 text-muted">Choose an area to review its records and make changes.</p>
            </div>
            <div class="ops-settings-area-count" aria-label="{{ auth()->user()->isAdmin() ? 4 : 2 }} administration areas">
                <strong class="ops-number">{{ auth()->user()->isAdmin() ? 4 : 2 }}</strong>
                <span>Areas</span>
            </div>
        </header>

        <nav class="ops-settings-directory" aria-label="Settings areas">
            @if(auth()->user()->isAdmin())
                <a href="{{ Route::has('settings.users') ? route('settings.users') : '#' }}" class="ops-settings-link group" wire:navigate>
                    <span class="ops-settings-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="9" cy="8" r="3.25"/><path d="M3.75 19.5v-1.7A4.3 4.3 0 0 1 8.05 13.5h1.9a4.3 4.3 0 0 1 4.3 4.3v1.7M16 6.1a3.25 3.25 0 0 1 0 6.1M16.3 13.7a4.3 4.3 0 0 1 3.95 4.3v1.5"/>
                        </svg>
                    </span>
                    <span class="ops-settings-identity">
                        <span class="ops-settings-title">Users</span>
                        <span class="ops-settings-category">Access</span>
                    </span>
                    <span class="ops-settings-description">Manage accounts, fixed roles and active workspace access.</span>
                    <span class="ops-settings-metric">
                        <strong class="ops-number">{{ $activeUsers }}</strong>
                        <span>Active users</span>
                    </span>
                    <span class="ops-settings-arrow" aria-hidden="true">
                        <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m7 4 6 6-6 6"/></svg>
                    </span>
                </a>
            @endif

            @if(auth()->user()->isAdmin())
                <a href="{{ Route::has('settings.login-security') ? route('settings.login-security') : '#' }}" class="ops-settings-link group" wire:navigate>
                    <span class="ops-settings-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M12 3.5 19 6v5.3c0 4.3-2.7 7.5-7 9.2-4.3-1.7-7-4.9-7-9.2V6z"/><path d="M9.2 11.6V9.8a2.8 2.8 0 0 1 5.6 0v1.8M8.5 11.6h7v5h-7z"/>
                        </svg>
                    </span>
                    <span class="ops-settings-identity">
                        <span class="ops-settings-title">Login Security</span>
                        <span class="ops-settings-category">Protection</span>
                    </span>
                    <span class="ops-settings-description">Review failed sign-ins and control IP addresses blocked from authentication.</span>
                    <span class="ops-settings-metric">
                        <strong class="ops-number">{{ $activeLoginBlocks }}</strong>
                        <span>Blocked IPs</span>
                    </span>
                    <span class="ops-settings-arrow" aria-hidden="true">
                        <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m7 4 6 6-6 6"/></svg>
                    </span>
                </a>
            @endif

            <a href="{{ Route::has('settings.groups') ? route('settings.groups') : '#' }}" class="ops-settings-link group" wire:navigate>
                <span class="ops-settings-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
                        <rect x="3.5" y="4" width="7" height="6" rx="1.5"/><rect x="13.5" y="4" width="7" height="6" rx="1.5"/><rect x="8.5" y="14" width="7" height="6" rx="1.5"/><path d="M7 10v1.5h10V10M12 11.5V14"/>
                    </svg>
                </span>
                <span class="ops-settings-identity">
                    <span class="ops-settings-title">Customer Groups</span>
                    <span class="ops-settings-category">Organisation</span>
                </span>
                <span class="ops-settings-description">Organise related customers for faster browsing and reporting.</span>
                <span class="ops-settings-metric">
                    <strong class="ops-number">{{ $activeGroups }}</strong>
                    <span>Active groups</span>
                </span>
                <span class="ops-settings-arrow" aria-hidden="true">
                    <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m7 4 6 6-6 6"/></svg>
                </span>
            </a>

            <a href="{{ Route::has('settings.audit') ? route('settings.audit') : '#' }}" class="ops-settings-link group" wire:navigate>
                <span class="ops-settings-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M6 3.5h9l3 3V20.5H6z"/><path d="M15 3.5v3h3M9 10.5h6M9 14h6M9 17.5h3"/>
                    </svg>
                </span>
                <span class="ops-settings-identity">
                    <span class="ops-settings-title">Audit Log</span>
                    <span class="ops-settings-category">Accountability</span>
                </span>
                <span class="ops-settings-description">Review the append-only history of important workspace changes.</span>
                <span class="ops-settings-metric ops-settings-metric-time">
                    <strong>{{ $lastAuditAt ? Illuminate\Support\Carbon::parse($lastAuditAt)->diffForHumans() : 'No entries' }}</strong>
                    <span>Latest activity</span>
                </span>
                <span class="ops-settings-arrow" aria-hidden="true">
                    <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m7 4 6 6-6 6"/></svg>
                </span>
            </a>
        </nav>
    </section>
</div>
