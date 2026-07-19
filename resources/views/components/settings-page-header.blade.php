@props(['title', 'description'])

<div class="ops-settings-page-head max-w-5xl">
    <a href="{{ route('settings.index') }}" class="ops-settings-back" wire:navigate>
        <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m10 3-5 5 5 5"/></svg>
        <span>Settings</span>
    </a>

    <header class="mt-3 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div class="min-w-0">
            <p class="text-xs font-semibold text-cobalt">Administration</p>
            <h1 class="mt-0.5 text-[1.65rem] font-semibold leading-tight tracking-[-0.04em] text-ink sm:text-[1.85rem]">{{ \App\Support\UiText::title((string) $title) }}</h1>
            <p class="mt-1 max-w-2xl text-[0.82rem] leading-5 text-muted">{{ $description }}</p>
        </div>
        @isset($actions)
            <div class="flex shrink-0 flex-wrap items-center gap-2">{{ $actions }}</div>
        @endisset
    </header>
</div>
