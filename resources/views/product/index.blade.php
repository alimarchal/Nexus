@php
    $modules = [
        'view aksics' => [
            'route' => 'aksic.index',
            'title' => 'AKSIC',
            'description' => 'Youth loan applications and repayment schedules.',
            'icon' => 'logo (1).png',
            'menuIcon' => 'building',
            'count' => $aksicCount,
            'unit' => 'loan case',
        ],
        'view aksic claims' => [
            'route' => 'aksic-claims.index',
            'title' => 'AKSIC Claims',
            'description' => 'Submit and track markup claims.',
            'icon' => 'audits.png',
            'menuIcon' => 'doc',
            'count' => $aksicClaimCount,
            'unit' => 'claim',
        ],
        'view file management systems' => [
            'route' => 'file-management-systems.index',
            'title' => 'File Management',
            'description' => 'Scanned documents, archive boxes, and transfers.',
            'icon' => 'dispatch.png',
            'menuIcon' => 'box',
            'count' => $fileManagementSystemCount,
            'unit' => 'file',
        ],
        'view account openings' => [
            'route' => 'account-openings.index',
            'title' => 'Account Opening (AOF)',
            'description' => 'Review and prepare individual and entity requests.',
            'icon' => 'accounts.png',
            'menuIcon' => 'users',
            'count' => $accountOpeningCount,
            'unit' => 'request',
        ],
    ];

    $items = [];
    foreach ($modules as $permission => $module) {
        if (! auth()->user()?->can($permission)) {
            continue;
        }
        $items[] = [
            'id' => $module['route'],
            'label' => $module['title'],
            'description' => $module['description'],
            'url' => route($module['route']),
            'icon' => $module['menuIcon'],
            'count' => $module['count'],
            'search' => strtolower($module['title'].' '.$module['description']),
        ];
    }
    $categories = $items === [] ? [] : [[
        'key' => 'modules', 'name' => 'Modules', 'blurb' => 'Loan cases, claims, files and account opening.', 'color' => '#0071e3', 'icon' => 'cube', 'items' => $items,
    ]];
@endphp

<x-app-layout>
    <x-menu-page-head />
    @if ($categories !== [])
        <x-menu-apple page="product" title="Product" noun="module" :categories="$categories" mode="recent" />
    @else
        <div class="mx-auto max-w-7xl px-4 py-10 sm:px-6 lg:px-8">
            <h1 class="text-xl font-semibold tracking-tight text-gray-900">No product access</h1>
            <p class="mt-2 max-w-lg text-sm text-slate-600">No module has been enabled for your role yet. Ask the administrator to grant access.</p>
        </div>
    @endif
</x-app-layout>
