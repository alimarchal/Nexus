{{--
    Account opening analytics: /workspace/account-openings/analytics/{new|old}
    Two dashboards as tabs, one for the new (digital) form and one for the old (printed) form. The most important
    numbers come first (KPIs, then the pipeline), then trends, offices, speed, quality and the account mix.
    Only requests the user may see are counted (own branch, own region or the whole bank). Filters are filter[...].
--}}
@php
    $isNew = $edition === 'new';
    $k = $data['kpis'];
    $num = fn ($v) => $v === null ? '–' : number_format($v);
    $hrs = fn ($v) => $v === null ? '–' : ($v >= 48 ? number_format($v / 24, 1).' d' : number_format($v, 1).' h');
    $tabUrl = fn (string $e) => route('account-openings.analytics', array_filter(['edition' => $e, 'filter' => \Illuminate\Support\Arr::except($filters, ['product_id', 'category_id']) ?: null]));
    $listUrl = fn (array $extra = []) => route('account-openings.index', ['filter' => array_filter(array_merge(['form_edition' => $edition], \Illuminate\Support\Arr::only($filters, ['branch_id', 'region_id', 'aof_form_type']), $extra))]);
    $chipLabels = ['from' => 'From', 'to' => 'To', 'region_id' => 'Region', 'branch_id' => 'Branch', 'aof_form_type' => 'Form', 'status' => 'Status',
        'product_id' => 'Product', 'category_id' => 'Category', 'maker_id' => 'Maker', 'returned' => 'Returned'];
    $chipValue = fn (string $key, string $value) => match ($key) {
        'region_id' => $options['regions']->firstWhere('id', (int) $value)?->name ?? $value,
        'branch_id' => ($b = $options['branches']->firstWhere('id', (int) $value)) ? trim(($b->code ? $b->code.' - ' : '').$b->name) : $value,
        'aof_form_type' => $value === 'entity' ? 'Government / Company / NGO' : 'Individual / Joint / Sole',
        'status' => \App\Services\AccountOpeningAnalytics::STATUSES[$value] ?? $value,
        'product_id' => $options['products']->firstWhere('id', $value)?->name ?? $value,
        'category_id' => $options['categories']->firstWhere('id', $value)?->name ?? $value,
        'maker_id' => $options['makers']->firstWhere('id', (int) $value)?->name ?? $value,
        'returned' => 'Returned at least once',
        default => $value,
    };
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="ak-head">
            <div>
                <nav class="ak-crumbs" aria-label="Breadcrumb">
                    <a href="{{ route('workspace.index') }}">Workspace</a><span aria-hidden="true">›</span>
                    <a href="{{ route('account-openings.index') }}">Account opening</a><span aria-hidden="true">›</span><span>Analytics</span>
                </nav>
                <h1 class="ak-title">Account opening analytics</h1>
                <p class="ak-sub">{{ $isNew ? 'New (digital) form' : 'Old (printed) form' }} &middot; only the requests you are allowed to see &middot; {{ number_format($data['count']) }} {{ \Illuminate\Support\Str::plural('request', $data['count']) }} match the filters</p>
            </div>
            <div class="ak-head-actions">
                <x-help.button :topic="'analytics'" />
                <x-filter-toggle panel="aa-filters" :open="(bool) $filters" />
                <a href="{{ route('account-openings.index') }}" class="ak-btn ak-btn-outline"><span aria-hidden="true">←</span> Requests</a>
            </div>
        </div>
    </x-slot>

    <x-help.window :guide="'account-opening-'.$edition" :topic="'analytics'" />

    @include('settings.partials.ui-style')

    <style>
        .aa-page { --s1: #2a78d6; --s2: #1baf7a; --s3: #eda100; --s4: #eb6834; --s5: #8b5cf6; --s6: #94a3b8; }
        .aa-tabs { display: flex; gap: 6px; border-bottom: 1px solid var(--ak-border); margin-bottom: 16px; }
        .aa-tab { padding: 10px 16px; font-size: 14px; font-weight: 600; color: var(--ak-muted); border-bottom: 3px solid transparent; margin-bottom: -1px; display: inline-flex; gap: 8px; align-items: center; }
        .aa-tab:hover { color: var(--ak-text); }
        .aa-tab.is-active { color: var(--ak-navy); border-color: var(--ak-navy); }
        .aa-tab .ak-count { font-size: 12px; }
        .aa-kpis { display: grid; gap: 12px; grid-template-columns: repeat(2, minmax(0, 1fr)); }
        @media (min-width: 768px) { .aa-kpis { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
        @media (min-width: 1280px) { .aa-kpis { grid-template-columns: repeat(6, minmax(0, 1fr)); } }
        .aa-kpi { background: #fff; border: 1px solid var(--ak-border); border-radius: var(--ak-radius); box-shadow: var(--ak-shadow); padding: 14px 16px; display: flex; flex-direction: column; gap: 2px; min-width: 0; color: var(--ak-text); }
        a.aa-kpi:hover { border-color: var(--ak-border-strong); box-shadow: var(--ak-shadow-hover); }
        .aa-kpi-label { font-size: 12px; font-weight: 600; color: var(--ak-muted); text-transform: uppercase; letter-spacing: .03em; }
        .aa-kpi-value { font-size: 26px; font-weight: 700; line-height: 1.2; font-variant-numeric: tabular-nums; }
        .aa-kpi-hint { font-size: 12px; color: var(--ak-muted); }
        .aa-kpi-alert .aa-kpi-value { color: #b45309; }
        .aa-kpi-bad .aa-kpi-value { color: #b91c1c; }
        .aa-up { color: #15803d; font-weight: 600; } .aa-down { color: #b91c1c; font-weight: 600; }
        .aa-grid { display: grid; gap: 16px; grid-template-columns: minmax(0, 1fr); margin-top: 16px; }
        @media (min-width: 1024px) { .aa-grid-2 { grid-template-columns: minmax(0, 2fr) minmax(0, 1fr); } .aa-grid-eq { grid-template-columns: repeat(2, minmax(0, 1fr)); } .aa-grid-3 { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
        .aa-card { background: #fff; border: 1px solid var(--ak-border); border-radius: var(--ak-radius); box-shadow: var(--ak-shadow); padding: 16px 18px; min-width: 0; }
        .aa-card h3 { font-size: 14px; font-weight: 700; color: var(--ak-text); }
        .aa-card p.aa-sub { font-size: 12px; color: var(--ak-muted); margin-top: 2px; }
        .aa-chart { min-height: 280px; }
        .aa-chart-sm { min-height: 230px; }
        .aa-empty { padding: 40px 16px; text-align: center; color: var(--ak-muted); font-size: 14px; }
        .aa-section { font-size: 13px; font-weight: 700; color: var(--ak-muted); text-transform: uppercase; letter-spacing: .05em; margin: 26px 0 0; }
        .aa-stages { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 10px; margin-top: 12px; }
        .aa-stage { border: 1px solid var(--ak-border); border-radius: 10px; padding: 10px 12px; }
        .aa-stage b { display: block; font-size: 20px; font-variant-numeric: tabular-nums; }
        .aa-stage span { font-size: 12px; color: var(--ak-muted); }
        .aa-table { width: 100%; font-size: 13px; border-collapse: collapse; }
        .aa-table th { text-align: left; font-size: 11px; text-transform: uppercase; letter-spacing: .04em; color: var(--ak-muted); padding: 8px; border-bottom: 1px solid var(--ak-border); }
        .aa-table td { padding: 8px; border-bottom: 1px solid #f1f5f9; font-variant-numeric: tabular-nums; }
        .aa-table td.num, .aa-table th.num { text-align: right; }
        .aa-bar { height: 6px; border-radius: 3px; background: #e2e8f0; overflow: hidden; min-width: 60px; }
        .aa-bar i { display: block; height: 100%; background: var(--s2); }
        @media print { .aa-tabs, #aa-filters, .ak-head-actions { display: none !important; } .aa-card, .aa-kpi { break-inside: avoid; box-shadow: none; } }
    </style>

    <div class="ak-page aa-page">
        <nav class="aa-tabs" role="tablist" aria-label="Form edition">
            <a href="{{ $tabUrl('new') }}" role="tab" aria-selected="{{ $isNew ? 'true' : 'false' }}" class="aa-tab {{ $isNew ? 'is-active' : '' }}" data-tab="new">New form dashboard <span class="ak-count">{{ number_format($counts['new']) }}</span></a>
            <a href="{{ $tabUrl('old') }}" role="tab" aria-selected="{{ $isNew ? 'false' : 'true' }}" class="aa-tab {{ $isNew ? '' : 'is-active' }}" data-tab="old">Old form dashboard <span class="ak-count">{{ number_format($counts['old']) }}</span></a>
        </nav>

        <form method="GET" action="{{ route('account-openings.analytics', $edition) }}" id="aa-filters" data-filter-panel class="nexus-filter-surface" @if (! $filters) hidden @endif>
            <div class="ak-filter-row" style="flex-wrap: wrap;">
                <div class="ak-field"><label for="aa_from">Request dated from</label><input id="aa_from" type="date" name="filter[from]" value="{{ $filters['from'] ?? '' }}"></div>
                <div class="ak-field"><label for="aa_to">Request dated to</label><input id="aa_to" type="date" name="filter[to]" value="{{ $filters['to'] ?? '' }}"></div>
                @if ($options['regions']->count() > 1)
                    <div class="ak-field"><label for="aa_region">Region</label>
                        <select id="aa_region" name="filter[region_id]"><option value="">All regions</option>
                            @foreach ($options['regions'] as $region)<option value="{{ $region->id }}" @selected(($filters['region_id'] ?? '') === (string) $region->id)>{{ $region->name }}</option>@endforeach
                        </select></div>
                @endif
                @if ($options['branches']->count() > 1)
                    <div class="ak-field"><label for="aa_branch">Branch</label>
                        <select id="aa_branch" name="filter[branch_id]"><option value="">All branches</option>
                            @foreach ($options['branches'] as $branch)<option value="{{ $branch->id }}" @selected(($filters['branch_id'] ?? '') === (string) $branch->id)>{{ trim(($branch->code ? $branch->code.' - ' : '').$branch->name) }}</option>@endforeach
                        </select></div>
                @endif
                <div class="ak-field"><label for="aa_form">Form</label>
                    <select id="aa_form" name="filter[aof_form_type]"><option value="">All forms</option>
                        <option value="individual_joint_sole" @selected(($filters['aof_form_type'] ?? '') === 'individual_joint_sole')>Individual / Joint / Sole</option>
                        <option value="entity" @selected(($filters['aof_form_type'] ?? '') === 'entity')>Government / Company / NGO</option>
                    </select></div>
                <div class="ak-field"><label for="aa_status">Status</label>
                    <select id="aa_status" name="filter[status]"><option value="">Any status</option>
                        @foreach (\App\Services\AccountOpeningAnalytics::STATUSES as $value => $label)<option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>@endforeach
                    </select></div>
                @if ($isNew)
                    <div class="ak-field"><label for="aa_product">Product</label>
                        <select id="aa_product" name="filter[product_id]"><option value="">All products</option>
                            @foreach ($options['products'] as $product)<option value="{{ $product->id }}" @selected(($filters['product_id'] ?? '') === (string) $product->id)>{{ $product->name }}</option>@endforeach
                        </select></div>
                    <div class="ak-field"><label for="aa_category">Customer category</label>
                        <select id="aa_category" name="filter[category_id]"><option value="">All categories</option>
                            @foreach ($options['categories'] as $category)<option value="{{ $category->id }}" @selected(($filters['category_id'] ?? '') === (string) $category->id)>{{ $category->name }}</option>@endforeach
                        </select></div>
                @endif
                <div class="ak-field"><label for="aa_maker">Maker</label>
                    <select id="aa_maker" name="filter[maker_id]"><option value="">Anyone</option>
                        @foreach ($options['makers'] as $maker)<option value="{{ $maker->id }}" @selected(($filters['maker_id'] ?? '') === (string) $maker->id)>{{ $maker->name }}</option>@endforeach
                    </select></div>
                <div class="ak-field"><label for="aa_returned">Returned</label>
                    <select id="aa_returned" name="filter[returned]"><option value="">Any</option><option value="1" @selected(($filters['returned'] ?? '') === '1')>Returned at least once</option></select></div>
                <div class="ak-filter-buttons">
                    <button type="submit" class="nexus-toolbar-action nexus-toolbar-primary">Apply</button>
                    <a href="{{ route('account-openings.analytics', $edition) }}" class="nexus-toolbar-action">Clear</a>
                </div>
            </div>
        </form>

        @if ($filters)
            <div class="ak-chips" aria-label="Active filters">
                @foreach ($filters as $key => $value)
                    <a class="ak-chip" href="{{ route('account-openings.analytics', array_filter(['edition' => $edition, 'filter' => \Illuminate\Support\Arr::except($filters, $key) ?: null])) }}" title="Remove this filter">
                        {{ $chipLabels[$key] ?? $key }}: {{ $chipValue($key, $value) }} <span aria-hidden="true">×</span>
                    </a>
                @endforeach
            </div>
        @endif

        {{-- 1. What matters most: volume, backlog, speed, quality. --}}
        <section class="aa-kpis" aria-label="Key figures">
            <a href="{{ $listUrl() }}" class="aa-kpi" data-kpi="total">
                <span class="aa-kpi-label">Requests</span>
                <span class="aa-kpi-value">{{ $num($k['total']) }}</span>
                <span class="aa-kpi-hint">{{ $num($k['this_month']) }} this month
                    @if ($k['month_change'] !== null)<span class="{{ $k['month_change'] >= 0 ? 'aa-up' : 'aa-down' }}">{{ $k['month_change'] >= 0 ? '▲' : '▼' }} {{ abs($k['month_change']) }}%</span> vs last month @endif</span>
            </a>
            <a href="{{ $listUrl(['queue' => 'checker']) }}" class="aa-kpi {{ $k['awaiting_checker'] ? 'aa-kpi-alert' : '' }}" data-kpi="checker">
                <span class="aa-kpi-label">Waiting for checker</span>
                <span class="aa-kpi-value">{{ $num($k['awaiting_checker']) }}</span>
                <span class="aa-kpi-hint">avg {{ $hrs($k['avg_checker_hours']) }} at the checker</span>
            </a>
            <a href="{{ $listUrl(['queue' => 'desk']) }}" class="aa-kpi {{ $k['awaiting_desk'] ? 'aa-kpi-alert' : '' }}" data-kpi="desk">
                <span class="aa-kpi-label">Under review</span>
                <span class="aa-kpi-value">{{ $num($k['awaiting_desk']) }}</span>
                <span class="aa-kpi-hint">avg {{ $hrs($k['avg_region_hours']) }} after the branch checker</span>
            </a>
            <a href="{{ $listUrl(['status' => 'approved']) }}" class="aa-kpi" data-kpi="approved">
                <span class="aa-kpi-label">Approved &amp; locked</span>
                <span class="aa-kpi-value">{{ $num($k['approved']) }}</span>
                <span class="aa-kpi-hint">{{ $k['approval_rate'] !== null ? $k['approval_rate'].'% first-decision approval' : 'no decisions yet' }}</span>
            </a>
            <div class="aa-kpi" data-kpi="tat">
                <span class="aa-kpi-label">Turnaround (median)</span>
                <span class="aa-kpi-value">{{ $k['median_tat_days'] === null ? '–' : $k['median_tat_days'].' d' }}</span>
                <span class="aa-kpi-hint">submission → approval &middot; 90% within {{ $k['p90_tat_days'] === null ? '–' : $k['p90_tat_days'].' d' }}</span>
            </div>
            <div class="aa-kpi {{ $k['within_tat_rate'] !== null && $k['within_tat_rate'] < 90 ? 'aa-kpi-bad' : '' }}" data-kpi="within-tat">
                <span class="aa-kpi-label">Decided within SBP TAT</span>
                <span class="aa-kpi-value">{{ $k['within_tat_rate'] === null ? '–' : $k['within_tat_rate'].'%' }}</span>
                <span class="aa-kpi-hint">of {{ $num($k['tat_decided']) }} decided &middot; {{ \App\Support\AccountOpeningTurnaround::limitFor(\App\Models\AccountOpeningRequest::FORM_INDIVIDUAL) }} working days, {{ \App\Support\AccountOpeningTurnaround::limitFor(\App\Models\AccountOpeningRequest::FORM_ENTITY) }} for entities</span>
            </div>
            <a href="{{ $listUrl(['tat' => 'overdue']) }}" class="aa-kpi {{ $k['overdue_now'] > 0 ? 'aa-kpi-bad' : '' }}" data-kpi="overdue">
                <span class="aa-kpi-label">Overdue now</span>
                <span class="aa-kpi-value">{{ $num($k['overdue_now']) }}</span>
                <span class="aa-kpi-hint">past the SBP due date &middot; {{ $num($k['due_today']) }} due today</span>
            </a>
            <a href="{{ $listUrl(['returned' => '1']) }}" class="aa-kpi {{ ($k['return_rate'] ?? 0) >= 25 ? 'aa-kpi-bad' : '' }}" data-kpi="returns">
                <span class="aa-kpi-label">Returned for correction</span>
                <span class="aa-kpi-value">{{ $k['return_rate'] === null ? '–' : $k['return_rate'].'%' }}</span>
                <span class="aa-kpi-hint">{{ $num($k['returned_ever']) }} returned at least once &middot; {{ $num($k['returned_now']) }} with maker now</span>
            </a>
        </section>

        @if ($data['count'] === 0)
            <div class="aa-card aa-empty" style="margin-top:16px">No {{ $isNew ? 'new-form' : 'old-form' }} requests match these filters yet.</div>
        @else
            <div class="aa-grid aa-grid-2">
                <div class="aa-card">
                    <h3>Monthly requests, approvals and returns</h3>
                    <p class="aa-sub">Last {{ \App\Services\AccountOpeningAnalytics::MONTHS }} months by request date; the dashed line is the 3-month moving average</p>
                    <div id="aa-monthly" class="aa-chart" role="img" aria-label="Monthly requests, approvals and returns"></div>
                </div>
                <div class="aa-card">
                    <h3>Pipeline (maker → checker → region)</h3>
                    <p class="aa-sub">How many requests reached each step</p>
                    <div id="aa-funnel" class="aa-chart" role="img" aria-label="Requests reaching each step"></div>
                </div>
            </div>

            <div class="aa-grid aa-grid-3">
                <div class="aa-card">
                    <h3>Where requests are now</h3>
                    <p class="aa-sub">Current status</p>
                    <div id="aa-status" class="aa-chart-sm" role="img" aria-label="Requests by status"></div>
                </div>
                <div class="aa-card">
                    <h3>Where the time goes</h3>
                    <p class="aa-sub">Average time each stage holds a request</p>
                    <div class="aa-stages">
                        <div class="aa-stage"><b>{{ $hrs($k['avg_maker_hours']) }}</b><span>Maker: start → submit</span></div>
                        <div class="aa-stage"><b>{{ $hrs($k['avg_checker_hours']) }}</b><span>Checker: submit → verify</span></div>
                        <div class="aa-stage"><b>{{ $hrs($k['avg_region_hours']) }}</b><span>Region: verify → approve</span></div>
                    </div>
                    <div id="aa-ageing" class="aa-chart-sm" role="img" aria-label="Age of requests still waiting"></div>
                    <p class="aa-sub">Requests still waiting, by days since submission. Oldest: {{ $k['oldest_waiting_days'] === null ? 'none waiting' : $k['oldest_waiting_days'].' days' }}.</p>
                </div>
                <div class="aa-card">
                    <h3>Turnaround distribution</h3>
                    <p class="aa-sub">Approved requests, days from submission to approval</p>
                    <div id="aa-turnaround" class="aa-chart-sm" role="img" aria-label="Turnaround distribution"></div>
                </div>
                <div class="aa-card" data-card="sbp-tat">
                    <h3>SBP turnaround (working days)</h3>
                    <p class="aa-sub">Decided requests against their due date, and requests still waiting by how close they are to it. Working days are Monday to Friday, less Settings &gt; Holidays.</p>
                    <div id="aa-tat-decided" class="aa-chart-sm" role="img" aria-label="Decided requests against the SBP turnaround"></div>
                    <div id="aa-tat-waiting" class="aa-chart-sm" role="img" aria-label="Waiting requests against the SBP turnaround"></div>
                </div>
            </div>

            <h2 class="aa-section">Offices</h2>
            <div class="aa-grid aa-grid-eq">
                <div class="aa-card">
                    <h3>Requests by {{ $data['offices_by'] }}</h3>
                    <p class="aa-sub">Approved, waiting, returned and draft (top 15)</p>
                    <div id="aa-offices" class="aa-chart" role="img" aria-label="Requests by {{ $data['offices_by'] }}"></div>
                </div>
                <div class="aa-card">
                    <h3>Stage time by {{ $data['offices_by'] }}</h3>
                    <p class="aa-sub">Average hours with the inputter, the branch checker and the Regional Officer</p>
                    <div id="aa-stage-time" class="aa-chart" role="img" aria-label="Stage time by {{ $data['offices_by'] }}"></div>
                </div>
            </div>

            <div class="aa-card" style="margin-top:16px">
                <h3>Branch scorecard</h3>
                <p class="aa-sub">Sorted by volume. Approval rate counts approvals against returns; turnaround is the median in days.</p>
                <div style="overflow-x:auto; margin-top:8px">
                    <table class="aa-table" data-table="branches">
                        <thead><tr><th>Branch</th><th>Region</th><th class="num">Requests</th><th class="num">Approved</th><th class="num">Waiting</th><th>Approval rate</th><th class="num">Return rate</th><th class="num">Median TAT</th><th class="num">Within SBP TAT</th></tr></thead>
                        <tbody>
                            @foreach ($data['branches'] as $row)
                                <tr>
                                    <td>{{ $row['branch'] }}</td>
                                    <td>{{ $row['region'] ?? '–' }}</td>
                                    <td class="num">{{ number_format($row['total']) }}</td>
                                    <td class="num">{{ number_format($row['approved']) }}</td>
                                    <td class="num">{{ number_format($row['waiting']) }}</td>
                                    <td>@if ($row['approval_rate'] !== null)<div style="display:flex;gap:8px;align-items:center"><div class="aa-bar" aria-hidden="true"><i style="width: {{ $row['approval_rate'] }}%"></i></div>{{ $row['approval_rate'] }}%</div>@else – @endif</td>
                                    <td class="num">{{ $row['return_rate'] === null ? '–' : $row['return_rate'].'%' }}</td>
                                    <td class="num">{{ $row['median_tat'] === null ? '–' : $row['median_tat'].' d' }}</td>
                                    <td class="num">{{ $row['within_tat_rate'] === null ? '–' : $row['within_tat_rate'].'%' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <h2 class="aa-section">Quality and workload</h2>
            <div class="aa-grid aa-grid-3">
                <div class="aa-card">
                    <h3>Who returned requests</h3>
                    <p class="aa-sub">Last return came from the checker or the region</p>
                    <div id="aa-returns" class="aa-chart-sm" role="img" aria-label="Returns by stage"></div>
                </div>
                <div class="aa-card">
                    <h3>When requests are started</h3>
                    <p class="aa-sub">Weekday and hour (branch hours)</p>
                    <div id="aa-heatmap" class="aa-chart-sm" role="img" aria-label="Requests by weekday and hour"></div>
                </div>
                <div class="aa-card">
                    <h3>Makers</h3>
                    <p class="aa-sub">Most requests started, with approvals and returns</p>
                    <div style="overflow-x:auto; margin-top:8px">
                        <table class="aa-table" data-table="makers">
                            <thead><tr><th>Maker</th><th class="num">Started</th><th class="num">Approved</th><th class="num">Returned</th></tr></thead>
                            <tbody>
                                @foreach ($data['makers'] as $maker)
                                    <tr><td>{{ $maker['name'] }}</td><td class="num">{{ $maker['total'] }}</td><td class="num">{{ $maker['approved'] }}</td><td class="num">{{ $maker['returned'] }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <p class="aa-sub" style="margin-top:10px">{{ number_format($k['prints']) }} form prints logged &middot; core banking: {{ number_format($k['cbs_pending']) }} approved not yet acknowledged{{ $k['cbs_failed'] ? ', '.number_format($k['cbs_failed']).' failed' : '' }}</p>
                </div>
            </div>

            <h2 class="aa-section">{{ $isNew ? 'Accounts and customers' : 'What the printed forms hold' }}</h2>
            <div class="aa-grid aa-grid-3">
                @foreach ($data['mix'] as $title => $values)
                    <div class="aa-card">
                        <h3>{{ $title }}</h3>
                        @if ($values)
                            <div id="aa-mix-{{ $loop->index }}" class="aa-chart-sm" role="img" aria-label="{{ $title }}"></div>
                        @else
                            <p class="aa-empty" data-mix-empty>Nothing recorded yet.</p>
                        @endif
                    </div>
                @endforeach
                <div class="aa-card">
                    <h3>Form type</h3>
                    <div id="aa-forms" class="aa-chart-sm" role="img" aria-label="Form type"></div>
                </div>
            </div>
        @endif
    </div>

    @push('modals')
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                if (typeof ApexCharts === 'undefined' || ! document.getElementById('aa-monthly')) { return; }
                const data = {{ Illuminate\Support\Js::from($data) }};
                const css = getComputedStyle(document.querySelector('.aa-page'));
                const c = ['--s1', '--s2', '--s3', '--s4', '--s5', '--s6'].map(v => css.getPropertyValue(v).trim());
                const ink = '#475569', grid = '#e2e8f0';
                const whole = v => v === null ? '–' : Math.round(v).toLocaleString();
                const intOnly = v => Number.isInteger(Math.round(+v * 1000) / 1000) ? whole(v) : '';
                const base = {
                    chart: { fontFamily: 'inherit', toolbar: { show: false }, zoom: { enabled: false }, animations: { enabled: false } },
                    dataLabels: { enabled: false },
                    grid: { borderColor: grid, strokeDashArray: 3 },
                    legend: { position: 'top', horizontalAlign: 'left', fontSize: '12px', labels: { colors: ink }, markers: { size: 6 } },
                    xaxis: { labels: { style: { colors: ink, fontSize: '11px' } }, axisBorder: { color: grid }, axisTicks: { show: false } },
                    yaxis: { labels: { style: { colors: ink, fontSize: '11px' }, formatter: intOnly }, forceNiceScale: true, min: 0 },
                    tooltip: { y: { formatter: whole } },
                };
                const draw = (id, opts) => {
                    const el = document.getElementById(id);
                    if (el) { new ApexCharts(el, Object.assign({}, base, opts, { chart: Object.assign({}, base.chart, opts.chart) })).render(); }
                };
                const hbar = (id, labels, series, colors, stacked = false) => draw(id, {
                    chart: { type: 'bar', height: Math.max(200, labels.length * 30 + 80), stacked },
                    series, colors,
                    plotOptions: { bar: { horizontal: true, barHeight: '62%', borderRadius: 3 } },
                    xaxis: Object.assign({}, base.xaxis, { categories: labels, labels: { style: { colors: ink, fontSize: '11px' }, formatter: intOnly } }),
                    yaxis: { labels: { style: { colors: ink, fontSize: '11px' }, maxWidth: 160 } },
                });

                draw('aa-monthly', {
                    chart: { type: 'line', height: 300 },
                    series: [
                        { name: 'Requests', type: 'column', data: data.monthly.requests },
                        { name: 'Approved', type: 'column', data: data.monthly.approved },
                        { name: 'Returned', type: 'column', data: data.monthly.returned },
                        { name: '3-month average', type: 'line', data: data.monthly.trend },
                    ],
                    colors: [c[0], c[1], c[3], '#0f172a'],
                    stroke: { width: [0, 0, 0, 2], dashArray: [0, 0, 0, 5], curve: 'smooth' },
                    plotOptions: { bar: { columnWidth: '64%', borderRadius: 3 } },
                    xaxis: Object.assign({}, base.xaxis, { categories: data.monthly.labels }),
                });
                draw('aa-funnel', {
                    chart: { type: 'bar', height: 300 },
                    series: [{ name: 'Requests', data: data.funnel.map(f => f.value) }],
                    plotOptions: { bar: { horizontal: true, barHeight: '62%', distributed: true, borderRadius: 3, dataLabels: { position: 'center' } } },
                    dataLabels: { enabled: true, formatter: (v) => whole(v), style: { fontSize: '12px' }, dropShadow: { enabled: false } },
                    colors: [c[5], c[0], c[2], c[1]],
                    legend: { show: false },
                    xaxis: Object.assign({}, base.xaxis, { categories: data.funnel.map(f => f.label), labels: { formatter: (v) => whole(v) } }),
                    yaxis: { labels: { show: true, maxWidth: 190, style: { fontSize: '12px', colors: '#334155' } } },
                    tooltip: { y: { formatter: (v) => whole(v) + ' requests' } },
                });
                draw('aa-status', {
                    chart: { type: 'donut', height: 260 },
                    series: data.status.map(s => s.value), labels: data.status.map(s => s.label),
                    colors: ['#94a3b8', c[0], '#60a5fa', c[4], c[2], c[1], c[3]],
                    stroke: { width: 2, colors: ['#fff'] },
                    legend: Object.assign({}, base.legend, { position: 'bottom', horizontalAlign: 'center' }),
                    plotOptions: { pie: { donut: { size: '62%', labels: { show: true, total: { show: true, label: 'Requests', formatter: w => whole(w.globals.seriesTotals.reduce((a, b) => a + b, 0)) } } } } },
                });
                draw('aa-ageing', {
                    chart: { type: 'bar', height: 170 },
                    series: [{ name: 'Waiting', data: data.ageing.values }],
                    colors: [c[2]],
                    plotOptions: { bar: { columnWidth: '60%', borderRadius: 3, distributed: false } },
                    xaxis: Object.assign({}, base.xaxis, { categories: data.ageing.labels }),
                });
                draw('aa-turnaround', {
                    chart: { type: 'bar', height: 260 },
                    series: [{ name: 'Approved requests', data: data.turnaround.values }],
                    colors: [c[1]],
                    plotOptions: { bar: { columnWidth: '64%', borderRadius: 3 } },
                    xaxis: Object.assign({}, base.xaxis, { categories: data.turnaround.labels }),
                });
                draw('aa-tat-decided', {
                    chart: { type: 'bar', height: 170 },
                    series: [{ name: 'Decided requests', data: data.tat_decided.values }],
                    colors: [c[1]],
                    plotOptions: { bar: { columnWidth: '60%', borderRadius: 3 } },
                    xaxis: Object.assign({}, base.xaxis, { categories: data.tat_decided.labels }),
                });
                draw('aa-tat-waiting', {
                    chart: { type: 'bar', height: 170 },
                    series: [{ name: 'Waiting requests', data: data.tat_waiting.values }],
                    colors: [c[3]],
                    plotOptions: { bar: { columnWidth: '60%', borderRadius: 3 } },
                    xaxis: Object.assign({}, base.xaxis, { categories: data.tat_waiting.labels }),
                });
                hbar('aa-offices', data.offices.labels, [
                    { name: 'Approved', data: data.offices.approved },
                    { name: 'Waiting', data: data.offices.waiting },
                    { name: 'Returned', data: data.offices.returned },
                    { name: 'Draft', data: data.offices.draft },
                ], [c[1], c[2], c[3], c[5]], true);
                hbar('aa-stage-time', data.stage_time.labels, [
                    { name: 'Maker', data: data.stage_time.maker },
                    { name: 'Checker', data: data.stage_time.checker },
                    { name: 'Regional Officer', data: data.stage_time.region },
                ], [c[5], c[0], c[4]], true);
                const returns = Object.entries(data.returns.by_stage);
                draw('aa-returns', {
                    chart: { type: 'donut', height: 240 },
                    series: returns.map(r => r[1]), labels: returns.map(r => r[0]),
                    colors: [c[0], c[4]], stroke: { width: 2, colors: ['#fff'] },
                    legend: Object.assign({}, base.legend, { position: 'bottom', horizontalAlign: 'center' }),
                    noData: { text: 'No returns' },
                });
                draw('aa-heatmap', {
                    chart: { type: 'heatmap', height: 250 },
                    series: data.weekday, colors: [c[0]],
                    plotOptions: { heatmap: { shadeIntensity: 0.6, radius: 2, colorScale: { ranges: [{ from: 0, to: 0, color: '#f1f5f9', name: 'none' }] } } },
                    legend: { show: false },
                    xaxis: Object.assign({}, base.xaxis, { labels: { rotate: -45, style: { colors: ink, fontSize: '10px' } } }),
                    yaxis: { labels: { style: { colors: ink, fontSize: '11px' } } },
                });
                Object.entries(data.mix).forEach(([title, values], i) => {
                    const entries = Object.entries(values);
                    if (! entries.length) { return; }
                    hbar('aa-mix-' + i, entries.map(e => e[0]), [{ name: 'Requests', data: entries.map(e => e[1]) }], [c[i % 5]]);
                });
                const forms = Object.entries(data.forms);
                draw('aa-forms', {
                    chart: { type: 'donut', height: 240 },
                    series: forms.map(f => f[1]), labels: forms.map(f => f[0]),
                    colors: [c[0], c[2]], stroke: { width: 2, colors: ['#fff'] },
                    legend: Object.assign({}, base.legend, { position: 'bottom', horizontalAlign: 'center' }),
                });
            });
        </script>
    @endpush
</x-app-layout>
