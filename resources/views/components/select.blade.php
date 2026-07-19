@props(['invalid' => false])

@php
    $controlId = $attributes->get('id');
    $describedBy = $attributes->get('aria-describedby');
@endphp

<select style="background-image:url(&quot;data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 20 20' fill='none' stroke='%2366717f' stroke-width='1.7'%3E%3Cpath d='m6 8 4 4 4-4'/%3E%3C/svg%3E&quot;)" {{ $attributes->except('aria-describedby')->class(['ops-field appearance-none bg-[length:1rem] bg-[right_0.75rem_center] bg-no-repeat pr-10', 'border-danger' => $invalid]) }}
    @if($controlId) data-ops-control="{{ $controlId }}" @endif
    @if($describedBy) aria-describedby="{{ $describedBy }}" @endif
    @if($invalid) aria-invalid="true" @endif>
    {{ $slot }}
</select>
