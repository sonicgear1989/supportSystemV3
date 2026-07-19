@php
    $pageName = $paginator->getPageName();
    $scrollIntoView = "(\$el.closest('.ops-content') || document.querySelector('.ops-content') || document.body).scrollIntoView({ behavior: 'smooth', block: 'start' })";
@endphp

@if ($paginator->hasPages())
    <nav class="ops-pagination" role="navigation" aria-label="Pagination Navigation">
        <p class="ops-pagination-summary">
            <span class="font-semibold text-ink">{{ $paginator->firstItem() }}–{{ $paginator->lastItem() }}</span>
            of {{ $paginator->total() }}
        </p>

        <div class="ops-pagination-track">
            @if ($paginator->onFirstPage())
                <span class="ops-pagination-item is-disabled" aria-disabled="true" aria-label="Previous page">
                    <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m12.5 4.5-5 5.5 5 5.5"/></svg>
                </span>
            @else
                <button type="button" class="ops-pagination-item" wire:click="previousPage('{{ $pageName }}')" x-on:click="{{ $scrollIntoView }}" wire:loading.attr="disabled" aria-label="Previous page">
                    <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m12.5 4.5-5 5.5 5 5.5"/></svg>
                </button>
            @endif

            @foreach ($elements as $element)
                @if (is_string($element))
                    <span class="ops-pagination-item is-gap" aria-hidden="true">{{ $element }}</span>
                @endif

                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        @if ($page === $paginator->currentPage())
                            <span class="ops-pagination-item is-current" aria-current="page" aria-label="Page {{ $page }}">{{ $page }}</span>
                        @else
                            <button
                                type="button"
                                class="ops-pagination-item"
                                wire:key="paginator-{{ $pageName }}-page-{{ $page }}"
                                wire:click="gotoPage({{ $page }}, '{{ $pageName }}')"
                                x-on:click="{{ $scrollIntoView }}"
                                wire:loading.attr="disabled"
                                aria-label="Go to page {{ $page }}"
                            >{{ $page }}</button>
                        @endif
                    @endforeach
                @endif
            @endforeach

            @if ($paginator->hasMorePages())
                <button type="button" class="ops-pagination-item" wire:click="nextPage('{{ $pageName }}')" x-on:click="{{ $scrollIntoView }}" wire:loading.attr="disabled" aria-label="Next page">
                    <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m7.5 4.5 5 5.5-5 5.5"/></svg>
                </button>
            @else
                <span class="ops-pagination-item is-disabled" aria-disabled="true" aria-label="Next page">
                    <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m7.5 4.5 5 5.5-5 5.5"/></svg>
                </span>
            @endif
        </div>
    </nav>
@endif
