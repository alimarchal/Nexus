<x-app-layout>
    @push('header')
        <link rel="stylesheet" href="{{ url('jsandcss/daterangepicker.min.css') }}">
        <script src="{{ url('jsandcss/moment.min.js') }}"></script>
        <script src="{{ url('jsandcss/knockout-3.5.1.js') }}" defer></script>
        <script src="{{ url('jsandcss/daterangepicker.min.js') }}" defer></script>
    @endpush

    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight inline-block">
            Reports
        </h2>

        <div class="flex justify-center items-center float-right">
            <a href="{{ route('dashboard') }}" class="nexus-toolbar-action" aria-label="Back to dashboard" title="Back to dashboard">
                <svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"
                    stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                </svg>
            </a>

        </div>
    </x-slot>

    @php
        $aksicItems = collect(\App\Support\AksicReports::menuCategoriesFor(auth()->user()))->flatMap(fn (array $category) => $category['items'])->values()->all();
        $categories = $aksicItems === [] ? [] : [[
            'key' => 'aksic', 'name' => 'AKSIC', 'blurb' => 'Mark-up quota, rules, repayments & claims.', 'color' => '#5856d6', 'icon' => 'chart',
            'items' => $aksicItems,
        ]];
    @endphp

    <x-menu-page-head />
    <x-menu-apple page="reports" title="Reports" noun="report" :categories="$categories" mode="recent" />
</x-app-layout>
