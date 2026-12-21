@php
    $user = auth()->user();
    $filters = array_filter((array) request('filter', []), fn ($v) => $v !== null && $v !== '');
    $sort = (string) request('sort', '-created_at');
    $tab = $filters['schedule'] ?? '';
    $caseFilters = \Illuminate\Support\Arr::except($filters, 'schedule');
    $showFilters = \Illuminate\Support\Arr::except($caseFilters, 'search') || $perPage !== 10;

    $money = fn ($v) => number_format((float) $v, 0);

    // URLs that keep every other query parameter (sort, per_page ...).
    $withFilters = fn (array $f) => request()->fullUrlWithQuery(['filter' => $f ?: null, 'page' => null]);
    $tabUrl = function (string $key) use ($filters, $withFilters) {
        $f = \Illuminate\Support\Arr::except($filters, 'schedule');
        if ($key !== '') {
            $f['schedule'] = $key;
        }

        return $withFilters($f);
    };
    $sortUrl = fn (string $field) => request()->fullUrlWithQuery(['sort' => $sort === $field ? '-'.$field : $field, 'page' => null]);
    $ariaSort = fn (string $field) => $sort === $field ? 'ascending' : ($sort === '-'.$field ? 'descending' : 'none');
    // Arrow only on the sorted column (U+25B2/U+25BC render as text, not emoji).
    $sortMark = fn (string $field) => $sort === $field ? "\u{25B2}" : ($sort === '-'.$field ? "\u{25BC}" : '');

    $chipLabels = [
        'search' => 'Search', 'quota' => 'Quota', 'district_id' => 'District', 'business_name' => 'Business', 'business_type' => 'Business type',
        'date_from' => 'Entered from', 'date_to' => 'Entered to', 'amount_min' => 'Min principal',
        'amount_max' => 'Max principal', 'status' => 'Status', 'branch_id' => 'Branch', 'name' => 'Name', 'cnic' => 'CNIC',
        'application_no' => 'Application', 'district_name' => 'District', 'disbursement' => 'Disbursement', 'disbursed_from' => 'Disbursed from', 'disbursed_to' => 'Disbursed to', 'consent' => 'Consent', 'sub_category' => 'Sub-category',
    ];
    $branchNames = $branches->mapWithKeys(fn ($branch) => [$branch->id => $branch->code.' · '.$branch->name]);
    $districtNames = $districts->pluck('name', 'id');
    $advancedKeys = ['branch_id', 'quota', 'business_name', 'business_type', 'amount_min', 'amount_max', 'disbursement', 'disbursed_from', 'disbursed_to', 'consent', 'sub_category', 'name', 'cnic', 'application_no'];
    $clearFiltersUrl = $withFilters($tab !== '' ? ['schedule' => $tab] : []);
    $withoutDates = \Illuminate\Support\Arr::except($filters, ['date_from', 'date_to']);
    $today = today();
    $quickDates = [
        'Today' => [$today, $today],
        'Yesterday' => [$today->copy()->subDay(), $today->copy()->subDay()],
        'This week' => [$today->copy()->startOfWeek(), $today],
        'This month' => [$today->copy()->startOfMonth(), $today],
        'Last 30 days' => [$today->copy()->subDays(29), $today],
        'All dates' => [null, null],
    ];

    $pagePrincipal = $aksics->sum(fn ($a) => (float) $a->principal_amount);
    $pageMarkup = $aksics->sum(fn ($a) => (float) $a->total_interest);
    $isSuperAdmin = $user?->hasRole('super-admin');
    // Feature switches from config/aksic.php (.env AKSIC_EXCEL_IMPORT / AKSIC_EXCEL_EXPORT / AKSIC_DEMO_DATA, off by default).
    $canImport = config('aksic.excel_import') && $user?->can('import aksics');
    $canExport = (bool) config('aksic.excel_export');
    $canDemo = config('aksic.demo_data') && app()->isLocal() && $isSuperAdmin;
    // Bulk approve / reject: Pending cases only, so not on the Approved / Rejected tabs.
    $canBulk = $user?->can('approve aksics') && in_array($tab, ['', 'pending'], true);
    $pagePendingIds = $aksics->getCollection()->where('status', 'Pending')->pluck('id')->values();
    $matchingPending = (int) $stats['pending'];
@endphp

<x-app-layout>
    {{-- ============================ Page header ============================ --}}
    <x-slot name="header">
        <div class="ak-head">
            <div>
                <h1 class="ak-title">AKSIC Loan Cases</h1>
                @if ($office['level'] !== 'all')
                    <p class="ak-sub">Viewing: {{ $office['label'] }}</p>
                @endif
            </div>

            <div class="ak-head-actions">
                @can('create aksics')
                    <a href="{{ route('aksic.create') }}" class="nexus-toolbar-action nexus-toolbar-primary">
                        <span aria-hidden="true">＋</span> New case
                    </a>
                @endcan

                <x-filter-toggle id="aksic-filter-toggle" panel="aksic-list-filters" :open="$showFilters" />
                <x-urdu-help.button />
                <a href="{{ route('aksic.help') }}" class="nexus-toolbar-action" aria-label="AKSIC guide with screenshots" title="AKSIC guide (Urdu, with screenshots)">
                    <svg aria-hidden="true" class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M12 6.04A9 9 0 0 0 6 3.75c-1.05 0-2.06.18-3 .51v14.25A9 9 0 0 1 6 18c2.3 0 4.41.87 6 2.29m0-14.25a9 9 0 0 1 6-2.29c1.05 0 2.06.18 3 .51v14.25A9 9 0 0 0 18 18a9 9 0 0 0-6 2.29m0-14.25v14.25" /></svg>
                </a>
                <button type="button" class="nexus-toolbar-action" onclick="window.location.reload()" aria-label="Refresh" title="Refresh">
                    <svg aria-hidden="true" class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M20 7v5h-5M4 17v-5h5m11 0a8 8 0 0 0-14-5m-2 5a8 8 0 0 0 14 5" />
                    </svg>
                </button>
                <a href="{{ route('workspace.index') }}" class="nexus-toolbar-action" aria-label="Back to Workspace" title="Back to Workspace">
                    <svg aria-hidden="true" class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                        <path d="m10 6-6 6 6 6m-6-6h16" />
                    </svg>
                </a>

                {{-- Secondary: reports & modules --}}
                <div class="ak-menu" x-data="{ open: false }" @keydown.escape.window="open = false" @click.outside="open = false">
                    <button type="button" class="nexus-toolbar-action px-4 text-sm font-medium" @click="open = !open" :aria-expanded="open" aria-haspopup="true">
                        Reports <span aria-hidden="true">▾</span>
                    </button>
                    <div class="ak-menu-list" x-show="open" x-cloak x-transition.opacity>
                        @if (\App\Support\AksicReports::visibleTo(auth()->user()) !== []) <a href="{{ route('reports.aksic.index') }}">All AKSIC reports</a> @endif
                        @can('view aksic budget') <a href="{{ route('aksic-budgets.index') }}">Markup budget</a> @endcan
                        @can('view aksic claims') <a href="{{ route('aksic-claims.index') }}">Claims</a> @endcan
                        @foreach (['rules-loans', 'upcoming-schedule', 'overdue', 'claim-reconciliation'] as $reportKey)
                            @can(\App\Support\AksicReports::REPORTS[$reportKey]['permission'])
                                <a href="{{ route(\App\Support\AksicReports::route($reportKey)) }}">{{ \App\Support\AksicReports::REPORTS[$reportKey]['title'] }}</a>
                            @endcan
                        @endforeach
                    </div>
                </div>

                {{-- Secondary: Excel --}}
                @if ($canImport || $canDemo)
                    <div class="ak-menu" x-data="{ open: false }" @keydown.escape.window="open = false" @click.outside="open = false">
                        <button type="button" class="nexus-toolbar-action px-4 text-sm font-medium" @click="open = !open" :aria-expanded="open" aria-haspopup="true">
                            Import <span aria-hidden="true">▾</span>
                        </button>
                        <div class="ak-menu-list" x-show="open" x-cloak x-transition.opacity>
                            @if ($canImport)
                                <button type="button" @click="open = false; $dispatch('open-import-aksic-modal')">Import from Excel…</button>
                                <a href="{{ route('aksic.template') }}">Download Excel template</a>
                                <a href="{{ route('aksic-imports.index') }}">Import history</a>
                            @endif
                            @if ($canDemo)
                                <form method="POST" action="{{ route('aksic.demo-data') }}" onsubmit="this.querySelector('button').disabled = true; this.querySelector('button').textContent = 'Creating demo cases…';">
                                    @csrf
                                    <input type="hidden" name="count" value="520">
                                    <button type="submit" style="border-top:1px solid #e2e8f0; margin-top:4px">Local only: replace demo cases (520)</button>
                                </form>
                                <form method="POST" action="{{ route('aksic.demo-data') }}">
                                    @csrf
                                    <input type="hidden" name="count" value="0">
                                    <button type="submit">Local only: remove demo cases</button>
                                </form>
                            @endif
                        </div>
                    </div>
                @endif

                @if ($canExport)
                    <a href="{{ route('aksic.export', request()->only(['filter', 'sort'])) }}" class="nexus-toolbar-action"
                        aria-label="Export to Excel (CSV)" title="Export to Excel (CSV)">
                        <svg aria-hidden="true" class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M12 3v12m-4-4 4 4 4-4M5 16v4h14v-4" />
                        </svg>
                    </a>
                @endif
                <button type="button" class="nexus-toolbar-action" onclick="window.print()" aria-label="Print" title="Print">
                    <svg aria-hidden="true" class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M6 9V3h12v6M6 18H4a1 1 0 0 1-1-1v-6a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v6a1 1 0 0 1-1 1h-2M6 14h12v7H6z" />
                    </svg>
                </button>
            </div>
        </div>
    </x-slot>

    <x-aksic-help page="cases" />

    @include('aksics._ui-style')
    <style>
        @page { size: A4 landscape; margin: 10mm; }

        .aksic-filter-grid { display: grid; gap: 12px; align-items: end; }
        #aksic-list-filters .ak-field { min-width: 0; }
        #aksic-list-filters .ak-field :is(input, select) { min-width: 0; height: 42px; background-color: #f0f0f3; }
        #aksic-list-filters .select2-container { width: 100% !important; }
        #aksic-list-filters .select2-selection--single {
            display: flex; align-items: center; height: 42px; margin: 0; padding: 0 30px 0 12px;
            border: 1px solid var(--ak-border); border-radius: 8px; background: #f0f0f3; box-shadow: none;
        }
        #aksic-list-filters .select2-selection__rendered { min-width: 0; flex: 1; font-size: .875rem; }
        #aksic-list-filters .select2-selection__arrow { top: 50% !important; transform: translateY(-50%); }
        #aksic-list-filters .select2-selection--single:focus-visible {
            outline: 2px solid var(--nexus-navy); outline-offset: 2px;
        }
        #aksic-list-filters .ak-btn-sm { border-radius: 999px; }

        @media (pointer: coarse) {
            #aksic-list-filters .ak-field input,
            #aksic-list-filters .select2-selection__rendered { font-size: 1rem; }
            #aksic-list-filters .ak-btn-sm { min-height: 36px; }
        }
        .aksic-list-empty { padding-block: clamp(3rem, 8vw, 5rem); }
        .aksic-list-empty h2 { font-size: 1.25rem; letter-spacing: -.02em; }
        .aksic-list-empty h2 + a { margin-top: 16px; }

        @media (min-width: 640px) {
            .aksic-filter-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }

        @media (min-width: 1150px) {
            .aksic-filter-grid { grid-template-columns: repeat(2, minmax(0, 1fr)) minmax(0, 1.5fr) minmax(0, .6fr) auto; }
        }
    </style>

    <div class="ak-page">
        {{-- Printed report header (Ctrl+P): title, office, filters and totals; hidden on screen --}}
        <div class="ak-print-head">
            <div class="ak-print-bank">The Bank of Azad Jammu &amp; Kashmir</div>
            <div class="ak-print-title">AKSIC Loan Cases &mdash; PM Youth Loan Scheme</div>
            <table class="ak-print-meta">
                <tr><th>Office</th><td>{{ $office['label'] }}</td><th>Printed</th><td>{{ now()->format('d.m.Y H:i') }} by {{ $user?->name }}</td></tr>
                <tr><th>Filters</th><td colspan="3">
                    @php
                        $printFilters = collect($filters)->map(function ($value, $key) use ($chipLabels, $districtNames, $branchNames) {
                            if ($key === 'schedule') {
                                return 'Status: '.match ($value) { 'generated' => 'Approved', 'rejected' => 'Rejected', default => 'Pending approval' };
                            }
                            $shown = match ($key) {
                                'district_id' => $districtNames[$value] ?? $value,
                                'branch_id' => $branchNames[$value] ?? $value,
                                default => $value,
                            };

                            return ($chipLabels[$key] ?? \Illuminate\Support\Str::headline($key)).': '.$shown;
                        })->values();
                    @endphp
                    {{ $printFilters->isEmpty() ? 'None (all cases)' : $printFilters->implode(' · ') }}
                </td></tr>
                <tr><th>Rows</th><td>{{ number_format($aksics->firstItem() ?? 0) }}–{{ number_format($aksics->lastItem() ?? 0) }} of {{ number_format($aksics->total()) }} cases</td>
                    <th>Sorted by</th><td>{{ ltrim($sort, '-') === 'created_at' ? 'Date entered' : \Illuminate\Support\Str::headline(ltrim($sort, '-')) }} ({{ str_starts_with($sort, '-') ? 'descending' : 'ascending' }})</td></tr>
            </table>
        </div>

        {{-- ============================ Messages ============================ --}}
        <x-status-message />
        @if ($errors->any())
            <div class="ak-alert ak-alert-error" role="alert">{{ $errors->first() }}</div>
        @endif
        @if (session('bulk_skipped'))
            <div class="ak-alert ak-alert-warn" role="status">
                <b>{{ number_format(session('bulk_skipped_total')) }} case(s) not approved:</b>
                <ul>
                    @foreach (array_slice(session('bulk_skipped'), 0, 20) as $skippedCase)
                        <li>{{ $skippedCase['case'] }} — {{ $skippedCase['reason'] }}</li>
                    @endforeach
                </ul>
                @if (session('bulk_skipped_total') > 20)
                    <p>…and {{ number_format(session('bulk_skipped_total') - 20) }} more.</p>
                @endif
            </div>
        @endif
        @if (session('import_errors'))
            <div class="ak-alert ak-alert-warn" role="status">
                <b>Import skipped {{ count(session('import_errors')) }} row(s).</b>
                <ul>
                    @foreach (array_slice(session('import_errors'), 0, 10) as $importError)
                        <li>{{ $importError }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form id="aksic-list-filters" data-filter-panel method="GET" action="{{ route('aksic.index') }}"
            class="nexus-filter-surface print:hidden p-4 sm:p-5" @if (! $showFilters) hidden @endif
            x-data="{ busy: false }" @submit="busy = true" @pageshow.window="busy = false">
            @if ($tab !== '') <input type="hidden" name="filter[schedule]" value="{{ $tab }}"> @endif
            @if (request('sort')) <input type="hidden" name="sort" value="{{ request('sort') }}"> @endif
            @foreach (\Illuminate\Support\Arr::except($caseFilters, ['search', 'district_id', 'date_from', 'date_to', ...$advancedKeys]) as $key => $value)
                <input type="hidden" name="filter[{{ $key }}]" value="{{ $value }}">
            @endforeach

            <div class="aksic-filter-grid">
                <div class="ak-field">
                    <label for="f_from">Entered from</label>
                    <input id="f_from" type="date" name="filter[date_from]" value="{{ $filters['date_from'] ?? '' }}">
                </div>
                <div class="ak-field">
                    <label for="f_to">Entered to</label>
                    <input id="f_to" type="date" name="filter[date_to]" value="{{ $filters['date_to'] ?? '' }}">
                </div>
                <div class="ak-field">
                    <label for="f_district">District</label>
                    <select id="f_district" name="filter[district_id]" class="select2" data-placeholder="All districts">
                        <option value="">All districts</option>
                        @foreach ($districts as $district)
                            <option value="{{ $district->id }}" @selected((string) ($filters['district_id'] ?? '') === (string) $district->id)>{{ $district->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="ak-field">
                    <label for="per_page">Rows</label>
                    <select id="per_page" name="per_page" class="select2" data-minimum-results-for-search="-1">
                        @foreach (\App\Http\Controllers\AksicController::PER_PAGE as $n)
                            <option value="{{ $n }}" @selected($perPage === $n)>{{ $n }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="flex flex-wrap gap-2">
                    <button type="submit" class="nexus-toolbar-action nexus-toolbar-primary" :disabled="busy">
                        <span x-show="!busy">Apply</span><span x-show="busy" x-cloak>Applying…</span>
                    </button>
                </div>
            </div>

            <div id="ak-advanced" class="mt-4 grid min-w-0 grid-cols-1 gap-3 border-t border-gray-200 pt-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                <div class="ak-field">
                    <label for="f_branch">Branch</label>
                    <select id="f_branch" name="filter[branch_id]">
                        <option value="">All accessible branches</option>
                        @foreach ($branchNames as $id => $label)
                            <option value="{{ $id }}" @selected((string) ($filters['branch_id'] ?? '') === (string) $id)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="ak-field">
                    <label for="f_quota">Quota</label>
                    <select id="f_quota" name="filter[quota]" class="select2" data-placeholder="All quotas">
                        <option value="">All quotas</option>
                        @foreach (['Male', 'Female', 'Disabled', 'Special Person', 'Transgender'] as $quota)
                            <option value="{{ $quota }}" @selected(($filters['quota'] ?? '') === $quota)>{{ $quota }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="ak-field">
                    <label for="f_business">Business name</label>
                    <input id="f_business" type="text" name="filter[business_name]" value="{{ $filters['business_name'] ?? '' }}">
                </div>
                <div class="ak-field">
                    <label for="f_business_type">Business type</label>
                    <select id="f_business_type" name="filter[business_type]">
                        <option value="">All business types</option>
                        @foreach (['Existing', 'New'] as $businessType)
                            <option value="{{ $businessType }}" @selected(($filters['business_type'] ?? '') === $businessType)>{{ $businessType }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="ak-field">
                    <label for="f_disbursement">Disbursement</label>
                    <select id="f_disbursement" name="filter[disbursement]">
                        <option value="">Disbursed and not disbursed</option>
                        <option value="pending" @selected(($filters['disbursement'] ?? '') === 'pending')>Not disbursed yet</option>
                        <option value="done" @selected(($filters['disbursement'] ?? '') === 'done')>Disbursed</option>
                    </select>
                </div>
                <div class="ak-field">
                    <label for="f_disbursed_from">Disbursed from</label>
                    <input id="f_disbursed_from" type="date" name="filter[disbursed_from]" value="{{ $filters['disbursed_from'] ?? '' }}">
                </div>
                <div class="ak-field">
                    <label for="f_disbursed_to">Disbursed to</label>
                    <input id="f_disbursed_to" type="date" name="filter[disbursed_to]" value="{{ $filters['disbursed_to'] ?? '' }}">
                </div>
                <div class="ak-field">
                    <label for="f_consent">Consent</label>
                    <select id="f_consent" name="filter[consent]">
                        <option value="">Any</option>
                        <option value="yes" @selected(($filters['consent'] ?? '') === 'yes')>Consent given</option>
                        <option value="missing" @selected(($filters['consent'] ?? '') === 'missing')>Consent missing</option>
                    </select>
                </div>
                <div class="ak-field">
                    <label for="f_sub_category">Sub-category</label>
                    <select id="f_sub_category" name="filter[sub_category]">
                        <option value="">Any</option>
                        <option value="set" @selected(($filters['sub_category'] ?? '') === 'set')>Sub-category set</option>
                        <option value="missing" @selected(($filters['sub_category'] ?? '') === 'missing')>Sub-category missing</option>
                    </select>
                </div>
                <div class="ak-field">
                    <label for="f_cnic">CNIC</label>
                    <input id="f_cnic" type="text" name="filter[cnic]" value="{{ $filters['cnic'] ?? '' }}">
                </div>
                <div class="ak-field">
                    <label for="f_min">Min principal (Rs)</label>
                    <input id="f_min" type="number" min="0" step="0.01" inputmode="decimal" name="filter[amount_min]" value="{{ $filters['amount_min'] ?? '' }}">
                </div>
                <div class="ak-field">
                    <label for="f_max">Max principal (Rs)</label>
                    <input id="f_max" type="number" min="0" step="0.01" inputmode="decimal" name="filter[amount_max]" value="{{ $filters['amount_max'] ?? '' }}">
                </div>
            </div>

            <div class="mt-4 flex flex-wrap items-center gap-2" role="group" aria-label="Quick dates">
                <span class="text-sm text-gray-600">Quick dates</span>
                @foreach ($quickDates as $label => [$from, $to])
                    @php
                        $dates = array_filter(['date_from' => $from?->toDateString(), 'date_to' => $to?->toDateString()]);
                        $active = ($filters['date_from'] ?? null) === ($dates['date_from'] ?? null)
                            && ($filters['date_to'] ?? null) === ($dates['date_to'] ?? null);
                    @endphp
                    <a href="{{ $withFilters($withoutDates + $dates) }}" @if ($active) aria-current="true" @endif
                        class="ak-btn ak-btn-sm {{ $active ? 'ak-btn-primary' : 'ak-btn-outline' }} rounded-full">{{ $label }}</a>
                @endforeach
                @if ($caseFilters)
                    <a href="{{ $clearFiltersUrl }}" class="ak-btn ak-btn-sm ak-btn-danger-outline rounded-full">Clear filters</a>
                @endif
            </div>
        </form>

        <section class="ak-card" aria-label="Loan cases"
            @if ($canBulk)
                x-data="{
                    selected: [],
                    pageIds: @js($pagePendingIds),
                    matching: false,
                    confirming: null,
                    get allOnPage() { return this.pageIds.length > 0 && this.pageIds.every(id => this.selected.includes(id)); },
                    get count() { return this.matching ? {{ $matchingPending }} : this.selected.length; },
                    togglePage(on) { this.selected = on ? [...this.pageIds] : []; this.matching = false; },
                }"
            @endif
        >
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-100 px-4 py-3 print:hidden">
                <div class="ak-tabs !m-0 !max-w-full" role="group" aria-label="Case status">
                    @foreach (['' => ['All', $stats['cases']], 'pending' => ['Pending approval', $stats['pending']], 'generated' => ['Approved', $stats['generated']], 'rejected' => ['Rejected', $stats['rejected']]] as $key => [$label, $count])
                        <a href="{{ $tabUrl($key) }}" @if ($tab === $key) aria-current="page" @endif class="ak-tab {{ $tab === $key ? 'is-active' : '' }}">
                            {{ $label }} <span class="ak-count">{{ number_format($count) }}</span>
                        </a>
                    @endforeach
                </div>

                <div class="flex min-w-0 grow basis-full items-center gap-2 sm:max-w-sm sm:basis-60">
                    <label for="f_search" class="sr-only">Search loan cases</label>
                    <input id="f_search" type="search" name="filter[search]" form="aksic-list-filters"
                        value="{{ $filters['search'] ?? '' }}" autocomplete="off" placeholder="CNIC, application, account or name"
                        class="min-h-[40px] min-w-0 flex-1 rounded-full border-gray-200 bg-gray-100 px-4 text-sm focus:border-blue-600 focus:bg-white focus:ring-blue-600">
                    <button type="submit" form="aksic-list-filters" class="nexus-toolbar-action" aria-label="Search loan cases" title="Search loan cases">
                        <svg aria-hidden="true" class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" d="m21 21-4.35-4.35M17 10.5a6.5 6.5 0 1 1-13 0 6.5 6.5 0 0 1 13 0Z" />
                        </svg>
                    </button>
                </div>
            </div>

            {{-- Bulk actions: a bar slides up once a Pending case is ticked --}}
            @if ($canBulk)
                <form method="POST" action="{{ route('aksic.bulk') }}" x-show="count > 0" x-cloak
                    x-transition:enter="transition ease-out duration-300" x-transition:enter-start="opacity-0 translate-y-6" x-transition:enter-end="opacity-100 translate-y-0"
                    x-transition:leave="transition ease-in duration-200" x-transition:leave-start="opacity-100 translate-y-0" x-transition:leave-end="opacity-0 translate-y-6"
                    class="ak-bulk print:hidden"
                    x-data="{ busy: false }" @submit="busy = true">
                    @csrf
                    <input type="hidden" name="action" :value="confirming">
                    <input type="hidden" name="scope" :value="matching ? 'matching' : 'selected'">
                    <template x-if="!matching">
                        <div><template x-for="id in selected" :key="id"><input type="hidden" name="ids[]" :value="id"></template></div>
                    </template>
                    <template x-if="matching">
                        <div>
                            @foreach ($filters as $key => $value)
                                <input type="hidden" name="filter[{{ $key }}]" value="{{ $value }}">
                            @endforeach
                        </div>
                    </template>

                    <div class="ak-bulk-row">
                        <span class="ak-bulk-count" x-text="count.toLocaleString()"></span>
                        <p class="ak-bulk-text" role="status">
                            pending <span x-text="count === 1 ? 'case' : 'cases'"></span> selected
                            @if ($matchingPending > $pagePendingIds->count())
                                <button type="button" class="ak-bulk-link" x-show="allOnPage && !matching" @click="matching = true">
                                    Select all {{ number_format($matchingPending) }} pending cases matching the filters
                                </button>
                            @endif
                            <button type="button" class="ak-bulk-link" x-show="matching" @click="togglePage(false)">Clear selection</button>
                        </p>

                        <div class="ak-bulk-actions" x-show="!confirming">
                            <button type="button" class="ak-pill ak-pill-primary" @click="confirming = 'approve'">Approve selected</button>
                            <button type="button" class="ak-pill ak-pill-danger" @click="confirming = 'reject'">Reject selected</button>
                            <button type="button" class="ak-pill ak-pill-ghost" x-show="!matching" @click="togglePage(false)" aria-label="Clear selection">Clear</button>
                        </div>
                    </div>

                    <div class="ak-bulk-confirm" x-show="confirming" x-cloak x-transition.opacity>
                        <p class="w-full text-sm font-semibold">
                            <span x-text="confirming === 'approve' ? 'Approve' : 'Reject'"></span>
                            <span x-text="count.toLocaleString()"></span> <span x-text="count === 1 ? 'case' : 'cases'"></span>?
                            <span class="font-normal text-gray-500" x-show="confirming === 'approve'">Cases that fail the approval rules (sub-category, site visit, loan fields, markup budget) are skipped and listed.</span>
                        </p>
                        <div class="ak-field min-w-0 w-full" x-show="confirming === 'reject'">
                            <label for="bulk_reason">Reason for rejection</label>
                            <textarea id="bulk_reason" name="reason" rows="2" maxlength="1000" :required="confirming === 'reject'" :disabled="confirming !== 'reject'"
                                class="w-full rounded-xl border-gray-300 text-sm"></textarea>
                        </div>
                        <div class="ak-bulk-actions">
                            <button type="submit" class="ak-pill" :class="confirming === 'reject' ? 'ak-pill-danger-solid' : 'ak-pill-primary'" :disabled="busy">
                                <span x-show="!busy">Confirm</span><span x-show="busy" x-cloak>Working…</span>
                            </button>
                            <button type="button" class="ak-pill ak-pill-ghost" @click="confirming = null" :disabled="busy">Cancel</button>
                        </div>
                    </div>
                </form>
            @endif

            {{-- Table --}}
            @if ($aksics->count() > 0)
                <div class="ak-table-wrap">
                    <div class="ak-dt-scroll" tabindex="0" aria-label="AKSIC cases table, scrolls sideways on small screens">
                        <table class="ak-dt">
                            <caption class="sr-only">AKSIC loan cases, {{ $aksics->total() }} results</caption>
                            <thead>
                                <tr>
                                    @if ($canBulk)
                                        <th scope="col" class="ak-c print:hidden">
                                            <input type="checkbox" class="ak-check" title="Select all pending cases on this page" aria-label="Select every pending case on this page" :checked="allOnPage" :disabled="pageIds.length === 0" @change="togglePage($event.target.checked)">
                                        </th>
                                    @endif
                                    <th scope="col" class="ak-c ak-sticky-1">#</th>
                                    <th scope="col" class="ak-sticky-2" aria-sort="{{ $ariaSort('name') }}"><a href="{{ $sortUrl('name') }}">Applicant <span aria-hidden="true">{{ $sortMark('name') }}</span></a></th>
                                    <th scope="col">Status</th>
                                    <th scope="col" aria-sort="{{ $ariaSort('application_no') }}"><a href="{{ $sortUrl('application_no') }}">Application / A/c <span aria-hidden="true">{{ $sortMark('application_no') }}</span></a></th>
                                    <th scope="col">Branch / District</th>
                                    <th scope="col" class="ak-num" aria-sort="{{ $ariaSort('principal_amount') }}"><a href="{{ $sortUrl('principal_amount') }}">Loan (Rs) <span aria-hidden="true">{{ $sortMark('principal_amount') }}</span></a></th>
                                    <th scope="col" class="ak-c" aria-sort="{{ $ariaSort('disbursement_date') }}"><a href="{{ $sortUrl('disbursement_date') }}">Disbursed <span aria-hidden="true">{{ $sortMark('disbursement_date') }}</span></a></th>
                                    <th scope="col" class="ak-num ak-secondary" aria-sort="{{ $ariaSort('total_interest') }}"><a href="{{ $sortUrl('total_interest') }}">Markup (Rs) <span aria-hidden="true">{{ $sortMark('total_interest') }}</span></a></th>
                                    <th scope="col" class="ak-c ak-secondary">Quota</th>
                                    <th scope="col" class="ak-c ak-sticky-end print:hidden"><span class="sr-only">Actions</span></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($aksics as $aksic)
                                    @php
                                        $approved = $aksic->status === 'Approved';
                                        $hasSchedule = $aksic->amortizations_count > 0;
                                        $canModify = ! $hasSchedule || $isSuperAdmin;
                                    @endphp
                                    <tr>
                                        @if ($canBulk)
                                            <td class="ak-c print:hidden" data-label="Select">
                                                @if ($aksic->status === 'Pending')
                                                    <input type="checkbox" value="{{ $aksic->id }}" x-model="selected" @change="matching = false" class="ak-check" aria-label="Select case of {{ $aksic->name }}">
                                                @endif
                                            </td>
                                        @endif
                                        <td class="ak-c ak-sticky-1 ak-muted" data-label="#">{{ $aksics->firstItem() + $loop->index }}</td>
                                        <td data-label="Applicant" class="ak-sticky-2">
                                            <a href="{{ route('aksic.show', $aksic) }}" class="ak-primary-link">{{ $aksic->name }}</a>
                                            @if ($aksic->father_name) <div class="ak-muted ak-hide-compact">S/o, D/o {{ $aksic->father_name }}</div> @endif
                                            <div class="ak-muted ak-mono">{{ $aksic->cnic }}</div>
                                        </td>
                                        <td data-label="Status">
                                            @if ($approved)
                                                <span class="ak-status ak-status-green"><i aria-hidden="true"></i>Approved</span>
                                                <div class="ak-muted ak-hide-compact">{{ $hasSchedule ? $aksic->amortizations_count.' instalments' : 'Schedule missing' }}</div>
                                            @elseif ($aksic->status === 'Rejected')
                                                <span class="ak-status ak-status-red"><i aria-hidden="true"></i>Rejected</span>
                                                @if ($aksic->rejection_reason) <div class="ak-muted ak-hide-compact" title="{{ $aksic->rejection_reason }}">{{ \Illuminate\Support\Str::limit($aksic->rejection_reason, 40) }}</div> @endif
                                            @else
                                                <span class="ak-status ak-status-amber"><i aria-hidden="true"></i>Pending</span>
                                                <div class="ak-muted ak-hide-compact">{{ blank($aksic->disbursement_date) ? 'yet to be disbursed' : 'awaiting approval' }}</div>
                                            @endif
                                        </td>
                                        <td data-label="Application / A/c">
                                            <div class="ak-mono">{{ $aksic->application_no ?: '—' }}</div>
                                            <div class="ak-muted ak-mono">A/c {{ $aksic->account_no ?: '—' }}</div>
                                        </td>
                                        <td data-label="Branch / District">
                                            <div>{{ $aksic->branch ? $aksic->branch->code.' · '.$aksic->branch->name : '—' }}</div>
                                            <div class="ak-muted">{{ $aksic->district_name ?? $aksic->district?->name ?? '—' }}</div>
                                        </td>
                                        <td class="ak-num" data-label="Loan (Rs)">
                                            <div class="ak-strong">{{ number_format((float) $aksic->principal_amount, 0) }}</div>
                                            <div class="ak-muted">{{ $aksic->total_rate === null ? '—' : number_format((float) $aksic->total_rate, 2).'%' }} · {{ $aksic->tenure ? $aksic->tenure.' mo' : '—' }}</div>
                                        </td>
                                        <td class="ak-c ak-mono" data-label="Disbursed">{{ \App\Support\AksicDate::display($aksic->disbursement_date, 'Not disbursed') }}</td>
                                        <td class="ak-num ak-secondary" data-label="Markup (Rs)">{{ $aksic->total_interest === null ? '—' : number_format((float) $aksic->total_interest, 0) }}</td>
                                        <td class="ak-c ak-secondary" data-label="Quota">
                                            {{ $aksic->quota ?? '—' }}
                                            @if ($aksic->gender && $aksic->gender !== $aksic->quota) <div class="ak-muted">{{ $aksic->gender }}</div> @endif
                                        </td>
                                        <td class="ak-sticky-end print:hidden" data-label="">
                                            {{-- Icons only: approval happens on the case page (View), after reading the case --}}
                                            <div class="ak-actions">
                                                <a href="{{ $approved ? route('aksic.show', $aksic) : route('aksic.show', ['aksic' => $aksic, 'nav' => 'pending']) }}" class="ak-icon ak-icon-view" title="{{ $approved ? 'View case' : 'View & approve case' }}" aria-label="View case of {{ $aksic->name }}">
                                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12s3.75-6.75 9.75-6.75S21.75 12 21.75 12 18 18.75 12 18.75 2.25 12 2.25 12Z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" /></svg>
                                                </a>
                                                <a href="{{ route('aksic.print', $aksic) }}" target="_blank" rel="noopener" class="ak-icon" title="Print case sheet" aria-label="Print case sheet for {{ $aksic->name }}">
                                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9V3h12v6M6 18H4a1 1 0 0 1-1-1v-6a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v6a1 1 0 0 1-1 1h-2M6 14h12v7H6z" /></svg>
                                                </a>
                                                <span class="ak-slot">
                                                    @if ($canModify)
                                                        @can('edit aksics')
                                                            <a href="{{ route('aksic.edit', $aksic) }}" class="ak-icon" title="Edit case" aria-label="Edit case of {{ $aksic->name }}">
                                                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="m16.86 4.49 2.65 2.65M4 20l4.2-.9 10.9-10.9a1.9 1.9 0 0 0-2.7-2.7L5.5 16.4 4 20Z" /></svg>
                                                            </a>
                                                        @endcan
                                                    @endif
                                                </span>
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot>
                                <tr>
                                    <td colspan="{{ $canBulk ? 6 : 5 }}" class="ak-foot-label">This page ({{ $aksics->count() }} {{ \Illuminate\Support\Str::plural('case', $aksics->count()) }})</td>
                                    <td class="ak-num">{{ $money($pagePrincipal) }}</td>
                                    <td></td>
                                    <td class="ak-num ak-secondary">{{ $money($pageMarkup) }}</td>
                                    <td class="ak-secondary"></td>
                                    <td class="ak-sticky-end"></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>

                {{-- Pagination --}}
                <div class="ak-pager">
                    <p>Showing <b>{{ number_format($aksics->firstItem()) }}–{{ number_format($aksics->lastItem()) }}</b> of <b>{{ number_format($aksics->total()) }}</b> cases</p>
                    <div>{{ $aksics->onEachSide(1)->links() }}</div>
                </div>
            @else
                <div class="ak-empty aksic-list-empty">
                    <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 10.5a6.5 6.5 0 1 1-13 0 6.5 6.5 0 0 1 13 0Z" /></svg>
                    @if ($filters)
                        <h2>No cases match these filters</h2>
                        <p>Try a wider date range or clear the filters.</p>
                        <a href="{{ route('aksic.index') }}" class="ak-btn ak-btn-outline">Clear all filters</a>
                    @else
                        <h2>No AKSIC cases yet</h2>
                    @endif
                </div>
            @endif
        </section>
    </div>

    @push('modals')
        @if ($canImport)
            @include('aksics._import-modal')
        @endif
    @endpush
</x-app-layout>
