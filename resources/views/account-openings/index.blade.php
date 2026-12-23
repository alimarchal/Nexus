{{--
    Account Opening (AOF) list: /workspace/account-openings
    Same layout as the Goods Issues list: the title with one row of round toolbar buttons, a filter panel that stays
    hidden until the Filters button opens it (search, dates, quick dates, "More filters"), status tabs with counts,
    removable filter chips, a compact sortable table (View + a more-actions menu) and a pager with rows-per-page.
    Only the user's own office is listed (AccountOpeningRequest::visibleTo). Query parameters stay filter[...], sort, per_page.
--}}
@php
    $user = auth()->user();
    $filters = array_filter((array) request('filter', []), fn ($v) => $v !== null && $v !== '');
    $sort = (string) request('sort', '-request_date');
    // The tabs say where each request is: who has it now (AccountOpeningController::LIST_PLACES).
    $tab = $filters['where'] ?? '';
    $chips = \Illuminate\Support\Arr::except($filters, 'where');

    $withFilters = fn (array $f) => request()->fullUrlWithQuery(['filter' => $f ?: null, 'page' => null]);
    $tabUrl = function (string $key) use ($filters, $withFilters) {
        $f = \Illuminate\Support\Arr::except($filters, 'where');
        if ($key !== '') {
            $f['where'] = $key;
        }

        return $withFilters($f);
    };
    // Filters only links bring (dashboard, analytics, quick views); the panel has no control for them, so the form carries them.
    $linkOnlyKeys = ['status', 'queue', 'mine'];
    // A quick view is on while the filters are exactly its own; clicking it again clears them.
    $isQuickView = fn (array $view) => $filters == $view['filter'];
    $sortUrl = fn (string $field) => request()->fullUrlWithQuery(['sort' => $sort === $field ? '-'.$field : $field, 'page' => null]);
    $ariaSort = fn (string $field) => $sort === $field ? 'ascending' : ($sort === '-'.$field ? 'descending' : 'none');
    $sortMark = fn (string $field) => $sort === $field ? "\u{25B2}" : ($sort === '-'.$field ? "\u{25BC}" : '');

    // One Request date control: a preset fills the from/to dates, "Custom range" shows them to be typed.
    $today = \App\Support\BankTime::today();
    $dateFrom = $filters['request_date_from'] ?? '';
    $dateTo = $filters['request_date_to'] ?? '';
    $ranges = [
        'today' => ['Today', $today, $today],
        'yesterday' => ['Yesterday', \App\Support\BankTime::now()->subDay()->toDateString(), \App\Support\BankTime::now()->subDay()->toDateString()],
        'week' => ['This week', \App\Support\BankTime::now()->startOfWeek()->toDateString(), $today],
        'month' => ['This month', \App\Support\BankTime::now()->startOfMonth()->toDateString(), $today],
        'last30' => ['Last 30 days', \App\Support\BankTime::now()->subDays(29)->toDateString(), $today],
    ];
    $currentRange = collect($ranges)->search(fn ($range) => $range[1] === $dateFrom && $range[2] === $dateTo)
        ?: ($dateFrom !== '' || $dateTo !== '' ? 'custom' : '');

    $branchNames = $branches->mapWithKeys(fn ($b) => [$b->id => trim(($b->code ? $b->code.' - ' : '').$b->name)]);
    $formNames = ['individual_joint_sole' => 'Individual / Joint / Sole proprietor', 'entity' => 'Government / Company / NGO'];
    $editionNames = ['new' => 'New form', 'old' => 'Old form'];
    $statusNames = [
        'draft' => 'Draft', 'submitted' => 'With branch checker', 'under_review' => 'Under review',
        'approved' => 'Approved', 'rejected' => 'Returned', 'declined' => 'Declined',
    ];
    $statusTone = [
        'draft' => 'slate', 'submitted' => 'blue', 'under_review' => 'amber',
        'approved' => 'green', 'rejected' => 'red', 'declined' => 'red',
    ];
    $queueNames = ['maker' => 'With the inputter (draft or returned)', 'checker' => 'With the branch checker', 'desk' => 'With the Regional Officer', 'core_banking' => 'Waiting for core banking', 'locked' => 'Locked (approved or declined)'];
    $cbsNames = ['pending' => 'Not yet sent', 'sent' => 'Sent', 'acknowledged' => 'Acknowledged', 'failed' => 'Failed'];
    $tatNames = ['overdue' => 'Overdue', 'due_today' => 'Due today'];
    $regionNames = ($regions ?? collect())->mapWithKeys(fn ($r) => [$r->id => $r->name]);
    $chipLabels = [
        'search' => 'Search', 'aof_form_type' => 'Form', 'form_edition' => 'Old or new form', 'branch_id' => 'Branch', 'request_date_from' => 'Request date from',
        'request_date_to' => 'Request date to', 'request_number' => 'Request no', 'customer' => 'Customer',
        'queue' => 'Queue', 'region_id' => 'Region', 'cbs_status' => 'Core banking', 'returned' => 'Returned', 'tat' => 'Turnaround', 'status' => 'Status', 'mine' => 'Started by',
    ];
    $chipValue = fn (string $key, $value) => match ($key) {
        'aof_form_type' => $formNames[$value] ?? $value,
        'form_edition' => $editionNames[$value] ?? $value,
        'branch_id' => $branchNames[$value] ?? $value,
        'queue' => $queueNames[$value] ?? $value,
        'region_id' => $regionNames[$value] ?? $value,
        'cbs_status' => $cbsNames[$value] ?? $value,
        'tat' => $tatNames[$value] ?? $value,
        'status' => $statusNames[$value] ?? $value,
        'mine' => 'me',
        'returned' => $value === 'resubmitted' ? 'Resubmitted, back with an approver' : 'Returned at least once',
        'request_date_from', 'request_date_to' => \Illuminate\Support\Carbon::canBeCreatedFromFormat($value, 'Y-m-d') ? \Illuminate\Support\Carbon::parse($value)->format('d-m-Y') : $value,
        default => $value,
    };
    // The panel under the search bar opens by itself while one of its filters is in use.
    $panelOpen = \Illuminate\Support\Arr::except($chips, ['search', ...$linkOnlyKeys]) !== [];
    $sortField = ltrim($sort, '-');
    $accountClassNames = ['current' => 'Current', 'saving' => 'Saving', 'term' => 'Term deposit'];
    $customerName = fn ($request) => $request->customer?->displayName() ?: ($request->paperForm?->display_name ?: 'Not captured yet');
    $canMake = $user?->can('make account openings') ?? false;
    $formsOn = ['new' => \App\Support\AccountOpeningForms::isEnabled('new'), 'old' => \App\Support\AccountOpeningForms::isEnabled('old')];
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="inline-block text-xl font-semibold leading-tight text-gray-800 dark:text-gray-200">Account Opening (AOF)</h2>

            <div class="flex flex-wrap items-center gap-2 print:hidden">
                @if ($canMake)
                    {{-- Only the forms switched on in Settings > Account opening forms can be started. --}}
                    @if ($formsOn['new'])
                        <a href="{{ route('account-openings.create') }}" class="nexus-toolbar-action nexus-toolbar-primary">
                            <svg class="size-5" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" /></svg>
                            New account opening
                        </a>
                    @endif
                    @if ($formsOn['old'])
                        <a href="{{ route('account-openings.create', ['edition' => 'old']) }}" class="nexus-toolbar-action nexus-toolbar-primary">
                            <svg class="size-5" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" /></svg>
                            Old account opening
                        </a>
                    @endif
                @endif

                <x-filter-toggle panel="list-filters" :open="$panelOpen" />
                <x-help.button :topic="'list'" compact />

                <a href="{{ route('account-openings.inbox') }}" class="nexus-toolbar-action" data-inbox-link aria-label="My work" title="My work">
                    <svg aria-hidden="true" class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 13.5h3.86a2.25 2.25 0 0 1 2.012 1.244l.256.512a2.25 2.25 0 0 0 2.013 1.244h3.218a2.25 2.25 0 0 0 2.013-1.244l.256-.512a2.25 2.25 0 0 1 2.013-1.244h3.859m-19.5.338V18a2.25 2.25 0 0 0 2.25 2.25h15A2.25 2.25 0 0 0 21.75 18v-4.162c0-.224-.034-.447-.1-.661L19.24 5.338a2.25 2.25 0 0 0-2.15-1.588H6.911a2.25 2.25 0 0 0-2.15 1.588L2.35 13.177a2.25 2.25 0 0 0-.1.661Z" /></svg>
                </a>
                @can('manage account opening desk')
                    <a href="{{ route('account-openings.desk.board') }}" class="nexus-toolbar-action" data-desk-board-link aria-label="Desk board" title="Desk board">
                        <svg aria-hidden="true" class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path stroke-linecap="round" stroke-linejoin="round" d="M9 4.5v15m6-15v15m-10.875 0h15.75c.621 0 1.125-.504 1.125-1.125V5.625c0-.621-.504-1.125-1.125-1.125H4.125C3.504 4.5 3 5.004 3 5.625v12.75c0 .621.504 1.125 1.125 1.125Z" /></svg>
                    </a>
                @endcan
                <a href="{{ route('account-openings.analytics', ($filters['form_edition'] ?? '') === 'old' ? 'old' : 'new') }}" class="nexus-toolbar-action" data-analytics-link aria-label="Analytics" title="Analytics">
                    <svg aria-hidden="true" class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path stroke-linecap="round" stroke-linejoin="round" d="M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 0 1 3 19.875v-6.75ZM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V8.625ZM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V4.125Z" /></svg>
                </a>
                <button type="button" onclick="window.location.reload();" class="nexus-toolbar-action" aria-label="Refresh" title="Refresh">
                    <svg aria-hidden="true" class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0 3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182m0-4.991v4.99" /></svg>
                </button>
                <a href="{{ route('workspace.index') }}" class="nexus-toolbar-action" aria-label="Back" title="Back">
                    <svg aria-hidden="true" class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M9 15 3 9m0 0 6-6M3 9h12a6 6 0 0 1 0 12h-3" /></svg>
                </a>
                <button type="button" onclick="window.print();" class="nexus-toolbar-action" aria-label="Print" title="Print">
                    <svg aria-hidden="true" class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M6.72 13.829c-.24.03-.48.062-.72.096m.72-.096a42.415 42.415 0 0 1 10.56 0m-10.56 0L6.34 18m10.94-4.171c.24.03.48.062.72.096m-.72-.096L17.66 18m0 0 .229 2.523a1.125 1.125 0 0 1-1.12 1.227H7.231c-.662 0-1.18-.568-1.12-1.227L6.34 18m11.318 0h1.091A2.25 2.25 0 0 0 21 15.75V9.456c0-1.081-.768-2.015-1.837-2.175a48.055 48.055 0 0 0-1.913-.247M6.34 18H5.25A2.25 2.25 0 0 1 3 15.75V9.456c0-1.081.768-2.015 1.837-2.175a48.041 48.041 0 0 1 1.913-.247m10.5 0a48.536 48.536 0 0 0-10.5 0m10.5 0V3.375c0-.621-.504-1.125-1.125-1.125h-8.25c-.621 0-1.125.504-1.125 1.125v3.659M18 10.5h.008v.008H18V10.5Zm-3 0h.008v.008H15V10.5Z" /></svg>
                </button>
            </div>
        </div>
    </x-slot>

    <x-help.window :guide="($filters['form_edition'] ?? '') === 'old' ? 'account-opening-old' : 'account-opening-new'" :topic="'list'" />

    @include('settings.partials.ui-style')
    <style>
        @page { size: A4 landscape; margin: 10mm; }
        .ak-status-indigo { background: #e0e7ff; color: #3730a3; }

        /* Filters: the search bar is always there; the Filters button opens the panel under it. Every change applies
           at once (no Apply button to remember); two- and three-way choices are one-click buttons. */
        .aof-filters { margin-bottom: 16px; }
        .aof-searchbar { display: flex; align-items: center; gap: 10px; }
        .aof-searchbar .ak-search { flex: 1; min-width: 0; }
        .aof-searchbar .ak-search input { height: 42px; box-sizing: border-box; }
        .aof-busy { font-size: 13px; color: var(--ak-muted, #64748b); white-space: nowrap; }
        .aof-panel { margin-top: 12px; }
        .aof-panel-grid { display: grid; gap: 16px 20px; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); align-items: start; }
        .aof-panel .ak-field select, .aof-panel .ak-field input { height: 40px; box-sizing: border-box; }
        .aof-legend { display: block; margin-bottom: 6px; padding: 0; font-size: 13px; font-weight: 600; color: var(--ak-text, #0f172a); }
        .aof-dates { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; margin-top: 8px; }
        .aof-dates label { margin-bottom: 2px; font-size: 12px; font-weight: 500; color: var(--ak-muted, #64748b); }
        .aof-seg { display: inline-flex; flex-wrap: wrap; gap: 2px; padding: 3px; border-radius: 10px; background: rgba(118,118,128,.12); }
        .aof-seg label { position: relative; padding: 6px 12px; border-radius: 8px; font-size: 13px; font-weight: 500; color: #1d1d1f; cursor: pointer; transition: background-color .15s ease; }
        .aof-seg label:hover { background: rgba(255,255,255,.6); }
        .aof-seg input { position: absolute; inset: 0; margin: 0; opacity: 0; cursor: pointer; }
        .aof-seg label:has(input:checked) { background: #fff; color: var(--nexus-navy, #1e3a8a); font-weight: 600; box-shadow: 0 1px 2px rgba(15,23,42,.15); }
        .aof-seg label:has(input:focus-visible) { outline: 3px solid #93c5fd; outline-offset: 1px; }

        /* Tabs stay in view while the table scrolls */
        section[aria-label="Account opening requests"] > .ak-tabs { position: sticky; top: 0; z-index: 25; }

        /* Quick views: one click to the user's own work, with counts; the one in use is filled */
        .aof-views { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; margin: 0 0 14px; }
        .aof-views-label { margin-right: 4px; font-size: 13px; font-weight: 600; color: var(--ak-muted, #64748b); }
        .aof-view { display: inline-flex; align-items: center; gap: 6px; padding: 5px 12px; border: 1px solid var(--ak-border, #e2e8f0); border-radius: 999px; background: #fff; color: var(--ak-text, #0f172a); font-size: 13px; font-weight: 600; text-decoration: none; transition: background-color .15s ease, border-color .15s ease; }
        .aof-view:hover { border-color: var(--nexus-navy, #1e3a8a); }
        .aof-view-count { min-width: 20px; padding: 0 6px; border-radius: 999px; background: #fef3c7; color: #92400e; font-size: 12px; text-align: center; }
        .aof-view.is-empty { color: var(--ak-muted, #64748b); font-weight: 500; }
        .aof-view.is-empty .aof-view-count { background: rgba(118,118,128,.12); color: var(--ak-muted, #64748b); }
        .aof-view[aria-current] { border-color: var(--nexus-navy, #1e3a8a); background: var(--nexus-navy, #1e3a8a); color: #fff; }
        .aof-view[aria-current] .aof-view-count { background: rgba(255,255,255,.2); color: #fff; }

        /* Table: draft rows marked, View + more-actions menu */
        .aof-table > tbody > tr.aof-draft > td { background: #fffbeb; }
        .aof-table > tbody > tr.aof-draft > td:first-child { box-shadow: inset 3px 0 0 #f59e0b; }
        .aof-table > tbody > tr:hover > td { background: #f1f5f9; }
        .aof-act { display: flex; align-items: center; justify-content: flex-end; gap: 4px; white-space: nowrap; }
        .aof-view { gap: 6px; }
        .aof-more { width: 32px; height: 32px; }
        .aof-more svg { width: 18px; height: 18px; }
        .aof-menu { position: fixed; z-index: 70; min-width: 180px; padding: 4px; background: #fff; border: 1px solid var(--ak-border, #e2e8f0); border-radius: 10px; box-shadow: 0 10px 25px rgba(15, 23, 42, .15); }
        .aof-menu a, .aof-menu button { display: flex; align-items: center; gap: 10px; width: 100%; padding: 8px 12px; border: 0; border-radius: 6px; background: transparent; color: var(--ak-text, #0f172a); font-size: 14px; text-align: left; text-decoration: none; cursor: pointer; }
        .aof-menu a:hover, .aof-menu button:hover { background: var(--ak-soft, #f1f5f9); }
        .aof-menu svg { width: 17px; height: 17px; flex: none; color: var(--ak-muted, #64748b); }
        .aof-menu hr { margin: 4px 0; border: 0; border-top: 1px solid #e5e7eb; }
        .aof-menu .is-danger, .aof-menu .is-danger svg { color: #b91c1c; }
        .aof-menu .is-danger:hover { background: #fef2f2; }
        .ak-perpage label { white-space: nowrap; }
        @media print { .aof-filters { display: none !important; } }

        /* Phones: each request is a card. Request and date on top, the customer, the status, form and account side by
           side, the actions at the bottom; the row number is left out and a draft keeps its amber edge. */
        @media screen and (max-width: 767px) {
            .aof-table > tbody > tr { display: grid; grid-template-columns: minmax(0, 1fr) auto; grid-template-areas: "request dated" "customer customer" "status status" "form account" "decline decline" "actions actions"; }
            .aof-table > tbody > tr.aof-draft { border-left: 4px solid #f59e0b; }
            .aof-table > tbody > tr.aof-draft > td:first-child { box-shadow: none; }
            section[aria-label="Account opening requests"] > .ak-tabs { position: static; }
            .aof-table > tbody > tr > td { display: block; min-width: 0; padding: 4px 14px; border: 0; text-align: left; }
            .aof-table > tbody > tr > td::before { display: block; margin-bottom: 1px; font-size: 11px; font-weight: 600; letter-spacing: .03em; text-transform: uppercase; }
            .aof-table > tbody > tr > td:is([data-label="Request"], [data-label="Dated"], [data-label="Customer"], [data-label="Status"])::before { content: none; }
            .aof-table > tbody > tr > td[data-label="#"] { display: none; }
            .aof-table > tbody > tr > td[data-label="Request"] { grid-area: request; padding-top: 12px; }
            .aof-table > tbody > tr > td[data-label="Request"] .ak-primary-link { font-size: 15px; }
            .aof-table > tbody > tr > td[data-label="Dated"] { grid-area: dated; padding-top: 12px; text-align: right; color: var(--ak-muted); }
            .aof-table > tbody > tr > td[data-label="Customer"] { grid-area: customer; }
            .aof-table > tbody > tr > td[data-label="Customer"] > div:first-child { font-weight: 600; }
            .aof-table > tbody > tr > td[data-label="Status"] { grid-area: status; }
            .aof-table > tbody > tr > td[data-label="Form / category"] { grid-area: form; }
            .aof-table > tbody > tr > td[data-label="Account"] { grid-area: account; text-align: right; }
            .aof-table > tbody > tr > td[data-decline] { grid-area: decline; }
            .aof-table > tbody > tr > td.ak-sticky-end { grid-area: actions; padding: 8px 14px 10px; border-top: 1px solid #eef0f3; }
        }
    </style>

    <div class="ak-page" x-data="{ confirm: { open: false, url: '', number: '' } }"
        @open-delete-aof-modal.window="confirm = { open: true, url: $event.detail.url, number: $event.detail.number }">
        <div class="ak-print-head">
            <div class="ak-print-bank">The Bank of Azad Jammu &amp; Kashmir</div>
            <div class="ak-print-title">Account Opening Requests</div>
            <table class="ak-print-meta">
                <tr><th>Filters</th><td>{{ $filters ? collect($filters)->map(fn ($v, $k) => $k === 'status' ? 'Status: '.($statusNames[$v] ?? $v) : ($chipLabels[$k] ?? \Illuminate\Support\Str::headline($k)).': '.$chipValue($k, $v))->values()->implode(' · ') : 'None (all requests)' }}</td>
                    <th>Printed</th><td>{{ now()->bank()->format('d-m-Y H:i') }} by {{ $user?->name }}</td></tr>
            </table>
        </div>

        @if ($canMake && ! $formsOn['new'] && ! $formsOn['old'])
            <div class="ak-alert ak-alert-warn" role="status" data-forms-off>
                Starting a new account opening is switched off: both the new and the old form are off in Settings &rsaquo; Account opening forms. Requests already started can still be worked on.
            </div>
        @endif

        <x-status-message />
        @if ($errors->any())
            <div class="ak-alert ak-alert-error" role="alert">{{ $errors->first() }}</div>
        @endif

        {{-- Filters. The search bar is always there (Enter searches); the Filters button opens the rest under it. Any change
             in the panel applies at once, so there is no Apply button to remember. One "Clear all" lives with the chips. --}}
        <form method="GET" action="{{ route('account-openings.index') }}" class="aof-filters print:hidden" data-filter-form
            x-data="{ busy: false, apply() { this.busy = true; this.$root.closest('form').requestSubmit(); } }"
            @submit="busy = true; $el.querySelectorAll('[name]').forEach(field => { if (field.value === '') field.disabled = true; })"
            @pageshow.window="busy = false; $el.querySelectorAll('[name]').forEach(field => field.disabled = false)"
            @change="if ($event.target.closest('[data-auto-apply]')) apply()">
            @if ($tab !== '') <input type="hidden" name="filter[where]" value="{{ $tab }}"> @endif
            @foreach (\Illuminate\Support\Arr::only($filters, $linkOnlyKeys) as $key => $value)
                <input type="hidden" name="filter[{{ $key }}]" value="{{ $value }}">
            @endforeach
            @if (request('sort')) <input type="hidden" name="sort" value="{{ request('sort') }}"> @endif
            @if (request('per_page')) <input type="hidden" name="per_page" value="{{ request('per_page') }}"> @endif

            <div class="aof-searchbar ak-field">
                <div class="ak-search">
                    <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m21 21-4.35-4.35M17 10.5a6.5 6.5 0 1 1-13 0 6.5 6.5 0 0 1 13 0Z" /></svg>
                    <input id="f_search" type="search" name="filter[search]" value="{{ $filters['search'] ?? '' }}" autocomplete="off" aria-label="Search requests"
                        placeholder="Search by request no, CIF, customer name or account no, then press Enter" x-ref="search"
                        @keydown.window.slash="if ($refs.search.getClientRects().length && ! ['INPUT','TEXTAREA','SELECT'].includes(document.activeElement.tagName)) { $event.preventDefault(); $refs.search.focus(); }">
                    <kbd aria-hidden="true">/</kbd>
                </div>
                <span class="aof-busy" x-show="busy" x-cloak role="status">Updating…</span>
            </div>

            <div id="list-filters" data-filter-panel class="nexus-filter-surface aof-panel" @if (! $panelOpen) hidden @endif>
                <div class="aof-panel-grid">
                    {{-- Request date: one control. A preset fills both dates and applies; "Custom range" shows them. --}}
                    <div class="ak-field" data-date-filter
                        x-data="{ range: @js($currentRange), presets: @js(collect($ranges)->map(fn ($r) => [$r[1], $r[2]])) }">
                        <label for="f_range">Request date</label>
                        <select id="f_range" x-model="range"
                            @change="if (range !== 'custom') { const [from, to] = presets[range] ?? ['', '']; $refs.from.value = from; $refs.to.value = to; apply(); }">
                            <option value="">Any date</option>
                            @foreach ($ranges as $key => [$label])
                                <option value="{{ $key }}" @selected($currentRange === $key)>{{ $label }}</option>
                            @endforeach
                            <option value="custom" @selected($currentRange === 'custom')>Custom range…</option>
                        </select>
                        <div class="aof-dates" x-show="range === 'custom'" @if ($currentRange !== 'custom') style="display:none" @endif>
                            <div>
                                <label for="f_from">From</label>
                                <input id="f_from" type="date" name="filter[request_date_from]" value="{{ $dateFrom }}" x-ref="from" data-auto-apply>
                            </div>
                            <div>
                                <label for="f_to">To</label>
                                <input id="f_to" type="date" name="filter[request_date_to]" value="{{ $dateTo }}" x-ref="to" data-auto-apply>
                            </div>
                        </div>
                    </div>

                    @foreach ([
                        'aof_form_type' => ['Form', ['' => 'All', 'individual_joint_sole' => 'Individual', 'entity' => 'Entity']],
                        'form_edition' => ['Old or new form', ['' => 'Both', 'new' => 'New form', 'old' => 'Old form']],
                        'tat' => ['Turnaround (TAT)', ['' => 'Any', 'overdue' => 'Overdue', 'due_today' => 'Due today']],
                        'returned' => ['Returned', ['' => 'Any', '1' => 'Returned', 'resubmitted' => 'Resubmitted']],
                    ] as $key => [$legend, $choices])
                        <fieldset data-seg="{{ $key }}">
                            <legend class="aof-legend">{{ $legend }}</legend>
                            <div class="aof-seg" data-auto-apply>
                                @foreach ($choices as $value => $label)
                                    <label><input type="radio" name="filter[{{ $key }}]" value="{{ $value }}" @checked((string) ($filters[$key] ?? '') === (string) $value)>{{ $label }}</label>
                                @endforeach
                            </div>
                        </fieldset>
                    @endforeach

                    @if ($regionNames->count() > 1)
                        <div class="ak-field">
                            <label for="f_region">Region</label>
                            <select id="f_region" name="filter[region_id]" data-auto-apply>
                                <option value="">All regions</option>
                                @foreach ($regionNames as $value => $label)
                                    <option value="{{ $value }}" @selected((string) ($filters['region_id'] ?? '') === (string) $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endif
                    @if ($branches->count() > 1)
                        <div class="ak-field">
                            <label for="f_branch">Branch</label>
                            <select id="f_branch" name="filter[branch_id]" data-auto-apply>
                                <option value="">All branches</option>
                                @foreach ($branches as $branch)
                                    <option value="{{ $branch->id }}" @selected((string) ($filters['branch_id'] ?? '') === (string) $branch->id)>{{ $branchNames[$branch->id] }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endif
                    <div class="ak-field">
                        <label for="f_cbs">Core banking</label>
                        <select id="f_cbs" name="filter[cbs_status]" data-auto-apply>
                            <option value="">Any</option>
                            @foreach ($cbsNames as $value => $label)
                                <option value="{{ $value }}" @selected(($filters['cbs_status'] ?? '') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <noscript><button type="submit" class="nexus-toolbar-action nexus-toolbar-primary" style="margin-top:12px">Apply</button></noscript>
            </div>
        </form>

        {{-- Quick views: one click to the work this user does, with how many requests each holds now. --}}
        @if ($quickViews)
            <nav class="aof-views print:hidden" aria-label="Quick views">
                <span class="aof-views-label">Quick views</span>
                @foreach ($quickViews as $view)
                    @php $on = $isQuickView($view); @endphp
                    <a href="{{ $withFilters($on ? [] : $view['filter']) }}" data-quick-view="{{ $view['key'] }}" @class(['aof-view', 'is-empty' => $view['count'] === 0])
                        @if ($on) aria-current="true" title="Click again to show all requests" @endif>
                        {{ $view['label'] }} <span class="aof-view-count">{{ number_format($view['count']) }}</span>
                    </a>
                @endforeach
            </nav>
        @endif

        <section class="ak-card" aria-label="Account opening requests">
            {{-- Where is it: who has each request now. Compliance and Core banking show only while they hold any. --}}
            <nav class="ak-tabs" aria-label="Where is the request">
                <a href="{{ $tabUrl('') }}" @if ($tab === '') aria-current="page" @endif class="ak-tab {{ $tab === '' ? 'is-active' : '' }}">All <span class="ak-count">{{ number_format($stats['total']) }}</span></a>
                @foreach ($places as $key => $place)
                    @continue(in_array($key, ['compliance', 'core_banking'], true) && $stats['by_place'][$key] === 0 && $tab !== $key)
                    <a href="{{ $tabUrl($key) }}" data-place="{{ $key }}" @if ($tab === $key) aria-current="page" @endif class="ak-tab {{ $tab === $key ? 'is-active' : '' }}">
                        {{ $place['label'] }} <span class="ak-count">{{ number_format($stats['by_place'][$key]) }}</span>
                    </a>
                @endforeach
            </nav>

            @if ($chips)
                <div class="ak-chips" aria-label="Active filters">
                    <span class="ak-chips-label">Filtered by</span>
                    @foreach ($chips as $key => $value)
                        <a href="{{ $withFilters(\Illuminate\Support\Arr::except($filters, $key)) }}" class="ak-chip" aria-label="Remove filter {{ $chipLabels[$key] ?? $key }}">
                            <b>{{ $chipLabels[$key] ?? \Illuminate\Support\Str::headline($key) }}:</b> {{ $chipValue($key, $value) }} <span aria-hidden="true">×</span>
                        </a>
                    @endforeach
                    <a href="{{ $withFilters($tab !== '' ? ['where' => $tab] : []) }}" class="ak-chips-clear">Clear all</a>
                </div>
            @endif

            @if ($accountOpeningRequests->count() > 0)
                <div class="ak-table-wrap" x-data="{
                        compact: (() => { try { return localStorage.getItem('aof-density') !== 'comfortable'; } catch (e) { return true; } })(),
                        setDensity(v) { this.compact = v; try { localStorage.setItem('aof-density', v ? 'compact' : 'comfortable'); } catch (e) {} }
                    }">
                    <div class="ak-dt-toolbar">
                        <p>
                            <b>{{ number_format($accountOpeningRequests->total()) }}</b> {{ \Illuminate\Support\Str::plural('request', $accountOpeningRequests->total()) }}
                        </p>
                        <div class="ak-seg ak-seg-sm" role="group" aria-label="Row density">
                            <button type="button" @click="setDensity(false)" :aria-pressed="!compact" :class="!compact && 'is-on'">Comfortable</button>
                            <button type="button" @click="setDensity(true)" :aria-pressed="compact" :class="compact && 'is-on'">Compact</button>
                        </div>
                    </div>
                    <div class="ak-dt-scroll" :class="compact && 'is-compact'" tabindex="0" aria-label="Account opening table, scrolls sideways on small screens">
                        <table class="ak-dt aof-table">
                            <caption class="sr-only">Account opening requests, {{ $accountOpeningRequests->total() }} results</caption>
                            <thead>
                                <tr>
                                    <th scope="col" class="ak-c ak-sticky-1">#</th>
                                    <th scope="col" class="ak-sticky-2" aria-sort="{{ $ariaSort('request_number') }}"><a href="{{ $sortUrl('request_number') }}">Request <span aria-hidden="true">{{ $sortMark('request_number') }}</span></a></th>
                                    <th scope="col" aria-sort="{{ $ariaSort('customer') }}"><a href="{{ $sortUrl('customer') }}">Customer <span aria-hidden="true">{{ $sortMark('customer') }}</span></a></th>
                                    <th scope="col">Form / category</th>
                                    <th scope="col" aria-sort="{{ $ariaSort('account_class') }}"><a href="{{ $sortUrl('account_class') }}" title="Sort by account type: Current, Saving, Term">Account <span aria-hidden="true">{{ $sortMark('account_class') }}</span></a></th>
                                    <th scope="col" class="ak-c" aria-sort="{{ $ariaSort('request_date') }}"><a href="{{ $sortUrl('request_date') }}">Dated <span aria-hidden="true">{{ $sortMark('request_date') }}</span></a></th>
                                    <th scope="col" aria-sort="{{ $sortField === 'due_on' ? $ariaSort('due_on') : $ariaSort('status') }}"><a href="{{ $sortUrl('status') }}">Status <span aria-hidden="true">{{ $sortMark('status') }}</span></a> · <a href="{{ $sortUrl('due_on') }}" data-sort="due_on">Due <span aria-hidden="true">{{ $sortMark('due_on') }}</span></a></th>
                                    @if ($tab === 'declined') <th scope="col">Why and by whom</th> @endif
                                    <th scope="col" class="ak-sticky-end print:hidden"><span class="sr-only">Actions</span></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($accountOpeningRequests as $accountOpeningRequest)
                                    @php
                                        $canDelete = $accountOpeningRequest->status === 'draft' && $accountOpeningRequest->submitted_at === null && $canMake;
                                    @endphp
                                    <tr class="{{ $accountOpeningRequest->status === 'draft' ? 'aof-draft' : '' }}">
                                        <td class="ak-c ak-sticky-1 ak-muted" data-label="#">{{ $accountOpeningRequests->firstItem() + $loop->index }}</td>
                                        <td class="ak-sticky-2" data-label="Request">
                                            <a href="{{ route('account-openings.show', $accountOpeningRequest) }}" class="ak-primary-link ak-mono" style="white-space:nowrap">{{ $accountOpeningRequest->request_number }}</a>
                                            <div class="ak-muted ak-hide-compact">{{ $accountOpeningRequest->branch?->code }} · {{ $accountOpeningRequest->branch?->name }}</div>
                                        </td>
                                        <td data-label="Customer">
                                            <div>{{ $customerName($accountOpeningRequest) }}</div>
                                            <div class="ak-muted ak-hide-compact ak-mono">{{ $accountOpeningRequest->isOldEdition() ? 'Old paper form' : 'CIF '.($accountOpeningRequest->customer?->cif_number ?? '—') }}</div>
                                            @if ($listedCnic = $accountOpeningRequest->listedCnic())
                                                <div class="ak-muted ak-hide-compact ak-mono" data-cnic>CNIC {{ $listedCnic }}</div>
                                            @endif
                                        </td>
                                        <td data-label="Form / category">
                                            <div>{{ $accountOpeningRequest->aof_form_type === 'entity' ? 'Entity' : 'Individual' }} <span class="ak-muted" data-form-edition>({{ $accountOpeningRequest->editionLabel() }} form)</span></div>
                                            <div class="ak-muted ak-hide-compact">{{ $accountOpeningRequest->customer?->customerCategory?->name ?? '—' }}</div>
                                        </td>
                                        <td data-label="Account">
                                            @if ($accountOpeningRequest->account)
                                                <div class="ak-mono">{{ $accountOpeningRequest->account->account_number }}</div>
                                                <div class="ak-muted ak-hide-compact" data-account-class>{{ collect([$accountOpeningRequest->account->product?->code, $accountClassNames[$accountOpeningRequest->account->account_class] ?? null])->filter()->implode(' · ') }}</div>
                                            @else
                                                <span class="ak-muted">—</span>
                                            @endif
                                        </td>
                                        <td class="ak-c ak-mono" data-label="Dated">{{ $accountOpeningRequest->request_date?->format('d-m-Y') ?? '—' }}</td>
                                        <td data-label="Status">
                                            <span class="ak-status ak-status-{{ $statusTone[$accountOpeningRequest->status] ?? 'slate' }}"><i aria-hidden="true"></i>{{ $statusNames[$accountOpeningRequest->status] ?? \Illuminate\Support\Str::headline($accountOpeningRequest->status) }}</span>
                                            <x-aof-resubmitted-tag :request="$accountOpeningRequest" />
                                            <x-aof-tat-badge :request="$accountOpeningRequest" />
                                            @php $openInstance = $accountOpeningRequest->workflowInstance; @endphp
                                            @if ($openInstance?->status === 'active' && $openInstance->stage_entered_at)
                                                {{-- Where the case sits now and for how long, from the eager-loaded instance (no extra query). --}}
                                                <div class="ak-muted ak-hide-compact" data-waiting title="Waiting at this stage since {{ $openInstance->stage_entered_at->bank()->format('d-m-Y H:i') }}">{{ $openInstance->stage?->name }} · waiting {{ $openInstance->stage_entered_at->diffForHumans(now(), \Carbon\CarbonInterface::DIFF_ABSOLUTE, true, 1) }}</div>
                                            @endif
                                        </td>
                                        @if ($tab === 'declined')
                                            {{-- The reason, shortened; a long one opens in full (issue #344). --}}
                                            @php $declineReason = trim((string) $accountOpeningRequest->lastDeclineEvent?->reason); @endphp
                                            <td data-label="Why and by whom" data-decline style="min-width:220px; white-space:normal">
                                                @if (mb_strlen($declineReason) > 80)
                                                    <details>
                                                        <summary style="cursor:pointer">{{ \Illuminate\Support\Str::limit($declineReason, 80) }}</summary>
                                                        <div style="margin-top:4px; white-space:pre-line">{{ $declineReason }}</div>
                                                    </details>
                                                @else
                                                    <div>{{ $declineReason !== '' ? $declineReason : '—' }}</div>
                                                @endif
                                                <div class="ak-muted" style="font-size:12px">{{ $accountOpeningRequest->declinedLine() }}</div>
                                            </td>
                                        @endif
                                        <td class="ak-sticky-end print:hidden" data-label="">
                                            <div class="aof-act" x-data="{ open: false, pos: '',
                                                toggle(e) {
                                                    const r = e.currentTarget.getBoundingClientRect();
                                                    const flip = r.bottom + 160 > window.innerHeight;
                                                    this.pos = 'right:' + (window.innerWidth - r.right) + 'px;' + (flip ? 'bottom:' + (window.innerHeight - r.top + 4) + 'px' : 'top:' + (r.bottom + 4) + 'px');
                                                    this.open = ! this.open;
                                                } }" @keydown.escape.window="open = false" @scroll.window="open = false" @resize.window="open = false">
                                                <a href="{{ route('account-openings.show', $accountOpeningRequest) }}" class="ak-btn ak-btn-outline ak-btn-sm aof-view" title="Open {{ $accountOpeningRequest->request_number }}" aria-label="View {{ $accountOpeningRequest->request_number }}">
                                                    <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12s3.75-6.75 9.75-6.75S21.75 12 21.75 12 18 18.75 12 18.75 2.25 12 2.25 12Z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" /></svg>
                                                    View
                                                </a>
                                                <button type="button" class="ak-icon aof-more" @click="toggle($event)" :aria-expanded="open" aria-haspopup="menu" title="More actions" aria-label="More actions for {{ $accountOpeningRequest->request_number }}">
                                                    <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="12" cy="5" r="1.7" /><circle cx="12" cy="12" r="1.7" /><circle cx="12" cy="19" r="1.7" /></svg>
                                                </button>
                                                <div class="aof-menu" role="menu" x-show="open" x-cloak style="display:none" :style="pos" @click.outside="open = false">
                                                    @if ($canMake)
                                                        <a role="menuitem" href="{{ route('account-openings.steps.edit', [$accountOpeningRequest, 'next']) }}" aria-label="Continue {{ $accountOpeningRequest->request_number }}">
                                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m16.86 4.49 2.65 2.65M4 20l4.2-.9 10.9-10.9a1.9 1.9 0 0 0-2.7-2.7L5.5 16.4 4 20Z" /></svg>
                                                            Continue form
                                                        </a>
                                                    @endif
                                                    <x-aof-print-button :request="$accountOpeningRequest" variant="menu" />
                                                    @if ($canDelete)
                                                        <hr>
                                                        <button type="button" role="menuitem" class="is-danger" aria-label="Delete {{ $accountOpeningRequest->request_number }}"
                                                            @click="open = false; $dispatch('open-delete-aof-modal', { url: @js(route('account-openings.destroy', $accountOpeningRequest)), number: @js($accountOpeningRequest->request_number) })">
                                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m14.74 9-.35 9m-4.78 0L9.26 9m9.97-3.21c.34.05.68.11 1.02.17m-1.02-.17L18.16 19.67A2.25 2.25 0 0 1 15.92 21.75H8.08a2.25 2.25 0 0 1-2.24-2.08L4.77 5.79m14.46 0a48.1 48.1 0 0 0-3.48-.4m-12 .57c.34-.06.68-.12 1.02-.17m0 0a48.1 48.1 0 0 1 3.48-.4m7.5 0v-.92c0-1.18-.91-2.16-2.09-2.2a51.96 51.96 0 0 0-3.32 0c-1.18.04-2.09 1.02-2.09 2.2v.92m7.5 0a48.67 48.67 0 0 0-7.5 0" /></svg>
                                                            Delete request
                                                        </button>
                                                    @endif
                                                </div>
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="ak-pager">
                    <p>Showing <b>{{ number_format($accountOpeningRequests->firstItem()) }}–{{ number_format($accountOpeningRequests->lastItem()) }}</b> of <b>{{ number_format($accountOpeningRequests->total()) }}</b> requests</p>
                    <div class="ak-pager-right">
                        <form method="GET" action="{{ route('account-openings.index') }}" class="ak-perpage">
                            @foreach (request()->except(['per_page', 'page']) as $key => $value)
                                @if (is_array($value))
                                    @foreach ($value as $k => $v) <input type="hidden" name="{{ $key }}[{{ $k }}]" value="{{ $v }}"> @endforeach
                                @else
                                    <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                                @endif
                            @endforeach
                            <label for="per_page">Rows per page</label>
                            <select id="per_page" name="per_page" onchange="this.form.submit()">
                                @foreach (\App\Http\Controllers\AccountOpeningController::PER_PAGE as $n)
                                    <option value="{{ $n }}" @selected($perPage === $n)>{{ $n }}</option>
                                @endforeach
                            </select>
                        </form>
                        <div>{{ $accountOpeningRequests->onEachSide(1)->links() }}</div>
                    </div>
                </div>
            @else
                <div class="ak-empty">
                    <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 10.5a6.5 6.5 0 1 1-13 0 6.5 6.5 0 0 1 13 0Z" /></svg>
                    @if ($filters)
                        <h2>No requests match these filters</h2>
                        <p>Pick a wider date range (for example “This month” or “All”), remove a filter, or search with part of a request number, CIF or name.</p>
                        <div style="display:flex; gap:8px; justify-content:center; flex-wrap:wrap">
                            <a href="{{ route('account-openings.index') }}" class="ak-btn ak-btn-outline">Clear all filters</a>
                        </div>
                    @else
                        <h2>No account opening requests yet</h2>
                        <p>Start the first one and the wizard will take you through every section.</p>
                        @if ($canMake)
                            <div style="display:flex; gap:8px; justify-content:center; flex-wrap:wrap">
                                @if ($formsOn['new']) <a href="{{ route('account-openings.create') }}" class="ak-btn ak-btn-primary">＋ New account opening</a> @endif
                                @if ($formsOn['old']) <a href="{{ route('account-openings.create', ['edition' => 'old']) }}" class="ak-btn ak-btn-primary">＋ Old account opening</a> @endif
                            </div>
                        @endif
                    @endif
                </div>
            @endif
        </section>

        {{-- Delete confirmation --}}
        <div class="uf-modal" x-show="confirm.open" x-cloak style="display:none" @keydown.escape.window="confirm.open = false" role="dialog" aria-modal="true" aria-labelledby="aof-del-title">
            <div class="uf-modal-bg" x-show="confirm.open" x-transition.opacity @click="confirm.open = false"></div>
            <div class="uf-modal-box" x-show="confirm.open" x-transition>
                <form method="POST" :action="confirm.url">
                    @csrf
                    @method('DELETE')
                    <div class="uf-modal-body">
                        <span class="uf-modal-icon ak-pill-red" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 3.75h.01" /></svg>
                        </span>
                        <div>
                            <h3 id="aof-del-title" x-text="'Delete ' + confirm.number + '?'"></h3>
                            <p style="margin:8px 0 0; font-size:14px; color:#334155">The captured CIF, account and due diligence records linked to this request will no longer be reachable from here. This cannot be undone.</p>
                        </div>
                    </div>
                    <div class="uf-modal-foot">
                        <button type="button" class="ak-btn ak-btn-outline" @click="confirm.open = false">Cancel</button>
                        <button type="submit" class="ak-btn ak-btn-danger-outline">Delete request</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-app-layout>
