@php
    $modules = [
        'view aksics' => [
            'route' => 'aksic.index',
            'title' => 'AKSIC',
            'description' => 'Youth loan applications and repayment schedules.',
            'icon' => 'logo (1).png',
            'iconTone' => 'bg-sky-50',
            'count' => $aksicCount,
            'unit' => 'loan case',
        ],
        'view aksic claims' => [
            'route' => 'aksic-claims.index',
            'title' => 'AKSIC Claims',
            'description' => 'Submit and track markup claims.',
            'icon' => 'audits.png',
            'iconTone' => 'bg-violet-50',
            'count' => $aksicClaimCount,
            'unit' => 'claim',
        ],
        'view file management systems' => [
            'route' => 'file-management-systems.index',
            'title' => 'File Management',
            'description' => 'Scanned documents, archive boxes, and transfers.',
            'icon' => 'dispatch.png',
            'iconTone' => 'bg-amber-50',
            'count' => $fileManagementSystemCount,
            'unit' => 'file',
        ],
        'view account openings' => [
            'route' => 'account-openings.index',
            'title' => 'Account Opening (AOF)',
            'description' => 'Review and prepare individual and entity requests.',
            'icon' => 'accounts.png',
            'iconTone' => 'bg-emerald-50',
            'count' => $accountOpeningCount,
            'unit' => 'request',
        ],
    ];
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-[1.75rem] font-semibold leading-tight tracking-tight text-gray-900">Product</h1>

            <a href="{{ route('dashboard') }}" class="nexus-toolbar-action px-4 text-sm font-medium">
                <span aria-hidden="true">←</span> Dashboard
            </a>
        </div>
    </x-slot>

    <div class="mx-auto max-w-7xl px-4 py-5 sm:px-6 lg:px-8">
        @canany(array_keys($modules))
            <nav aria-label="Product modules">
                <ul class="divide-y divide-slate-100 rounded-2xl border border-slate-200 bg-white lg:grid lg:grid-cols-2 lg:gap-4 lg:divide-y-0 lg:border-0 lg:bg-transparent xl:grid-cols-4">
                    @foreach ($modules as $permission => $module)
                        @can($permission)
                            <li class="min-w-0 first:rounded-t-2xl last:rounded-b-2xl lg:rounded-2xl">
                                <a href="{{ route($module['route']) }}"
                                    class="product-module-link group grid min-h-20 grid-cols-[auto_minmax(0,1fr)_auto] items-center gap-x-3 gap-y-1 rounded-[inherit] px-4 py-3 active:bg-slate-100 [@media(hover:hover)]:hover:bg-slate-50 sm:grid-cols-[auto_minmax(0,1fr)_auto_auto] sm:gap-x-4 sm:px-5 lg:h-full lg:grid-cols-[minmax(0,1fr)_auto] lg:grid-rows-[auto_1fr_auto] lg:items-start lg:gap-y-2 lg:border lg:border-slate-200 lg:bg-white lg:p-4 lg:focus-visible:outline-offset-2">
                                    <div class="row-span-2 flex size-10 items-center justify-center rounded-xl {{ $module['iconTone'] }} sm:row-span-1 lg:col-start-1 lg:row-start-1">
                                        <img src="{{ asset('icons-images/'.$module['icon']) }}" alt="" width="26" height="26" class="size-[26px] object-contain">
                                    </div>

                                    <div class="min-w-0 lg:col-span-2 lg:col-start-1 lg:row-start-2">
                                        <h2 class="font-semibold leading-snug tracking-tight text-gray-900">{{ $module['title'] }}</h2>
                                        <p class="mt-0.5 text-sm leading-snug text-slate-600">{{ $module['description'] }}</p>
                                    </div>

                                    <p class="col-start-2 row-start-2 text-xs text-slate-600 sm:col-start-3 sm:row-start-1 sm:rounded-full sm:bg-slate-100 sm:px-3 sm:py-1 lg:col-span-2 lg:col-start-1 lg:row-start-3 lg:justify-self-start">
                                        <span class="font-semibold tabular-nums text-slate-900">{{ number_format($module['count']) }}</span>
                                        {{ \Illuminate\Support\Str::plural($module['unit'], $module['count']) }}
                                    </p>

                                    <span aria-hidden="true" class="col-start-3 row-span-2 row-start-1 text-xl leading-none text-slate-500 group-focus-visible:text-blue-700 sm:col-start-4 sm:row-span-1 lg:col-start-2 lg:self-center">›</span>
                                </a>
                            </li>
                        @endcan
                    @endforeach
                </ul>
            </nav>
        @else
            <section id="no-modules" class="nexus-module-card bg-white p-6 sm:p-8" aria-labelledby="no-modules-title">
                <h2 id="no-modules-title" class="text-xl font-semibold tracking-tight text-gray-900">No product access</h2>
                <p class="mt-2 max-w-lg text-sm leading-relaxed text-slate-600">
                    No module has been enabled for your role yet. Ask the administrator to grant access.
                </p>
            </section>
        @endcanany
    </div>
</x-app-layout>
