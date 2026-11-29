<x-app-layout>
    @push('header')
        <link rel="stylesheet" href="{{ url('jsandcss/daterangepicker.min.css') }}">
        <script src="{{ url('jsandcss/moment.min.js') }}"></script>
        <script src="{{ url('jsandcss/knockout-3.5.1.js') }}" defer></script>
        <script src="{{ url('jsandcss/daterangepicker.min.js') }}" defer></script>
    @endpush

    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight inline-block">
            Product
        </h2>

        <div class="flex justify-center items-center float-right">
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
            <div class="grid grid-cols-12 mb-4 gap-6">

                @canany(['view aksics', 'view aksic claims', 'view file management systems', 'view account openings'])
                @else
                    <div class="col-span-12 rounded-lg bg-white p-8 text-center text-gray-600 shadow-xl" id="no-modules">
                        No module has been enabled for your role yet. Ask the administrator to grant access from Settings &rarr; Roles.
                    </div>
                @endcanany

                @can('view aksics')
                    <a href="{{ route('aksic.index') }}"
                        class="nexus-module-card col-span-12 sm:col-span-6 lg:col-span-4 bg-white block">
                        <div class="p-5 flex justify-between">
                            <div>
                                <div class="text-3xl font-bold leading-8">{{ $aksicCount }}</div>
                                <div class="mt-1 text-base font-extrabold text-black">AKSIC</div>
                            </div>
                            <img src="{{ url('icons-images/logo (1).png') }}" alt="AKSIC" class="h-16 w-16">
                        </div>
                    </a>
                @endcan

                @can('view aksic claims')
                    <a href="{{ route('aksic-claims.index') }}"
                        class="nexus-module-card col-span-12 sm:col-span-6 lg:col-span-4 bg-white block">
                        <div class="p-5 flex justify-between">
                            <div>
                                <div class="text-3xl font-bold leading-8">{{ $aksicClaimCount }}</div>
                                <div class="mt-1 text-base font-extrabold text-black">AKSIC Claims</div>
                            </div>
                            <img src="{{ url('icons-images/logo (1).png') }}" alt="AKSIC Claims" class="h-16 w-16">
                        </div>
                    </a>
                @endcan

                <!-- File Management System Card (scanned documents - branch/region/division/head-office) -->
                @can('view file management systems')
                    <a href="{{ route('file-management-systems.index') }}"
                        class="nexus-module-card col-span-12 sm:col-span-6 lg:col-span-4 bg-white block">
                        <div class="p-5 flex justify-between">
                            <div>
                                <div class="text-3xl font-bold leading-8">{{ $fileManagementSystemCount }}</div>
                                <div class="mt-1 text-base font-extrabold text-black">File Management</div>
                            </div>
                            <img src="{{ url('icons-images/dispatch.png') }}" alt="File Management" class="h-16 w-16">
                        </div>
                    </a>
                @endcan


                <!-- Account Opening (AOF) Card - BAJK Account Opening Form wizard -->
                @can('view account openings')
                    <a href="{{ route('account-openings.index') }}"
                        class="nexus-module-card col-span-12 sm:col-span-6 lg:col-span-4 bg-white block">
                        <div class="p-5 flex justify-between">
                            <div>
                                <div class="text-3xl font-bold leading-8">{{ $accountOpeningCount }}</div>
                                <div class="mt-1 text-base font-extrabold text-black">Account Opening (AOF)</div>
                                <div class="mt-1 text-xs font-medium text-gray-500">Individual / Joint / Sole Proprietor &amp; Entity forms</div>
                            </div>
                            <img src="{{ url('icons-images/logo (1).png') }}" alt="Account Opening" class="h-16 w-16">
                        </div>
                    </a>
                @endcan


                <!-- Add more cards for other resources as needed



                <a href="{{ route('complaints.index') }}"
                    class="nexus-module-card col-span-12 sm:col-span-6 lg:col-span-4 bg-white block">
                    <div class="p-5 flex justify-between">
                        <div>
                            <div class="text-3xl font-bold leading-8">{{ \App\Models\Complaint::count() }}</div>
                            <div class="mt-1 text-base font-extrabold text-black">Complaints</div>
                        </div>
                        <img src="{{ url('icons-images/complaint.png') }}" alt="Account" class="h-16 w-16">
                    </div>
                </a>


               
                <a href="{{ route('aksic-applications.index') }}"
                    class="nexus-module-card col-span-12 sm:col-span-6 lg:col-span-4 bg-white block">
                    <div class="p-5 flex justify-between">
                        <div>
                            <div class="text-3xl font-bold leading-8">{{ \App\Models\AksicApplication::count() }}</div>
                            <div class="mt-1 text-base font-extrabold text-black">AKSIC Applications 2025</div>
                        </div>
                        <img src="{{ url('icons-images/logo (1).png') }}" alt="Audit" class="h-16 w-16">
                    </div>
                </a>
                 -->




                <!-- hide it 
                <a href="{{ route('aksic-rules.index') }}"
                    class="nexus-module-card col-span-12 sm:col-span-6 lg:col-span-4 bg-white block">
                    <div class="p-5 flex justify-between">
                        <div>
                            <div class="text-3xl font-bold leading-8">{{ \App\Models\AksicRule::count() }}</div>
                            <div class="mt-1 text-base font-extrabold text-black">AKSIC Rules</div>
                        </div>
                        <img src="{{ url('icons-images/districts.png') }}" alt="AKSIC Rules" class="h-16 w-16">
                    </div>
                </a>

               

                 

                <a href={{ route('employee_resources.index') }}
                    class="nexus-module-card col-span-12 sm:col-span-6 lg:col-span-4 bg-white block">
                    <div class="p-5 flex justify-between">
                        <div>
                            <div class="text-3xl font-bold leading-8">{{ \App\Models\EmployeeResource::count() }}</div>
                            <div class="mt-1 text-base font-extrabold text-black">Employee Resources</div>
                        </div>
                        <img src="{{ url('icons-images/er.png') }}" alt="Account" class="h-16 w-16">
                    </div>
                </a>






-->


            </div>
        </div>
    </div>
</x-app-layout>
