@props(['value', 'label' => null])

@php
    $normalized = strtoupper((string) ($value instanceof \BackedEnum ? $value->value : $value));
    $tone = match ($normalized) {
        'CL', 'CO', 'ACCEPTED', 'COMPLETE', 'CLOSED' => 'bg-[#eaf7ed] text-[#17772d] ring-[#b9dfc1]',
        'IP', 'AK', 'D', 'ACTIVE', 'IN_PROGRESS', 'ACKNOWLEDGED' => 'bg-[#eaf3ff] text-[#0066cc] ring-[#bdd8f7]',
        'PS', 'PC', 'PD', 'P', 'PENDING', 'PENDING_ACCEPTANCE' => 'bg-[#fff4e5] text-[#9a4d00] ring-[#efd1a6]',
        'CC', 'CANCELLED' => 'bg-[#fff0f1] text-[#b60012] ring-[#efbcc2]',
        default => 'bg-black/[0.045] text-muted ring-black/10',
    };
    $displayLabel = $label === null
        ? \App\Support\UiText::title(str($normalized)->lower()->replace('_', ' ')->toString())
        : \App\Support\UiText::title((string) $label);
@endphp

<span {{ $attributes->class(["inline-flex min-h-6 shrink-0 items-center whitespace-nowrap rounded-full px-2.5 py-0.5 text-[0.7rem] font-semibold tracking-[-0.005em] ring-1 ring-inset {$tone}"]) }}>
    {{ $displayLabel }}
</span>
