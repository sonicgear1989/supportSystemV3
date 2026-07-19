@props(['invalid' => false])

@php
    $controlId = $attributes->get('id');
    $describedBy = $attributes->get('aria-describedby');
@endphp

<textarea {{ $attributes->except('aria-describedby')->class(['ops-field min-h-28 resize-y', 'border-danger' => $invalid]) }}
    @if($controlId) data-ops-control="{{ $controlId }}" @endif
    @if($describedBy) aria-describedby="{{ $describedBy }}" @endif
    @if($invalid) aria-invalid="true" @endif>{{ $slot }}</textarea>
