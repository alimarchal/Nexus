@props(['panel' => 'filters', 'open' => false])

<button {{ $attributes->class('nexus-toolbar-action') }} type="button" data-filter-toggle
    aria-controls="{{ $panel }}" aria-expanded="{{ $open ? 'true' : 'false' }}" aria-label="Filters" title="Filters">
    <svg aria-hidden="true" class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round">
        <path d="M4 6h7m4 0h5M4 12h3m4 0h9M4 18h11m4 0h1M11 4v4m-4 2v4m8 2v4" />
    </svg>
</button>
