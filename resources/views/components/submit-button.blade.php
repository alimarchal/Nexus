@props(['clearUrl' => request()->fullUrlWithoutQuery(['filter', 'page'])])

<div class="mt-4 flex flex-wrap gap-2">
    <button type="submit" class="nexus-toolbar-action nexus-toolbar-primary">Apply Filters</button>
    @if ($clearUrl)
        <a href="{{ $clearUrl }}" class="nexus-toolbar-action px-4 text-sm font-medium">Clear Filters</a>
    @endif
</div>
