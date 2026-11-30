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

    <div class="py-6">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="grid grid-cols-12 mb-4 gap-6">

                <a href="{{ route('reports.aksic-rules-report') }}"
                    class="transform hover:scale-110 transition duration-300 shadow-xl rounded-lg col-span-12 sm:col-span-6 xl:col-span-4 intro-y bg-white block">
                    <div class="p-5 flex justify-between">
                        <div>
                            <div class="text-2xl font-bold leading-8">AKSIC</div>
                            <div class="mt-1 text-base font-extrabold text-black">Rules & Loans</div>
                        </div>
                        <img src="{{ url('icons-images/districts.png') }}" alt="AKSIC Report" class="h-16 w-16">
                    </div>
                </a>


                <a href="{{ route('reports.aksic-markup') }}"
                    class="transform hover:scale-110 transition duration-300 shadow-xl rounded-lg col-span-12 sm:col-span-6 xl:col-span-4 intro-y bg-white block">
                    <div class="p-5 flex justify-between">
                        <div>
                            <div class="text-2xl font-bold leading-8">AKSIC</div>
                            <div class="mt-1 text-base font-extrabold text-black">Mark-up Quota &amp; Utilisation</div>
                        </div>
                        <img src="{{ url('icons-images/districts.png') }}" alt="AKSIC Mark-up Report" class="h-16 w-16">
                    </div>
                </a>

                <!-- Add more cards for other reports as needed 




                <a href="{{ route('reports.deposit-advances-reports-branch') }}"
                    class="transform hover:scale-110 transition duration-300 shadow-xl rounded-lg col-span-12 sm:col-span-6 xl:col-span-4 intro-y bg-white block">
                    <div class="p-5 flex justify-between">
                        <div>
                            <div class="text-2xl font-bold leading-8">Deposit & Advances</div>
                            <div class="mt-1 text-base font-extrabold text-black">BranchWise</div>
                        </div>
                        <img src="{{ url('icons-images/deposit.png') }}" alt="Account" class="h-16 w-16">
                    </div>
                </a>
                <a href="{{ route('reports.deposit-advances-reports-region') }}"
                    class="transform hover:scale-110 transition duration-300 shadow-xl rounded-lg col-span-12 sm:col-span-6 xl:col-span-4 intro-y bg-white block">
                    <div class="p-5 flex justify-between">
                        <div>
                            <div class="text-2xl font-bold leading-8">Deposit & Advances</div>
                            <div class="mt-1 text-base font-extrabold text-black"> RegionWise</div>
                        </div>
                        <img src="{{ url('icons-images/regiondeposit.png') }}" alt="Account" class="h-16 w-16">
                    </div>
                </a>
                <a href="{{ route('reports.accounts-regionwise-reports') }}"
                    class="transform hover:scale-110 transition duration-300 shadow-xl rounded-lg col-span-12 sm:col-span-6 xl:col-span-4 intro-y bg-white block">
                    <div class="p-5 flex justify-between">
                        <div>
                            <div class="text-2xl font-bold leading-8">Accounts</div>
                            <div class="mt-1 text-base font-extrabold text-black">RegionWise</div>
                        </div>
                        <img src="{{ url('icons-images/accounts.png') }}" alt="Account" class="h-16 w-16">
                    </div>
                </a>
                <a href="{{ route('reports.accounts-branchwise-reports') }}"
                    class="transform hover:scale-110 transition duration-300 shadow-xl rounded-lg col-span-12 sm:col-span-6 xl:col-span-4 intro-y bg-white block">
                    <div class="p-5 flex justify-between">
                        <div>
                            <div class="text-2xl font-bold leading-8">Accounts</div>
                            <div class="mt-1 text-base font-extrabold text-black">BranchWise</div>
                        </div>
                        <img src="{{ url('icons-images/branchwise.png') }}" alt="Account" class="h-16 w-16">
                    </div>
                </a>

                -->

            </div>
        </div>
    </div>


</x-app-layout>
