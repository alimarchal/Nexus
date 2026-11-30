@php
    $routeName = \App\Support\AksicReports::route($key);
    $query = request()->only('filter');
    $selectClass = 'block mt-1 w-full border-gray-300 rounded-md shadow-sm focus:border-indigo-500 focus:ring-indigo-500';
    $value = fn (string $field) => request()->input('filter.'.$field);
@endphp

<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="$definition['title']" :createRoute="null" createLabel="" :showSearch="true" :showRefresh="true" backRoute="reports.index">
            <a href="{{ route($routeName.'.export', ['format' => 'xlsx'] + $query) }}" class="nexus-toolbar-action print:hidden" aria-label="Export Excel" title="Export Excel">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3" /></svg>
            </a>
            <a href="{{ route($routeName.'.export', ['format' => 'pdf'] + $query) }}" class="nexus-toolbar-action print:hidden px-3 text-xs font-semibold" title="Download PDF">PDF</a>
            <x-urdu-help.button />
        </x-page-header>
    </x-slot>

    <x-aksic-help :page="$key" />

    @include('aksics._ui-style')
    @include('reports.aksic-markup._style')

    <style>
        .mk-applied { color: #1e3a8a; font-weight: 600; }
        .mk-card { background: #fff; border: 1px solid #e1e2e7; border-radius: 12px; padding: 16px; overflow-x: auto; }
        @media print {
            html, body { background: #fff !important; }
            .mk-page { max-width: none !important; padding: 0 !important; margin: 0 !important; }
            .mk-card { border: 0 !important; padding: 0 !important; overflow: visible !important; }
            table.mk-table { font-size: 8px !important; }
            table.mk-table th, table.mk-table td { padding: 2px 3px !important; }
        }
    </style>

    <x-filter-section :action="route($routeName)">
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <div>
                <x-label for="filter_as_on" value="Position as on" />
                <input type="date" id="filter_as_on" name="filter[as_on]" value="{{ $asOn->toDateString() }}" max="2100-12-31" class="{{ $selectClass }}">
            </div>
            @if (in_array('region', $allowedFilters, true))
                <div>
                    <x-label for="filter_region_id" value="Region" />
                    <select id="filter_region_id" name="filter[region_id]" class="{{ $selectClass }}">
                        <option value="">All regions</option>
                        @foreach ($regions as $region)
                            <option value="{{ $region->id }}" @selected((string) $value('region_id') === (string) $region->id)>{{ $region->name }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            @if (in_array('district', $allowedFilters, true))
                <div>
                    <x-label for="filter_district_id" value="District" />
                    <select id="filter_district_id" name="filter[district_id]" class="{{ $selectClass }}">
                        <option value="">All districts</option>
                        @foreach ($districts as $district)
                            <option value="{{ $district->id }}" @selected((string) $value('district_id') === (string) $district->id)>{{ $district->name }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            @if (in_array('branch', $allowedFilters, true))
                <div>
                    <x-label for="filter_branch_id" value="Branch" />
                    <select id="filter_branch_id" name="filter[branch_id]" class="{{ $selectClass }}">
                        <option value="">All branches</option>
                        @foreach ($branches as $branch)
                            <option value="{{ $branch->id }}" @selected((string) $value('branch_id') === (string) $branch->id)>{{ $branch->code }} &ndash; {{ $branch->name }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            @if (in_array('category', $allowedFilters, true))
                <div>
                    <x-label for="filter_category" value="Category" />
                    <select id="filter_category" name="filter[category]" class="{{ $selectClass }}">
                        <option value="">All categories</option>
                        @foreach (\App\Services\AksicMarkupReportService::CATEGORIES as $categoryKey => [$label])
                            <option value="{{ $categoryKey }}" @selected($value('category') === $categoryKey)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            @if (in_array('nature', $allowedFilters, true))
                <div>
                    <x-label for="filter_nature" value="Business" />
                    <select id="filter_nature" name="filter[nature]" class="{{ $selectClass }}">
                        <option value="">Fresh and existing</option>
                        @foreach ($natures as $natureKey => $label)
                            <option value="{{ $natureKey }}" @selected($value('nature') === $natureKey)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
        </div>
    </x-filter-section>

    <div class="mk-page mx-auto w-full max-w-none space-y-5 px-4 py-6 sm:px-6 lg:px-8">
        <div class="mk-card">
            @include('reports.aksic-markup._sections')
        </div>
    </div>
</x-app-layout>
