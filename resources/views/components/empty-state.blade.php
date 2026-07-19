@props(['title', 'description' => null, 'compact' => false])

<div {{ $attributes->class([
    'border-y border-line/80 px-5 py-14 text-center' => ! $compact,
    'grid min-h-[5.5rem] grid-cols-[2.5rem_minmax(0,1fr)] grid-rows-2 content-center items-center gap-x-3 gap-y-0.5 border-t border-line/80 py-4 text-left' => $compact,
]) }}>
    <div @class([
        'grid size-10 place-items-center rounded-full border border-black/10 bg-white/70 text-muted shadow-sm',
        'mx-auto mb-4' => ! $compact,
        'col-start-1 row-span-2 row-start-1' => $compact,
    ]) aria-hidden="true">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" class="size-5"><path d="M5 7.5h14v9H5z"/><path d="M5 13h4l1.4 2h3.2L15 13h4"/></svg>
    </div>
    <h2 @class(['font-semibold tracking-[-0.015em] text-ink', 'col-start-2 row-start-1 self-end' => $compact])>{{ \App\Support\UiText::title((string) $title) }}</h2>
    @if($description)<p @class(['text-sm text-muted', 'mx-auto mt-1 max-w-md' => ! $compact, 'col-start-2 row-start-2 self-start' => $compact])>{{ $description }}</p>@endif
    @isset($actions)<div @class(['mt-5 flex gap-2', 'justify-center' => ! $compact, 'col-start-2 justify-start' => $compact])>{{ $actions }}</div>@endisset
</div>
