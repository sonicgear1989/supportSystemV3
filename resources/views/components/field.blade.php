@props(['label', 'for', 'hint' => null, 'required' => false, 'error' => null])

<div {{ $attributes->only('class')->merge([
    'data-ops-field' => $for,
    'data-ops-hint-id' => $hint ? $for.'-hint' : null,
    'data-ops-error-id' => $error ? $for.'-error' : null,
]) }}>
    <label for="{{ $for }}" class="mb-1.5 block text-[0.78rem] font-semibold text-[#4f4f55]">
        {{ \App\Support\UiText::title((string) $label) }}
        @if($required)<span class="text-danger" aria-hidden="true">*</span><span class="sr-only"> (required)</span>@endif
    </label>
    {{ $slot }}
    @if($hint)
        <p class="mt-1.5 text-xs leading-5 text-muted" id="{{ $for }}-hint">{{ $hint }}</p>
    @endif
    @if($error)
        <p class="mt-1.5 text-xs leading-5 text-danger" id="{{ $for }}-error" role="alert">{{ $error }}</p>
    @endif
</div>
