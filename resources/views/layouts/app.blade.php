<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ config('app.name', 'Laravel') }}</title>

    <script src="{{ url('apexcharts/apexcharts.js') }}"></script>
    <link href="{{ url('select2/select2.min.css') }}" rel="stylesheet" />
    <link rel="stylesheet" href="{{ url('jsandcss/daterangepicker.min.css') }}">
    <script src="{{ url('jsandcss/moment.min.js') }}"></script>
    <script src="{{ url('jsandcss/knockout-3.5.1.js') }}" defer></script>
    <script src="{{ url('jsandcss/daterangepicker.min.js') }}" defer></script>
    @stack('header')

    <!-- Scripts -->
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <!-- Styles -->
    @livewireStyles
</head>

<body class="nexus-workspace antialiased">
    <x-banner />

    <div class="min-h-screen">
        @livewire('navigation-menu')

        <!-- Page Heading -->
        @if (isset($header))
        <header class="nexus-page-header print:hidden">
            <div class="max-w-7xl mx-auto py-5 px-4 sm:px-6 lg:px-8">
                {{ $header }}
            </div>
        </header>
        <script>
            {{-- The page header sticks under the menu bar: bars that stick below it need its height, which changes as its buttons wrap. --}}
            (() => {
                const header = document.querySelector('.nexus-page-header');
                const setHeight = () => document.documentElement.style.setProperty('--nexus-page-header-h', header.offsetHeight + 'px');
                setHeight();
                new ResizeObserver(setHeight).observe(header);
            })();
        </script>
        @endif

        <!-- Page Content -->
        <main>
            {{ $slot }}
        </main>
    </div>

    <script src="{{ url('select2/jquery-3.5.1.js') }}"></script>
    <script src="{{ url('select2/select2.min.js') }}" defer></script>
    <script>
        $('form').submit(function(){
            // If x-button does not render as a traditional submit button, target it directly by ID or class
            $('#submit-btn').attr('disabled', 'disabled');
        });
    </script>
    @stack('modals')

    {{-- Allow views to push inline scripts -- e.g. @push('scripts') -- so they are rendered here --}}
    @stack('scripts')

    @livewireScripts
</body>

</html>
