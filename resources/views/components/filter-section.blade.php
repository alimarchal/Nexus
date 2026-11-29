@props([
    'action' => '#',
    'method' => 'GET',
    'maxWidth' => 'max-w-7xl',
])

<div class="{{ $maxWidth }} mx-auto mt-4 sm:px-6 lg:px-8 mb-4">
    <div class="nexus-module-card bg-white dark:bg-gray-800" id="filters" @if (! request()->filled('filter')) hidden @endif>
        <div class="p-6">
            <form method="{{ $method }}" action="{{ $action }}">
                @if ($method !== 'GET')
                    @csrf
                    @method($method)
                @endif

                {{ $slot }}

                @if ($method === 'GET')
                    <div class="mt-4 flex flex-wrap gap-2">
                        <button type="submit" class="nexus-toolbar-action nexus-toolbar-primary">Apply Filters</button>
                        <a href="{{ request()->fullUrlWithoutQuery(['filter', 'page']) }}" class="nexus-toolbar-action px-4 text-sm font-medium">Clear Filters</a>
                    </div>
                @else
                    <x-submit-button />
                @endif
            </form>
        </div>
    </div>
</div>

@push('modals')
    <script>
        (() => {
            const panel = document.getElementById('filters');
            const button = document.getElementById('toggle');

            if (!panel || !button) {
                return;
            }

            const setOpen = (open) => {
                panel.hidden = !open;
                button.setAttribute('aria-expanded', String(open));
            };

            setOpen(!panel.hidden);
            button.addEventListener('click', () => setOpen(panel.hidden));

            panel.addEventListener('keydown', (event) => {
                if (event.key === 'Escape' && !event.defaultPrevented) {
                    setOpen(false);
                    button.focus();
                }
            });
        })();
    </script>
@endpush
