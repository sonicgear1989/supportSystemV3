@if(session('status') || session('success') || session('error'))
    @php
        $isError = session()->has('error');
        $message = session('error') ?? session('success') ?? session('status');
        $timeout = $isError ? 9000 : 5000;
    @endphp

    <div
        x-data="{ visible: true, dismissTimer: null }"
        x-init="dismissTimer = window.setTimeout(() => visible = false, {{ $timeout }})"
        x-cloak
        x-show="visible"
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0 translate-y-3 scale-[0.98]"
        x-transition:enter-end="opacity-100 translate-y-0 scale-100"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="opacity-100 translate-y-0 scale-100"
        x-transition:leave-end="opacity-0 translate-y-2 scale-[0.98]"
        @mouseenter="window.clearTimeout(dismissTimer)"
        @mouseleave="dismissTimer = window.setTimeout(() => visible = false, {{ $timeout }})"
        @keydown.escape.window="visible = false"
        role="{{ $isError ? 'alert' : 'status' }}"
        aria-live="{{ $isError ? 'assertive' : 'polite' }}"
        aria-atomic="true"
        @class(['ops-notification', 'is-error' => $isError, 'is-success' => ! $isError])
    >
        <span class="ops-notification-icon" aria-hidden="true">
            @if($isError)
                <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="10" cy="10" r="7.25"/><path d="M10 5.8v5.1M10 14.1h.01"/></svg>
            @else
                <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="10" cy="10" r="7.25"/><path d="m6.6 10.1 2.15 2.15 4.7-4.7"/></svg>
            @endif
        </span>
        <p class="min-w-0 flex-1 text-sm font-medium leading-5">{{ $message }}</p>
        <button type="button" class="ops-notification-dismiss" @click="window.clearTimeout(dismissTimer); visible = false" aria-label="Dismiss notification">
            <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="m6 6 8 8M14 6l-8 8"/></svg>
        </button>
    </div>
@endif
