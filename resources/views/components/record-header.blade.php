@props([
    'backHref',
    'backLabel',
    'avatar',
    'identifier' => null,
    'title',
    'headingId' => null,
])

<header {{ $attributes->class(['ops-record-hero']) }}>
    <a href="{{ $backHref }}" wire:navigate class="ops-record-back">
        <svg class="size-3.5" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m10 3-5 5 5 5"/></svg>
        {{ \App\Support\UiText::title((string) $backLabel) }}
    </a>

    <div class="ops-record-hero-row">
        <div class="ops-record-identity">
            <div class="ops-record-avatar" aria-hidden="true">{{ $avatar }}</div>
            <div class="min-w-0">
                @if($identifier || isset($badge))
                    <div class="ops-record-kicker">
                        @if($identifier)<span class="ops-record-identifier">{{ $identifier }}</span>@endif
                        @isset($badge){{ $badge }}@endisset
                    </div>
                @endif
                <h1 @if($headingId) id="{{ $headingId }}" @endif class="ops-record-title">{{ \App\Support\UiText::title((string) $title) }}</h1>
                @isset($meta)<div class="ops-record-meta">{{ $meta }}</div>@endisset
            </div>
        </div>

        @isset($actions)
            <div class="ops-record-actions">{{ $actions }}</div>
        @endisset
    </div>

    @isset($alert)
        <div class="mt-4">{{ $alert }}</div>
    @endisset
</header>
