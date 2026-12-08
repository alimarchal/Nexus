<x-app-layout>

    @push('header')
        <link rel="stylesheet" href="{{ url('jsandcss/daterangepicker.min.css') }}">
        <script src="{{ url('jsandcss/moment.min.js') }}"></script>
        <script src="{{ url('jsandcss/knockout-3.5.1.js') }}" defer></script>
        <script src="{{ url('jsandcss/daterangepicker.min.js') }}" defer></script>
    @endpush


    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight inline-block">
            Settings
        </h2>

        <div class="flex justify-center items-center float-right">
            {{-- <button id="toggle"
                class="inline-flex items-center ml-2 px-4 py-2 bg-blue-950 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bbg-green-950 focus:bg-green-800 active:bg-green-800 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 transition ease-in-out duration-150">
                <svg class="w-4 h-4 mr-2" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"
                    stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                </svg>
                Search
            </button>
            <a href="{{ route('settings.branchsetting') }}"
                class="inline-flex items-center ml-2 px-4 py-2 bg-blue-950 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-green-950 focus:bg-green-800 active:bg-green-800 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 transition ease-in-out duration-150">
                <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                </svg>
                <span class="hidden md:inline-block">Add Target</span>
            </a> --}}
            <a href="{{ route('dashboard') }}" class="nexus-toolbar-action" aria-label="Back to dashboard" title="Back to dashboard">
                <!-- Arrow Left Icon SVG -->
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
            <div class="grid grid-cols-12 gap-6">
                <!-- User Module Card -->
                @can('view users')
                    <a href="settings/user-module"
                        class="nexus-module-card col-span-12 sm:col-span-6 lg:col-span-4 bg-white block">
                        <div class="p-5 flex justify-between">
                            <div>
                                <div class="text-3xl font-bold leading-8">User</div>
                                <div class="mt-1 text-base font-extrabold text-black">Module</div>
                            </div>
                            <img src="{{ url('icons-images/user1.png') }}" alt="Users" class="h-16 w-16">
                        </div>
                    </a>
                @endcan

                <!-- Branch Module Card -->
                @can('view branches')
                    <a href="{{ route('settings.branchsetting') }}"
                        class="nexus-module-card col-span-12 sm:col-span-6 lg:col-span-4 bg-white block">
                        <div class="p-5 flex justify-between">
                            <div>
                                <div class="text-3xl font-bold leading-8">Branch</div>
                                <div class="mt-1 text-base font-extrabold text-black">Module</div>
                            </div>
                            <img src="{{ url('icons-images/bankmodule.png') }}" alt="Branches" class="h-16 w-16">
                        </div>
                    </a>
                @endcan
                @can('view users')
                    <a href="{{ url('settings/user-module/managers') }}"
                        class="nexus-module-card col-span-12 sm:col-span-6 lg:col-span-4 bg-white block">

                        <div class="p-5 flex justify-between">
                            <div>
                                <div class="text-3xl font-bold leading-8">{{ \App\Models\Manager::count() }}</div>
                                <div class="mt-1 text-base font-extrabold text-black">Managers</div>
                            </div>
                            <img src="{{ url('icons-images/user.png') }}" alt="Users" class="h-16 w-16">
                        </div>
                    </a>
                @endcan
                @can('view branches')
                    <a href="{{ route('branch-targets.index') }}"
                        class="nexus-module-card col-span-12 sm:col-span-6 lg:col-span-4 bg-white block">
                        <div class="p-5 flex justify-between">
                            <div>
                                <div class="text-3xl font-bold leading-8">{{ \App\Models\BranchTarget::count() }}</div>
                                <div class="mt-1 text-base font-extrabold text-black">Target</div>
                            </div>
                            <img src="{{ url('icons-images/branchtarget.png') }}" alt="Branches" class="h-16 w-16">
                        </div>
                    </a>
                @endcan
                @can('view categories')
                    <a href="{{ route('categories.index') }}"
                        class="nexus-module-card col-span-12 sm:col-span-6 lg:col-span-4 bg-white block">
                        <div class="p-5 flex justify-between">
                            <div>
                                <div class="text-3xl font-bold leading-8">{{ \App\Models\Category::count() }}</div>
                                <div class="mt-1 text-base font-extrabold text-black">Category</div>
                            </div>
                            <img src="{{ url('icons-images/classification.png') }}" alt="Branches" class="h-16 w-16">
                        </div>
                    </a>
                @endcan

                <!-- File Categories Module Card (Bank FMS) -->
                @can('view file categories')
                    <a href="{{ route('file-categories.index') }}"
                        class="nexus-module-card col-span-12 sm:col-span-6 lg:col-span-4 bg-white block">
                        <div class="p-5 flex justify-between">
                            <div>
                                <div class="text-3xl font-bold leading-8">{{ \App\Models\FileCategory::count() }}</div>
                                <div class="mt-1 text-base font-extrabold text-black">File Categories</div>
                            </div>
                            <img src="{{ url('icons-images/manual.png') }}" alt="File Categories" class="h-16 w-16">
                        </div>
                    </a>
                @endcan

                @can('manage account opening core banking settings')
                    <a href="{{ route('settings.core-banking.show') }}"
                        class="nexus-module-card col-span-12 sm:col-span-6 lg:col-span-4 bg-white block">
                        <div class="p-5 flex justify-between">
                            <div>
                                <div class="text-3xl font-bold leading-8">Core banking</div>
                                <div class="mt-1 text-base font-extrabold text-black">API &amp; endpoints</div>
                            </div>
                            <img src="{{ url('icons-images/bankmodule.png') }}" alt="Core banking" class="h-16 w-16">
                        </div>
                    </a>
                @endcan
                @can('manage account opening workflows')
                    <a href="{{ route('settings.account-opening-forms.show') }}"
                        class="nexus-module-card col-span-12 sm:col-span-6 lg:col-span-4 bg-white block" data-forms-card>
                        <div class="p-5 flex justify-between">
                            <div>
                                <div class="text-3xl font-bold leading-8">Account opening forms</div>
                                <div class="mt-1 text-base font-extrabold text-black">New &amp; old form on / off</div>
                            </div>
                            <img src="{{ url('icons-images/manual.png') }}" alt="Account opening forms" class="h-16 w-16">
                        </div>
                    </a>
                    <a href="{{ route('settings.workflows.index') }}"
                        class="nexus-module-card col-span-12 sm:col-span-6 lg:col-span-4 bg-white block">
                        <div class="p-5 flex justify-between">
                            <div>
                                <div class="text-3xl font-bold leading-8">Workflows</div>
                                <div class="mt-1 text-base font-extrabold text-black">Account opening route</div>
                            </div>
                            <img src="{{ url('icons-images/manual.png') }}" alt="Workflows" class="h-16 w-16">
                        </div>
                    </a>
                @endcan
                @can('manage account opening risk categories')
                    <a href="{{ route('settings.risk-categories.index') }}"
                        class="nexus-module-card col-span-12 sm:col-span-6 lg:col-span-4 bg-white block">
                        <div class="p-5 flex justify-between">
                            <div>
                                <div class="text-3xl font-bold leading-8">Risk categories</div>
                                <div class="mt-1 text-base font-extrabold text-black">Low, medium, high &amp; SBP</div>
                            </div>
                            <img src="{{ url('icons-images/audits.png') }}" alt="Risk categories" class="h-16 w-16">
                        </div>
                    </a>
                @endcan
                @can('manage designations')
                    <a href="{{ route('settings.designations.index') }}"
                        class="nexus-module-card col-span-12 sm:col-span-6 lg:col-span-4 bg-white block">
                        <div class="p-5 flex justify-between">
                            <div>
                                <div class="text-3xl font-bold leading-8">Designations</div>
                                <div class="mt-1 text-base font-extrabold text-black">Job titles on the audit trail</div>
                            </div>
                            <img src="{{ url('icons-images/user.png') }}" alt="Designations" class="h-16 w-16">
                        </div>
                    </a>
                @endcan
                @can('export database backups')
                    <a href="{{ route('settings.database.index') }}"
                        class="nexus-module-card col-span-12 sm:col-span-6 lg:col-span-4 bg-white block">
                        <div class="p-5 flex justify-between">
                            <div>
                                <div class="text-3xl font-bold leading-8">Database</div>
                                <div class="mt-1 text-base font-extrabold text-black">Export &amp; migrate</div>
                            </div>
                            <img src="{{ url('icons-images/stat-report.png') }}" alt="Database export" class="h-16 w-16">
                        </div>
                    </a>
                @endcan

            </div>
        </div>
    </div>

    {{-- <a href="settings.branchsetting"
        class="transform hover:scale-110 transition duration-300 shadow-xl rounded-lg col-span-12 sm:col-span-6 xl:col-span-3 intro-y bg-white block">
        <div class="p-5 flex justify-between">
            <div>
                <div class="text-3xl font-bold leading-8">35</div>
                <div class="mt-1 text-base font-extrabold text-black">Courses</div>
            </div>
            <img src="https://mc.imste.com/icons-images/course.png" alt="Courses" class="h-16 w-16">
        </div>
    </a>
    <a href="https://mc.imste.com/certificateCategory"
        class="transform hover:scale-110 transition duration-300 shadow-xl rounded-lg col-span-12 sm:col-span-6 xl:col-span-3 intro-y bg-white block">
        <div class="p-5 flex justify-between">
            <div>
                <div class="text-3xl font-bold leading-8">Certificate</div>
                <div class="mt-1 text-base font-extrabold text-black">Category</div>
            </div>
            <img src="https://mc.imste.com/icons-images/certificate.png" alt="Certificates Category" class="h-16 w-16">
        </div>
    </a>
    <a href="https://mc.imste.com/instituteClass"
        class="transform hover:scale-110 transition duration-300 shadow-xl rounded-lg col-span-12 sm:col-span-6 xl:col-span-3 intro-y bg-white block">
        <div class="p-5 flex justify-between">
            <div>
                <div class="text-3xl font-bold leading-8">Class</div>
                <div class="mt-1 text-base font-extrabold text-black">Rooms</div>
            </div>
            <img src="https://mc.imste.com/icons-images/classrooms.png" alt="Class Rooms" class="h-16 w-16">
        </div>
    </a>
    <a href="https://mc.imste.com/account-category"
        class="transform hover:scale-110 transition duration-300 shadow-xl rounded-lg col-span-12 sm:col-span-6 xl:col-span-3 intro-y bg-white block">
        <div class="p-5 flex justify-between">
            <div>
                <div class="text-3xl font-bold leading-8">Account</div>
                <div class="mt-1 text-base font-extrabold text-black">Categories</div>
            </div>
            <img src="https://mc.imste.com/icons-images/accounting.png" alt="Account Category" class="h-16 w-16">
        </div>
    </a>
    <a href="https://mc.imste.com/transactions"
        class="transform hover:scale-110 transition duration-300 shadow-xl rounded-lg col-span-12 sm:col-span-6 xl:col-span-3 intro-y bg-white block">
        <div class="p-5 flex justify-between">
            <div>
                <div class="text-3xl font-bold leading-8">MC</div>
                <div class="mt-1 text-base font-extrabold text-black">Transactions</div>
            </div>
            <img src="https://mc.imste.com/icons-images/transaction.png" alt="Transactions" class="h-16 w-16">
        </div>
    </a>
    <a href="https://mc.imste.com/bank-deposit"
        class="transform hover:scale-110 transition duration-300 shadow-xl rounded-lg col-span-12 sm:col-span-6 xl:col-span-3 intro-y bg-white block">
        <div class="p-5 flex justify-between">
            <div>
                <div class="text-3xl font-bold leading-8">Bank</div>
                <div class="mt-1 text-base font-extrabold text-black">Deposits</div>
            </div>
            <img src="https://mc.imste.com/icons-images/bank-deposit.png" alt="Account" class="h-16 w-16">
        </div>
    </a> --}}
    </div>
    </div>
    </div>
</x-app-layout>
