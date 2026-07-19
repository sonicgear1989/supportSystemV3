@props(['title', 'description' => null])

<header {{ $attributes->class(['flex flex-col gap-2 pb-2 sm:flex-row sm:items-center sm:justify-between']) }}>
    <div class="min-w-0">
        <h1 class="text-[1.65rem] font-semibold leading-tight tracking-[-0.04em] text-ink sm:text-[1.85rem]">{{ \App\Support\UiText::title((string) $title) }}</h1>
        @if($description)
            <p class="mt-1 max-w-2xl text-[0.82rem] leading-5 text-muted">{{ $description }}</p>
        @endif
    </div>
    @isset($actions)
        <div class="flex shrink-0 flex-wrap items-center gap-2">{{ $actions }}</div>
    @endisset
</header>
