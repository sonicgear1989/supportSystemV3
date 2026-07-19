@props(['invalid' => false])

@php
    $controlId = $attributes->get('id');
    $describedBy = $attributes->get('aria-describedby');
@endphp

<input {{ $attributes->except('aria-describedby')->class(['ops-field', 'border-danger' => $invalid]) }}
    @if($controlId) data-ops-control="{{ $controlId }}" @endif
    @if($describedBy) aria-describedby="{{ $describedBy }}" @endif
    @if($invalid) aria-invalid="true" @endif>
