@props([
    'action' => '#',
    'method' => 'GET',
    'maxWidth' => 'max-w-7xl',
])

<div class="{{ $maxWidth }} mx-auto mt-4 sm:px-6 lg:px-8 mb-4">
    <div class="nexus-filter-surface print:hidden" id="filters" data-filter-panel @if (! request()->filled('filter')) hidden @endif>
        <div>
            <form method="{{ $method }}" action="{{ $action }}">
                @if ($method !== 'GET')
                    @csrf
                    @method($method)
                @endif

                {{ $slot }}

                <x-submit-button :clear-url="$method === 'GET' ? request()->fullUrlWithoutQuery(['filter', 'page']) : null" />
            </form>
        </div>
    </div>
</div>
