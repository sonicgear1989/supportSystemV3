@props([
    'id',
    'label',
    'model',
    'placeholder',
    'required' => false,
    'disabled' => false,
    'labelHidden' => false,
    'hint' => null,
    'error' => null,
])

@php
    $hintId = $hint ? $id.'-hint' : null;
    $errorId = $error ? $id.'-error' : null;
    $describedBy = collect([$hintId, $errorId])->filter()->implode(' ');
@endphp

<div {{ $attributes->only('class') }} data-ops-field="{{ $id }}">
    <label for="{{ $id }}" @class(['sr-only' => $labelHidden, 'mb-1.5 block text-[0.78rem] font-semibold text-[#4f4f55]' => ! $labelHidden])>
        {{ \App\Support\UiText::title((string) $label) }}
        @if($required)<span class="text-danger" aria-hidden="true">*</span><span class="sr-only"> (required)</span>@endif
    </label>

    <div
        x-data="{ open: false }"
        class="ops-combobox"
        :class="{ 'is-open': open }"
        @click.outside="open = false"
        @keydown.escape.stop="open = false; $refs.input?.focus()"
    >
        <div class="ops-combobox-control">
            <input
                id="{{ $id }}"
                x-ref="input"
                type="search"
                class="ops-field ops-combobox-input{{ $error ? ' border-danger' : '' }}"
                wire:model.live.debounce.200ms="{{ $model }}"
                role="combobox"
                aria-autocomplete="list"
                aria-controls="{{ $id }}-options"
                :aria-expanded="open"
                @focus="open = true"
                @input="open = true"
                @keydown.arrow-down.prevent="open = true; $nextTick(() => $refs.options?.querySelector('[role=option]')?.focus())"
                autocomplete="off"
                placeholder="{{ $placeholder }}"
                @if($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
                @if($error) aria-invalid="true" @endif
                @disabled($disabled)
            >
            <button
                type="button"
                class="ops-combobox-toggle"
                aria-label="Show {{ strtolower((string) $label) }} options"
                aria-controls="{{ $id }}-options"
                :aria-expanded="open"
                @click="open = !open; if (open) $nextTick(() => $refs.input?.focus())"
                @disabled($disabled)
            >
                <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="m6 8 4 4 4-4"/></svg>
            </button>
        </div>

        <div
            id="{{ $id }}-options"
            x-ref="options"
            x-cloak
            x-show="open"
            x-transition:enter="transition ease-out duration-150"
            x-transition:enter-start="opacity-0 -translate-y-1 scale-[0.99]"
            x-transition:enter-end="opacity-100 translate-y-0 scale-100"
            x-transition:leave="transition ease-in duration-100"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0 -translate-y-1"
            class="ops-combobox-options"
            role="listbox"
            wire:loading.class="is-loading"
            wire:loading.attr="aria-busy"
            wire:target="{{ $model }}"
        >
            {{ $options }}
        </div>
    </div>

    @if($hint)
        <p class="mt-1.5 text-xs leading-5 text-muted" id="{{ $hintId }}">{{ $hint }}</p>
    @endif
    @if($error)
        <p class="mt-1.5 text-xs leading-5 text-danger" id="{{ $errorId }}" role="alert">{{ $error }}</p>
    @endif
</div>
