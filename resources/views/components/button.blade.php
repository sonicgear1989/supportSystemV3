@props([
    'href' => null,
    'type' => 'button',
    'variant' => 'primary',
    'size' => 'default',
])

@php
    $classes = [
        'inline-flex min-h-10 items-center justify-center gap-2 whitespace-nowrap rounded-full border text-[0.82rem] font-semibold capitalize tracking-[-0.01em] transition duration-200 active:scale-[0.95] disabled:cursor-not-allowed disabled:opacity-50 max-sm:min-h-11',
        'px-4 py-2' => $size === 'default',
        'px-3 py-1.5' => $size === 'compact',
        'ops-button-primary text-white' => $variant === 'primary',
        'ops-button-secondary text-ink' => $variant === 'secondary',
        'border-transparent bg-transparent text-muted hover:bg-white/50 hover:text-ink' => $variant === 'quiet',
        'ops-button-danger text-white' => $variant === 'danger',
    ];
@endphp

@if($href)
    <a href="{{ $href }}" {{ $attributes->class($classes) }}>{{ $slot }}</a>
@else
    <button type="{{ $type }}" {{ $attributes->class($classes) }}>{{ $slot }}</button>
@endif
