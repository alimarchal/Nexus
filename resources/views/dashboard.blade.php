@php
    $user = auth()->user();
    $n = fn ($v) => number_format((float) $v);
    $dbOpt = $aksic['filter_options'] ?? null;
    $dbFilters = $aksic['programme']['filters'] ?? ['region_id' => null, 'district_id' => null];
    $dbHasFilters = $dbOpt && (count($dbOpt['regions']) > 1 || count($dbOpt['districts']) > 1);
    $dbFiltered = $dbFilters['region_id'] || $dbFilters['district_id'];
    // Short money for KPI tiles, in millions like the reference workbook: 1,635.76 M / 0.45 M / 12,500 (full figure is in the title attribute).
    $rs = function ($v): string {
        $v = (float) $v;

        return match (true) {
            $v >= 100000 => number_format($v / 1000000, 2).' M',
            default => number_format($v),
        };
    };
    $breakdownTitle = [
        'district' => 'Cases by district',
        'branch' => 'Cases by branch',
        'category' => 'Cases by business category',
    ];
@endphp

<x-app-layout>

    <x-slot name="header">
        <div class="ak-head" style="flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px 16px">
            @if (count($tabs) > 0)
                <nav class="ak-tabs" aria-label="Dashboards" role="tablist">
                    @foreach ($tabs as $key => $tab)
                        <a href="{{ $tab['url'] }}" role="tab" aria-selected="{{ $only === $key ? 'true' : 'false' }}" class="ak-tab {{ $only === $key ? 'is-active' : '' }}">{{ $tab['label'] }}</a>
                    @endforeach
                </nav>
            @endif
            <div style="margin-left: auto; display: flex; align-items: center; gap: 12px">
                @if ($dbHasFilters)
                    <x-filter-toggle id="dash-filter-toggle" panel="dash-filters" :open="$dbFiltered" />
                @endif
                <div class="ak-head-text" style="text-align: right">
                    <p class="ak-sub">{{ $greeting }}, {{ $user->name }} &middot; {{ now()->format('l, d F Y') }}</p>
                </div>
            </div>
        </div>
    </x-slot>

    @include('aksics._ui-style')

    <style>
        .db-page { --s1: #2a78d6; --s2: #eb6834; --s3: #1baf7a; --s4: #eda100; --s5: #e87ba4; --s6: #6a4ce2; --ok: #15803d; --warn: #b45309; --bad: #b91c1c; --idle: #94a3b8; }
        .db-section-head { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: 12px; margin-bottom: 14px; }
        .db-section-head h2 { font-size: 18px; font-weight: 700; color: var(--ak-text); }
        .db-section-head p { font-size: 13px; color: var(--ak-muted); margin-top: 2px; }
        .db-links { display: flex; flex-wrap: wrap; gap: 8px; }
        .db-grid { display: grid; gap: 16px; grid-template-columns: minmax(0, 1fr); }
        @media (min-width: 1024px) { .db-grid { grid-template-columns: minmax(0, 2fr) minmax(0, 1fr); } }
        .db-card { background: #fff; border: 1px solid var(--ak-border); border-radius: var(--ak-radius); box-shadow: var(--ak-shadow); padding: 16px 18px; min-width: 0; }
        .db-card h3 { font-size: 14px; font-weight: 700; color: var(--ak-text); }
        .db-card .db-card-sub { font-size: 12px; color: var(--ak-muted); margin-top: 2px; }
        .db-card-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 8px; margin-bottom: 6px; }
        .db-card-head a { font-size: 12px; font-weight: 600; color: var(--ak-navy); white-space: nowrap; }
        .db-card-head a:hover { text-decoration: underline; }
        .db-empty { display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 6px; min-height: 180px; text-align: center; color: var(--ak-muted); font-size: 13px; }
        .db-empty b { color: var(--ak-text); font-size: 14px; }
        .db-list { list-style: none; margin: 0; padding: 0; }
        .db-list li + li { border-top: 1px solid var(--ak-line); }
        .db-list a { display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 9px 2px; text-decoration: none; color: var(--ak-text); }
        .db-list a:hover { background: var(--ak-soft); }
        .db-list .db-l1 { font-size: 13px; font-weight: 600; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .db-list .db-l2 { font-size: 12px; color: var(--ak-muted); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .db-list .db-r { text-align: right; flex: none; font-size: 12px; color: var(--ak-muted); }
        .db-list .db-r b { display: block; font-size: 13px; color: var(--ak-text); font-variant-numeric: tabular-nums; }
        .db-meter { height: 10px; background: #e2e8f0; border-radius: 999px; overflow: hidden; margin: 10px 0 6px; }
        .db-meter > span { display: block; height: 100%; border-radius: 999px; background: var(--s1); }
        .db-meter > span.warn { background: #b45309; }
        .db-meter > span.over { background: #b91c1c; }
        .db-figs { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 8px; margin-top: 12px; }
        .db-figs div { background: var(--ak-soft); border: 1px solid var(--ak-line); border-radius: 8px; padding: 8px 10px; }
        .db-figs span { display: block; font-size: 11px; color: var(--ak-muted); }
        .db-figs b { font-size: 13px; color: var(--ak-text); font-variant-numeric: tabular-nums; }
        .db-badge { display: inline-block; padding: 1px 8px; border-radius: 999px; font-size: 11px; font-weight: 700; }
        .db-badge.archived { background: #e2e8f0; color: #334155; }
        .db-badge.active { background: #dbeafe; color: #1e3a8a; }
        .db-stack > * + * { margin-top: 16px; }
        .db-chart { min-height: 280px; }
        .db-chart-sm { min-height: 240px; }
        .db-grid-3 { display: grid; gap: 16px; grid-template-columns: minmax(0, 1fr); }
        @media (min-width: 768px) { .db-grid-3 { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        @media (min-width: 1280px) { .db-grid-3 { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
        .db-kpis-2 { margin-top: 16px; }
        .db-kpi-unit { font-size: 14px; font-weight: 600; color: var(--ak-muted); margin-left: 2px; }
        .db-note { font-size: 11px; color: var(--ak-muted); margin-top: 6px; }
        .db-card-empty { display: flex; align-items: center; justify-content: center; min-height: 240px; text-align: center; color: var(--ak-muted); font-size: 13px; }

        [x-cloak] { display: none !important; }
        .db-page > * + * { margin-top: 28px; }
        .db-page section { animation: db-rise .45s ease both; }
        @keyframes db-rise { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: none; } }
        @keyframes db-grow { from { transform: scaleX(0); } to { transform: scaleX(1); } }
        .db-card, .pk-card, .pk-kpi, .ak-kpi { border-radius: 14px; transition: box-shadow .2s ease, transform .2s ease, border-color .2s ease; }
        .db-card, .pk-card { padding: 14px 16px; }
        .db-card:hover, .pk-card:hover { box-shadow: 0 8px 24px -12px rgba(15, 23, 42, .25); }
        .pk-kpi { background: linear-gradient(135deg, #fff 55%, color-mix(in srgb, var(--pk-c, #2a78d6) 9%, #fff)); padding: 12px 14px 12px 16px; }
        .ak-kpi { background: linear-gradient(135deg, #fff 60%, #f1f5fb); padding: 14px 16px; }
        a.pk-kpi { color: inherit; cursor: pointer; }
        a.pk-kpi:hover, a.ak-kpi:hover { transform: translateY(-2px); box-shadow: 0 10px 24px -12px rgba(15, 23, 42, .3); }
        .pk-kpis { gap: 12px; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); }
        .ak-kpis { gap: 12px; grid-template-columns: repeat(auto-fit, minmax(230px, 1fr)); }
        .pk-kpis > *, .ak-kpis > * { min-width: 0; }
        .pk-meter > span, .db-meter > span { transform-origin: left; animation: db-grow .9s cubic-bezier(.2, .8, .2, 1) both; }
        .db-grid, .pk-grid, .db-grid-3 { gap: 12px; align-items: stretch; }
        .db-grid-3 { grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); }
        .db-grid > .db-card, .pk-grid > .pk-card, .db-grid-3 > .db-card { display: flex; flex-direction: column; }
        .db-chart, .pk-chart { min-height: 250px; flex: 1; }
        .db-chart-sm { min-height: 220px; flex: 1; }
        .db-card-empty { min-height: 160px; }
        .db-stack { display: flex; flex-direction: column; gap: 12px; }
        .db-stack > * + * { margin-top: 0; }
        .db-stack > .db-card { flex: 1; }
        .mt-4 { margin-top: 12px !important; }
        .db-section-head { margin-bottom: 12px; padding-bottom: 10px; border-bottom: 1px solid var(--ak-line); }
        .db-section-head h2 { background: linear-gradient(90deg, var(--ak-navy), #2a78d6); -webkit-background-clip: text; background-clip: text; color: transparent; }
        .db-list a { border-radius: 8px; padding: 8px 8px; transition: background .15s ease; }
        .db-budget { display: flex; flex-direction: column; }
        .db-budget-pct { margin-top: 18px; font-size: 40px; line-height: 1; font-weight: 700; color: var(--ak-text); }
        .db-budget-pct small { font-size: 14px; font-weight: 600; color: var(--ak-muted); margin-left: 4px; }
        .db-budget .db-meter { height: 14px; margin-top: 14px; }
        .db-budget .db-figs { grid-template-columns: 1fr; flex: 1; margin-top: 16px; grid-auto-rows: 1fr; }
        .db-budget .db-figs div { display: flex; align-items: center; justify-content: space-between; padding: 6px 14px; }
        .db-budget .db-figs b { font-size: 16px; }
        .db-budget .db-figs span { font-size: 13px; }
        .db-meter { height: 12px; }
        .db-meter > span { background: linear-gradient(90deg, #2a78d6, #1baf7a); }
        .db-filter { position: relative; margin-bottom: 12px; }
        .db-filter-bar { display: flex; align-items: center; gap: 12px; }
        .db-filter-btn { display: inline-flex; align-items: center; gap: 6px; }
        .db-filter-count { display: inline-flex; align-items: center; justify-content: center; min-width: 18px; height: 18px; padding: 0 5px; border-radius: 999px; background: var(--ak-navy); color: #fff; font-size: 11px; font-weight: 700; }
        .db-filter-clear { font-size: 12px; font-weight: 600; color: var(--ak-navy); }
        .db-filter-clear:hover { text-decoration: underline; }
        .db-fgrid { display: grid; gap: 12px; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); }
        #dash-filters .ak-field { min-width: 0; }
        #dash-filters .ak-field label { display: block; margin-bottom: 4px; font-size: 13px; font-weight: 600; }
        #dash-filters .select2-container { width: 100% !important; }
        #dash-filters .select2-selection--single {
            display: flex; align-items: center; height: 42px; margin: 0; padding: 0 30px 0 12px;
            border: 1px solid var(--ak-border); border-radius: 8px; background: #f0f0f3; box-shadow: none;
        }
        #dash-filters .select2-selection__rendered { min-width: 0; flex: 1; font-size: .875rem; }
        #dash-filters .select2-selection__arrow { top: 50% !important; transform: translateY(-50%); }
        .db-factions { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 12px; }
        .db-filter-backdrop { position: fixed; inset: 0; z-index: 50; display: flex; align-items: center; justify-content: center; padding: 16px; background: rgba(15, 23, 42, .35); -webkit-backdrop-filter: blur(6px); backdrop-filter: blur(6px); }
        .db-filter-panel { display: flex; flex-direction: column; gap: 12px; width: min(100%, 420px); padding: 18px; background: #fff; border: 1px solid var(--ak-border); border-radius: 18px; box-shadow: 0 24px 60px -16px rgba(15, 23, 42, .45); }
        .db-filter-panel .db-filter-title { display: flex; align-items: center; justify-content: space-between; font-size: 15px; font-weight: 700; color: var(--ak-text); }
        .db-filter-panel .db-filter-title button { border: 0; background: none; font-size: 20px; line-height: 1; color: var(--ak-muted); cursor: pointer; }
        .db-filter-panel .db-filter-actions { display: flex; justify-content: flex-end; gap: 8px; }
        .db-filter-note { font-size: 11px; color: var(--ak-muted); }
        .db-filter-panel label { display: block; margin-bottom: 4px; font-size: 12px; font-weight: 600; color: var(--ak-muted); }
        .db-filter-panel select { height: 36px; min-width: 190px; max-width: 100%; padding: 0 28px 0 10px; border: 1px solid var(--ak-border); border-radius: 8px; background: #fff; color: var(--ak-text); font-size: 13px; }
        @media (max-width: 640px) { .db-filter-panel { width: 100%; } .db-filter-panel > div, .db-filter-panel select { width: 100%; } }
        @media (prefers-reduced-motion: reduce) { .db-page section, .pk-meter > span, .db-meter > span { animation: none; } }
    </style>

    <div class="db-page mx-auto max-w-7xl px-4 pb-6 pt-3 sm:px-6 lg:px-8">
        @if (! empty($pendingMigrations))
            <div class="ak-alert ak-alert-warn" role="alert">
                <b>{{ count($pendingMigrations) }} database {{ \Illuminate\Support\Str::plural('update', count($pendingMigrations)) }} not applied yet.</b>
                New permissions and columns are missing until you run <code>php artisan migrate</code> on the server, so some users may not see the right modules.
                <details class="mt-1"><summary class="cursor-pointer text-sm">Show list</summary>
                    <ul class="mt-1 list-inside list-disc text-sm">
                        @foreach ($pendingMigrations as $migration)
                            <li><code>{{ $migration }}</code></li>
                        @endforeach
                    </ul>
                </details>
            </div>
        @endif
        @if (! $aksic && ! $files && ! $accountOpenings)
            <div class="db-card">
                <div class="db-empty">
                    <b>Nothing to show yet</b>
                    <span>No dashboard section is enabled for your role. Ask the administrator for the dashboard permissions on Settings &rarr; Roles.</span>
                </div>
            </div>
        @endif

        {{-- ============================== AKSIC ============================== --}}
        @if ($aksic)
            @php
                $t = $aksic['totals'];
                $p = $aksic['programme'];
                $k = $p['kpis'];
                $f = $p['filters'];
                $opt = $aksic['filter_options'];
                $pendingUrl = route('aksic.index', ['filter' => ['schedule' => 'pending']]);
                $meterTone = fn ($v) => $v >= 90 ? 'pk-good' : ($v >= 60 ? 'pk-mid' : 'pk-low');
                $filtered = $f['region_id'] || $f['district_id'];
            @endphp
            @include('aksics._programme-style')
            <section aria-label="AKSIC" id="db-aksic">
                @if ($dbHasFilters)
                    <form id="dash-filters" data-filter-panel method="GET" action="{{ url()->current() }}" class="nexus-filter-surface print:hidden p-4 sm:p-5" style="margin-bottom:10px" @if (! $dbFiltered) hidden @endif>
                        <div class="db-fgrid">
                            @if (count($opt['regions']) > 1)
                                <div class="ak-field">
                                    <label for="pk-region-filter">Region</label>
                                    <select id="pk-region-filter" name="region_id" class="select2" data-placeholder="All regions">
                                        <option value="">All regions</option>
                                        @foreach ($opt['regions'] as $r)
                                            <option value="{{ $r['id'] }}" @selected($f['region_id'] === $r['id'])>{{ $r['name'] }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            @endif
                            <div class="ak-field">
                                <label for="pk-district-filter">District</label>
                                <select id="pk-district-filter" name="district_id" class="select2" data-placeholder="All districts">
                                    <option value="">All districts</option>
                                    @foreach ($opt['districts'] as $d)
                                        @if (! $f['region_id'] || $d['region_id'] === $f['region_id'])
                                            <option value="{{ $d['id'] }}" @selected($f['district_id'] === $d['id'])>{{ $d['name'] }}</option>
                                        @endif
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="db-factions">
                            <button class="nexus-toolbar-action nexus-toolbar-primary" type="submit">Apply</button>
                            @if ($dbFiltered)
                                <a href="{{ url()->current() }}" class="nexus-toolbar-action">Clear</a>
                            @endif
                        </div>
                    </form>
                    <script>
                        (() => {
                            const panel = document.getElementById('dash-filters');
                            const toggle = document.getElementById('dash-filter-toggle');
                            if (! panel || ! toggle) return;
                            let timer;
                            const arm = () => {
                                clearTimeout(timer);
                                if (panel.hidden) return;
                                timer = setTimeout(() => {
                                    panel.style.transition = 'opacity .4s';
                                    panel.style.opacity = '0';
                                    setTimeout(() => {
                                        if (! panel.hidden) toggle.click();
                                        panel.style.opacity = '';
                                    }, 400);
                                }, 10000);
                            };
                            ['input', 'change', 'keydown', 'mousemove', 'click'].forEach((e) => panel.addEventListener(e, arm));
                            toggle.addEventListener('click', () => setTimeout(arm, 0));
                            arm();
                        })();
                    </script>
                @endif
                @if ($t['pending'])
                    <a href="{{ $pendingUrl }}" class="ak-alert ak-alert-warn" style="display:block;margin:0 0 10px;padding-top:7px;padding-bottom:7px;text-decoration:none">
                        <b>{{ $n($t['pending']) }} {{ \Illuminate\Support\Str::plural('case', $t['pending']) }} awaiting approval.</b> Review and approve &rarr;
                    </a>
                @endif

                @if ($k['cases'] === 0 && ! $filtered)
                    <div class="db-card"><div class="db-empty"><b>No AKSIC cases yet</b><span>Cases booked in your area will show here.</span></div></div>
                @else
                    <div class="pk-kpis">
                        <a href="{{ route('aksic.index') }}" class="pk-kpi" style="--pk-c:#2a78d6;text-decoration:none">
                            <span class="pk-kpi-label">Total cases</span>
                            <span class="pk-kpi-value">{{ $n($k['cases']) }}</span>
                            @if ($k['target_percent'] !== null)
                                <span class="pk-kpi-hint">{{ $k['target_percent'] }}% of {{ $n($k['target']) }} target</span>
                                <div class="pk-meter"><span style="width: {{ min(100, $k['target_percent']) }}%"></span></div>
                            @else
                                <span class="pk-kpi-hint">in selected area &middot; Rs {{ $rs($k['sanctioned_amount']) }} sanctioned</span>
                            @endif
                        </a>
                        <div class="pk-kpi {{ $meterTone($k['disbursed_percent']) }}" style="--pk-c:#15803d">
                            <span class="pk-kpi-label">Disbursed</span>
                            <span class="pk-kpi-value">{{ $n($k['disbursed_cases']) }}</span>
                            <span class="pk-kpi-hint">{{ $k['disbursed_percent'] }}% of cases</span>
                            <div class="pk-meter"><span style="width: {{ min(100, $k['disbursed_percent']) }}%"></span></div>
                        </div>
                        <a href="{{ $pendingUrl }}" class="pk-kpi" style="--pk-c:#d97706;text-decoration:none">
                            <span class="pk-kpi-label">Yet to be disbursed</span>
                            <span class="pk-kpi-value">{{ $n($k['pending_cases']) }}</span>
                            <span class="pk-kpi-hint" title="Rs {{ number_format($k['pending_amount']) }}">Rs {{ $rs($k['pending_amount']) }} &middot; {{ $n($k['awaiting_consent']) }} awaiting consent</span>
                        </a>
                        <div class="pk-kpi" style="--pk-c:#15803d" title="Rs {{ number_format($k['disbursed_amount']) }}">
                            <span class="pk-kpi-label">Disbursed amount</span>
                            <span class="pk-kpi-value">{{ $rs($k['disbursed_amount']) }}</span>
                            <span class="pk-kpi-hint">{{ $k['amount_percent'] }}% of amount &middot; outstanding Rs {{ $rs($k['outstanding']) }}</span>
                        </div>
                        <div class="pk-kpi" style="--pk-c:#6a4ce2" title="Rs {{ number_format($k['quarter_claim']) }}">
                            <span class="pk-kpi-label">Current quarter claim</span>
                            <span class="pk-kpi-value">{{ $rs($k['quarter_claim']) }}</span>
                            <span class="pk-kpi-hint">Mark-up due {{ $p['quarter']['label'] }}</span>
                        </div>
                        <div class="pk-kpi" style="--pk-c:#0e7490" title="Rs {{ number_format($k['claimed_to_date']) }}">
                            <span class="pk-kpi-label">Claimed to date</span>
                            <span class="pk-kpi-value">{{ $rs($k['claimed_to_date']) }}</span>
                            <span class="pk-kpi-hint">Lodged in claims, not rejected</span>
                        </div>
                    </div>

                    <div class="pk-grid pk-grid-21 mt-4">
                        <div class="pk-card">
                            <h3>Monthly disbursements</h3><p class="pk-sub">Cases disbursed per month, last 12 months</p>
                            <div id="db-aksic-monthly" class="pk-chart" role="img" aria-label="Monthly disbursements"></div>
                        </div>
                        <div class="pk-card">
                            <h3>Cases by status</h3><p class="pk-sub">Disbursed against not yet disbursed</p>
                            <div id="db-aksic-status" class="pk-chart" role="img" aria-label="Cases by status"></div>
                        </div>
                    </div>

                    <div class="pk-grid pk-grid-21 mt-4">
                        <div class="pk-card">
                            <h3>District-wise cases</h3><p class="pk-sub">Disbursed and not yet disbursed</p>
                            <div id="db-aksic-districts" class="pk-chart" role="img" aria-label="District-wise cases"></div>
                        </div>
                        <div class="pk-card">
                            <h3>Disbursed by gender</h3><p class="pk-sub">Cases with a disbursement date</p>
                            <div id="db-aksic-gender" class="pk-chart" role="img" aria-label="Disbursed by gender"></div>
                        </div>
                    </div>

                    <div class="pk-grid pk-grid-2 mt-4">
                        <div class="pk-card">
                            <h3>Quarter claim by region</h3><p class="pk-sub">Mark-up due {{ $p['quarter']['label'] }}, Rs million</p>
                            <div id="db-aksic-qregion" class="pk-chart" role="img" aria-label="Quarter claim by region"></div>
                        </div>
                        <div class="pk-card">
                            <h3>Top 10 branches by quarter claim</h3><p class="pk-sub">Rs thousand</p>
                            <div id="db-aksic-qbranch" class="pk-chart" role="img" aria-label="Top branches by quarter claim"></div>
                        </div>
                    </div>

                    <div class="pk-card mt-4">
                        <div class="pk-head" style="margin-bottom:6px">
                            <div><h3>Disbursed vs yet to be disbursed, region-wise</h3><p class="pk-sub">Amounts in Rupees</p></div>
                            @can('view aksic programme status report')<a href="{{ route('reports.aksic.programme-status') }}" class="text-sm font-semibold" style="color:var(--ak-navy)">Full programme status &rarr;</a>@endcan
                        </div>
                        @include('reports.aksic._programme-table', ['rows' => $p['regions'], 'label' => 'Region'])
                    </div>

                    @if ($aksic['budget'])
                        @php $b = $aksic['budget']; @endphp
                        <div class="pk-grid pk-grid-2 mt-4">
                            <div class="pk-card db-budget">
                                <div class="db-card-head">
                                    <div><h3>Markup budget</h3><p class="pk-sub">{{ $b['title'] }}</p></div>
                                    <a href="{{ $b['url'] }}">Open →</a>
                                </div>
                                <p class="db-budget-pct">{{ $b['percent'] }}<small>% used</small></p>
                                <div class="db-meter" role="meter" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $b['percent'] }}" aria-label="Markup budget used">
                                    <span class="{{ $b['percent'] > 100 ? 'over' : ($b['percent'] >= 85 ? 'warn' : '') }}" style="width: {{ min(100, $b['percent']) }}%"></span>
                                </div>
                                <div class="db-figs">
                                    <div><span>Allocated</span><b>{{ $rs($b['budget']) }}</b></div>
                                    <div><span>Used</span><b>{{ $rs($b['used']) }}</b></div>
                                    <div><span>Remaining</span><b @if ($b['remaining'] < 0) style="color:#b91c1c" @endif>{{ $rs($b['remaining']) }}</b></div>
                                </div>
                            </div>
                            @include('dashboard._aksic-pending')
                        </div>
                    @elseif (! empty($aksic['recent_pending']))
                        <div class="mt-4">@include('dashboard._aksic-pending')</div>
                    @endif
                @endif
            </section>
        @endif

        {{-- ========================== Account opening ========================== --}}
        @if ($accountOpenings)
            @php
                $a = $accountOpenings['totals'];
                $aofBreakdownTitle = $accountOpenings['breakdown_by'] === 'branch' ? 'Requests by branch' : 'Requests by customer category';
            @endphp
            <section aria-labelledby="db-aof">
                <div class="db-section-head">
                    <div>
                        <h2 id="db-aof">Account opening</h2>
                        <p title="{{ $accountOpenings['label'] }}">Account opening forms (AOF), approvals and products</p>
                    </div>
                    <div class="db-links">
                        {{-- "New request" lives on the Open requests page only, so it is not duplicated here. --}}
                        <a href="{{ route('account-openings.index') }}" class="ak-btn ak-btn-outline">Open requests</a>
                        <a href="{{ route('account-openings.inbox') }}" class="ak-btn ak-btn-outline">My work</a>
                        <a href="{{ route('account-openings.analytics', 'new') }}" class="ak-btn ak-btn-outline">New form analytics</a>
                        <a href="{{ route('account-openings.analytics', 'old') }}" class="ak-btn ak-btn-outline">Old form analytics</a>
                    </div>
                </div>

                <div class="ak-kpis">
                    <a href="{{ route('account-openings.index') }}" class="ak-kpi">
                        <span class="ak-kpi-icon ak-tone-navy" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M15 9h3.75M15 12h3.75M15 15h3.75M4.5 19.5h15a2.25 2.25 0 0 0 2.25-2.25V6.75A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25v10.5A2.25 2.25 0 0 0 4.5 19.5Zm6-10.125a1.875 1.875 0 1 1-3.75 0 1.875 1.875 0 0 1 3.75 0Zm1.294 6.336a6.721 6.721 0 0 1-3.17.789 6.721 6.721 0 0 1-3.168-.789 3.376 3.376 0 0 1 6.338 0Z" /></svg></span>
                        <span class="ak-kpi-body">
                            <span class="ak-kpi-label">Requests</span>
                            <span class="ak-kpi-value">{{ $n($a['requests']) }}</span>
                            <span class="ak-kpi-hint">{{ $n($a['this_month']) }} this month &middot; {{ $n($a['individual']) }} individual, {{ $n($a['entity']) }} entity</span>
                        </span>
                    </a>
                    <a href="{{ route('account-openings.index', ['filter' => ['status' => 'submitted']]) }}" class="ak-kpi{{ $a['awaiting'] ? ' ak-kpi-action' : '' }}">
                        <span class="ak-kpi-icon ak-tone-amber" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6l4 2m5-2a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" /></svg></span>
                        <span class="ak-kpi-body">
                            <span class="ak-kpi-label">Awaiting approval</span>
                            <span class="ak-kpi-value">{{ $n($a['awaiting']) }}</span>
                            <span class="ak-kpi-hint">{{ $a['awaiting'] ? 'Submitted / under review →' : 'Nothing waiting' }}</span>
                        </span>
                    </a>
                    <div class="ak-kpi">
                        <span class="ak-kpi-icon ak-tone-green" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" /></svg></span>
                        <span class="ak-kpi-body">
                            <span class="ak-kpi-label">Accounts opened</span>
                            <span class="ak-kpi-value">{{ $n($a['approved']) }}</span>
                            <span class="ak-kpi-hint">{{ $a['requests'] ? round($a['approved'] / $a['requests'] * 100, 1) : 0 }}% of requests approved</span>
                        </span>
                    </div>
                    <div class="ak-kpi">
                        <span class="ak-kpi-icon ak-tone-navy" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Zm0 0L19.5 7.125" /></svg></span>
                        <span class="ak-kpi-body">
                            <span class="ak-kpi-label">Drafts in progress</span>
                            <span class="ak-kpi-value">{{ $n($a['in_progress']) }}</span>
                            <span class="ak-kpi-hint">{{ $n($a['rejected']) }} rejected</span>
                        </span>
                    </div>
                </div>

                @if ($a['requests'] === 0)
                    <div class="db-card mt-4">
                        <div class="db-empty">
                            <b>No account opening requests yet</b>
                            <span>Requests will show here with monthly, status and product charts.</span>
                            @can('make account openings')
                                @if (\App\Support\AccountOpeningForms::enabled() !== [])
                                    <a href="{{ route('account-openings.create', \App\Support\AccountOpeningForms::isEnabled('new') ? [] : ['edition' => 'old']) }}" class="ak-btn ak-btn-primary mt-2">＋ Start the first request</a>
                                @endif
                            @endcan
                        </div>
                    </div>
                @else
                    @php
                        $cbs = $accountOpenings['cbs'];
                        $cbsSent = $a['approved'];
                    @endphp
                    <div class="ak-kpis db-kpis-2">
                        <div class="ak-kpi" title="Average days from submission to approval">
                            <span class="ak-kpi-icon ak-tone-navy" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5" /></svg></span>
                            <span class="ak-kpi-body">
                                <span class="ak-kpi-label">Average turnaround</span>
                                <span class="ak-kpi-value">{{ $a['avg_turnaround_days'] ?? '—' }}@if ($a['avg_turnaround_days'] !== null)<span class="db-kpi-unit">days</span>@endif</span>
                                <span class="ak-kpi-hint">Submission to approval</span>
                            </span>
                        </div>
                        <div class="ak-kpi" title="Submitted requests that were never returned for correction">
                            <span class="ak-kpi-icon ak-tone-green" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75m-3-7.036A11.959 11.959 0 0 1 3.598 6 11.99 11.99 0 0 0 3 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285Z" /></svg></span>
                            <span class="ak-kpi-body">
                                <span class="ak-kpi-label">First-time right</span>
                                <span class="ak-kpi-value">{{ $a['first_time_right'] ?? '—' }}@if ($a['first_time_right'] !== null)<span class="db-kpi-unit">%</span>@endif</span>
                                <span class="ak-kpi-hint">Submitted without a return</span>
                            </span>
                        </div>
                        <a href="{{ route('account-openings.index', ['filter' => ['cbs_status' => $cbs['failed'] ? 'failed' : 'acknowledged']]) }}" class="ak-kpi{{ $cbs['failed'] ? ' ak-kpi-action' : '' }}">
                            <span class="ak-kpi-icon {{ $cbs['failed'] ? 'ak-tone-amber' : 'ak-tone-navy' }}" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M12 21v-8.25M15.75 21v-8.25M8.25 21v-8.25M3 9l9-6 9 6m-1.5 12V10.332A48.36 48.36 0 0 0 12 9.75c-2.551 0-5.056.2-7.5.582V21M3 21h18M12 6.75h.008v.008H12V6.75Z" /></svg></span>
                            <span class="ak-kpi-body">
                                <span class="ak-kpi-label">Posted to core banking</span>
                                <span class="ak-kpi-value">{{ $n($a['cbs_acknowledged']) }}<span class="db-kpi-unit">/ {{ $n($cbsSent) }}</span></span>
                                <span class="ak-kpi-hint">{{ $cbs['failed'] ? $n($cbs['failed']).' failed — retry →' : $n($cbs['not_sent']).' approved, not yet sent' }}</span>
                            </span>
                        </a>
                        <div class="ak-kpi" title="Rs {{ number_format($a['initial_deposits'], 2) }}">
                            <span class="ak-kpi-icon ak-tone-green" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 18.75a60.07 60.07 0 0 1 15.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5v.75A.75.75 0 0 1 3 6h-.75m0 0v-.375c0-.621.504-1.125 1.125-1.125H20.25M2.25 6v9m18-10.5v.75c0 .414.336.75.75.75h.75m-1.5-1.5h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125h-.375m1.5-1.5H21a.75.75 0 0 0-.75.75v.75m0 0H3.75m0 0h-.375a1.125 1.125 0 0 1-1.125-1.125V15m1.5 1.5v-.75A.75.75 0 0 0 3 15h-.75M15 10.5a3 3 0 1 1-6 0 3 3 0 0 1 6 0Zm3 0h.008v.008H18V10.5Zm-12 0h.008v.008H6V10.5Z" /></svg></span>
                            <span class="ak-kpi-body">
                                <span class="ak-kpi-label">Initial deposits</span>
                                <span class="ak-kpi-value">Rs {{ $rs($a['initial_deposits']) }}</span>
                                <span class="ak-kpi-hint">across {{ $n($accountOpenings['opened_accounts']) }} {{ \Illuminate\Support\Str::plural('account', $accountOpenings['opened_accounts']) }} opened</span>
                            </span>
                        </div>
                    </div>

                    <div class="db-grid mt-4">
                        <div class="db-card">
                            <div class="db-card-head">
                                <div><h3>Requests and approvals</h3><p class="db-card-sub">By request date, last 12 months</p></div>
                            </div>
                            <div id="db-aof-monthly" class="db-chart" role="img" aria-label="Monthly account opening requests and approvals"></div>
                        </div>
                        <div class="db-card">
                            <div class="db-card-head">
                                <div><h3>Status</h3><p class="db-card-sub">All requests by current status</p></div>
                            </div>
                            <div id="db-aof-status" class="db-chart" role="img" aria-label="Requests by status"></div>
                        </div>
                    </div>

                    <div class="db-grid mt-4">
                        <div class="db-card">
                            <div class="db-card-head">
                                <div><h3>Daily activity</h3><p class="db-card-sub">Requests by request date, last 30 days</p></div>
                            </div>
                            <div id="db-aof-daily" class="db-chart-sm" role="img" aria-label="Account opening requests per day, last 30 days"></div>
                        </div>
                        <div class="db-card">
                            <div class="db-card-head">
                                <div><h3>Approval funnel</h3><p class="db-card-sub">How far requests have got</p></div>
                            </div>
                            <div id="db-aof-funnel" class="db-chart-sm" role="img" aria-label="Requests started, submitted, verified, approved and posted to core banking"></div>
                        </div>
                    </div>

                    <div class="db-grid-3 mt-4">
                        <div class="db-card">
                            <div class="db-card-head">
                                <div><h3>Turnaround time</h3><p class="db-card-sub">Approved requests, submission to approval</p></div>
                            </div>
                            @if (array_sum($accountOpenings['turnaround']) > 0)
                                <div id="db-aof-turnaround" class="db-chart-sm" role="img" aria-label="Approved requests by days taken"></div>
                            @else
                                <div class="db-card-empty">No approved requests with dates yet.</div>
                            @endif
                        </div>
                        <div class="db-card">
                            <div class="db-card-head">
                                <div><h3>Core banking posting</h3><p class="db-card-sub">Approved requests by CBS status</p></div>
                            </div>
                            @if (array_sum($cbs) > 0)
                                <div id="db-aof-cbs" class="db-chart-sm" role="img" aria-label="Approved requests by core banking status"></div>
                            @else
                                <div class="db-card-empty">Nothing approved yet.</div>
                            @endif
                        </div>
                        <div class="db-card">
                            <div class="db-card-head">
                                <div><h3>Digital vs paper</h3><p class="db-card-sub">Requests by form edition</p></div>
                            </div>
                            <div id="db-aof-editions" class="db-chart-sm" role="img" aria-label="Requests by form edition"></div>
                        </div>
                    </div>

                    <div class="db-grid mt-4">
                        <div class="db-card">
                            <div class="db-card-head">
                                <div><h3>{{ $aofBreakdownTitle }}</h3><p class="db-card-sub">Top {{ count($accountOpenings['breakdown']) }}, opened and still open</p></div>
                            </div>
                            <div id="db-aof-breakdown" class="db-chart" role="img" aria-label="{{ $aofBreakdownTitle }}"></div>
                        </div>
                        <div class="db-stack">
                            @if ($accountOpenings['products'])
                                <div class="db-card">
                                    <div class="db-card-head">
                                        <div><h3>Accounts opened by product</h3><p class="db-card-sub">Approved requests</p></div>
                                    </div>
                                    <div id="db-aof-products" class="db-chart-sm" role="img" aria-label="Accounts opened by product"></div>
                                </div>
                            @endif
                            <div class="db-card">
                                <div class="db-card-head">
                                    <div><h3>Awaiting approval</h3><p class="db-card-sub">Newest submitted requests</p></div>
                                    @if ($a['awaiting'])<a href="{{ route('account-openings.index', ['filter' => ['status' => 'submitted']]) }}">All {{ $n($a['awaiting']) }} →</a>@endif
                                </div>
                                @if (empty($accountOpenings['awaiting']))
                                    <div class="db-empty" style="min-height:120px"><span>No requests waiting.</span></div>
                                @else
                                    <ul class="db-list">
                                        @foreach ($accountOpenings['awaiting'] as $req)
                                            <li>
                                                <a href="{{ $req['url'] }}">
                                                    <span style="min-width:0">
                                                        <span class="db-l1" style="display:block">{{ $req['name'] }}</span>
                                                        <span class="db-l2" style="display:block">{{ $req['number'] }} &middot; {{ $req['branch'] }} &middot; {{ $req['form'] }}</span>
                                                    </span>
                                                    <span class="db-r"><b>{{ $req['status'] }}</b>{{ $req['date'] }}</span>
                                                </a>
                                            </li>
                                        @endforeach
                                    </ul>
                                @endif
                            </div>
                        </div>
                    </div>

                    <div class="db-grid-3 mt-4">
                        <div class="db-card">
                            <div class="db-card-head">
                                <div><h3>Account types</h3><p class="db-card-sub">Accounts opened by class</p></div>
                            </div>
                            @if ($accountOpenings['account_classes'])
                                <div id="db-aof-classes" class="db-chart-sm" role="img" aria-label="Accounts opened by class"></div>
                            @else
                                <div class="db-card-empty">No accounts opened yet.</div>
                            @endif
                        </div>
                        <div class="db-card">
                            <div class="db-card-head">
                                <div><h3>Services taken</h3><p class="db-card-sub">Share of opened accounts with each service</p></div>
                            </div>
                            @if ($accountOpenings['opened_accounts'] > 0)
                                <div id="db-aof-services" class="db-chart-sm" role="img" aria-label="Share of opened accounts with SMS alerts, digital banking, debit card and cheque book"></div>
                            @else
                                <div class="db-card-empty">No accounts opened yet.</div>
                            @endif
                        </div>
                        <div class="db-card">
                            <div class="db-card-head">
                                <div><h3>Customer risk profile</h3><p class="db-card-sub">Requests by risk category, lowest risk first</p></div>
                            </div>
                            @if ($accountOpenings['risk'])
                                <div id="db-aof-risk" class="db-chart-sm" role="img" aria-label="Requests by risk category"></div>
                            @else
                                <div class="db-card-empty">No risk category assessed yet.</div>
                            @endif
                        </div>
                    </div>
                @endif
            </section>
        @endif

        {{-- ========================== File management ========================== --}}
        @if ($files)
            @php $f = $files['totals']; @endphp
            <section aria-labelledby="db-files">
                <div class="db-section-head">
                    <div>
                        <h2 id="db-files">File management</h2>
                        <p title="{{ $files['unit_label'] }}">Digitised records, archive boxes and transfers</p>
                    </div>
                    <div class="db-links">
                        <a href="{{ route('file-management-systems.index') }}" class="ak-btn ak-btn-outline">Open files</a>
                        @can('manage boxes')
                            <a href="{{ route('file-management-systems.boxes') }}" class="ak-btn ak-btn-outline">Boxes</a>
                        @endcan
                        @can('create file management systems')
                            <a href="{{ route('file-management-systems.create') }}" class="ak-btn ak-btn-primary">＋ New file</a>
                        @endcan
                    </div>
                </div>

                <div class="ak-kpis">
                    <a href="{{ route('file-management-systems.index') }}" class="ak-kpi">
                        <span class="ak-kpi-icon ak-tone-navy" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12.75V12A2.25 2.25 0 0 1 4.5 9.75h15A2.25 2.25 0 0 1 21.75 12v.75m-8.69-6.44-2.12-2.12a1.5 1.5 0 0 0-1.061-.44H4.5A2.25 2.25 0 0 0 2.25 6v12a2.25 2.25 0 0 0 2.25 2.25h15A2.25 2.25 0 0 0 21.75 18V9a2.25 2.25 0 0 0-2.25-2.25h-5.379a1.5 1.5 0 0 1-1.06-.44Z" /></svg></span>
                        <span class="ak-kpi-body">
                            <span class="ak-kpi-label">Files</span>
                            <span class="ak-kpi-value">{{ $n($f['files']) }}</span>
                            <span class="ak-kpi-hint">{{ $n($f['this_month']) }} added this month</span>
                        </span>
                    </a>
                    <div class="ak-kpi">
                        <span class="ak-kpi-icon ak-tone-green" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M20.25 7.5l-.625 10.632a2.25 2.25 0 0 1-2.247 2.118H6.622a2.25 2.25 0 0 1-2.247-2.118L3.75 7.5m6 4.125 2.25 2.25m0 0 2.25 2.25M12 13.875l2.25-2.25M12 13.875l-2.25 2.25M3.375 7.5h17.25c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125Z" /></svg></span>
                        <span class="ak-kpi-body">
                            <span class="ak-kpi-label">Archived in boxes</span>
                            <span class="ak-kpi-value">{{ $n($f['archived']) }}</span>
                            <span class="ak-kpi-hint">{{ $n($f['active']) }} still in circulation</span>
                        </span>
                    </div>
                    <div class="ak-kpi">
                        <span class="ak-kpi-icon ak-tone-navy" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 15.75l5.159-5.159a2.25 2.25 0 0 1 3.182 0l5.159 5.159m-1.5-1.5 1.409-1.409a2.25 2.25 0 0 1 3.182 0l2.909 2.909m-18 3.75h16.5a1.5 1.5 0 0 0 1.5-1.5V6a1.5 1.5 0 0 0-1.5-1.5H3.75A1.5 1.5 0 0 0 2.25 6v12a1.5 1.5 0 0 0 1.5 1.5Zm10.5-11.25h.008v.008h-.008V8.25Zm.375 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Z" /></svg></span>
                        <span class="ak-kpi-body">
                            <span class="ak-kpi-label">Scanned pages</span>
                            <span class="ak-kpi-value">{{ $n($f['pages']) }}</span>
                            <span class="ak-kpi-hint">{{ $f['files'] ? number_format($f['pages'] / $f['files'], 1) : 0 }} pages per file</span>
                        </span>
                    </div>
                    <div class="ak-kpi{{ $f['incoming'] ? ' ak-kpi-action' : '' }}">
                        <span class="ak-kpi-icon ak-tone-amber" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M7.5 21 3 16.5m0 0L7.5 12M3 16.5h13.5m0-13.5L21 7.5m0 0L16.5 12M21 7.5H7.5" /></svg></span>
                        <span class="ak-kpi-body">
                            <span class="ak-kpi-label">Incoming transfers</span>
                            <span class="ak-kpi-value">{{ $n($f['incoming']) }}</span>
                            <span class="ak-kpi-hint">{{ $f['incoming'] ? 'Awaiting your decision' : 'None waiting' }} &middot; {{ $n($f['outgoing']) }} sent</span>
                        </span>
                    </div>
                </div>

                @if ($f['files'] === 0)
                    <div class="db-card mt-4">
                        <div class="db-empty">
                            <b>No files yet</b>
                            <span>Files will show here with monthly and category charts.</span>
                            @can('create file management systems')
                                <a href="{{ route('file-management-systems.create') }}" class="ak-btn ak-btn-primary mt-2">＋ Add the first file</a>
                            @endcan
                        </div>
                    </div>
                @else
                    <div class="db-grid mt-4">
                        <div class="db-card">
                            <div class="db-card-head">
                                <div><h3>Files added</h3><p class="db-card-sub">Per month, last 12 months</p></div>
                            </div>
                            <div id="db-files-monthly" class="db-chart" role="img" aria-label="Files added per month"></div>
                        </div>
                        <div class="db-card">
                            <div class="db-card-head">
                                <div><h3>By category</h3><p class="db-card-sub">Top {{ count($files['categories']) }} categories</p></div>
                            </div>
                            <div id="db-files-category" class="db-chart" role="img" aria-label="Files by category"></div>
                        </div>
                    </div>

                    <div class="db-card mt-4">
                        <div class="db-card-head">
                            <div><h3>Recently added</h3><p class="db-card-sub">Latest files</p></div>
                            <a href="{{ route('file-management-systems.index') }}">All files →</a>
                        </div>
                        <ul class="db-list">
                            @foreach ($files['recent'] as $file)
                                <li>
                                    <a href="{{ $file['url'] }}">
                                        <span style="min-width:0">
                                            <span class="db-l1" style="display:block">{{ $file['title'] }}</span>
                                            <span class="db-l2" style="display:block">{{ $file['digital_id'] }} &middot; {{ $file['category'] }}</span>
                                        </span>
                                        <span class="db-r">
                                            <span class="db-badge {{ $file['archived'] ? 'archived' : 'active' }}">{{ $file['archived'] ? 'Archived' : 'In circulation' }}</span>
                                            <span style="display:block;margin-top:2px">{{ $file['date'] }}</span>
                                        </span>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </section>
        @endif

    </div>

    @php
        $chartData = [
            'aksic' => $aksic && $aksic['programme']['kpis']['cases'] > 0 ? [
                'monthly' => $aksic['programme']['monthly'],
                'status' => ['labels' => array_keys($aksic['programme']['status']), 'values' => array_values($aksic['programme']['status'])],
                'districts' => [
                    'labels' => array_column($aksic['programme']['districts'], 'name'),
                    'disbursed' => array_column($aksic['programme']['districts'], 'disbursed'),
                    'pending' => array_column($aksic['programme']['districts'], 'pending'),
                ],
                'gender' => ['labels' => array_keys($aksic['programme']['gender']), 'values' => array_values($aksic['programme']['gender'])],
                'qregion' => ['labels' => array_column($aksic['programme']['quarter_regions'], 'name'), 'values' => array_map(fn ($r) => round($r['amount'] / 1000000, 2), $aksic['programme']['quarter_regions'])],
                'qbranch' => ['labels' => array_column($aksic['programme']['top_branches'], 'name'), 'values' => array_map(fn ($r) => round($r['amount'] / 1000), $aksic['programme']['top_branches'])],
            ] : null,
            'aof' => $accountOpenings && $accountOpenings['totals']['requests'] > 0 ? [
                'monthly' => $accountOpenings['monthly'],
                'status' => ['labels' => array_values(\App\Services\DashboardService::AOF_STATUSES), 'values' => array_values($accountOpenings['status'])],
                'breakdown' => [
                    'labels' => array_column($accountOpenings['breakdown'], 'label'),
                    'approved' => array_column($accountOpenings['breakdown'], 'approved'),
                    'pending' => array_column($accountOpenings['breakdown'], 'pending'),
                ],
                'products' => ['labels' => array_keys($accountOpenings['products']), 'values' => array_values($accountOpenings['products'])],
                'daily' => $accountOpenings['daily'],
                'funnel' => ['labels' => array_keys($accountOpenings['funnel']), 'values' => array_values($accountOpenings['funnel'])],
                'turnaround' => ['labels' => array_keys($accountOpenings['turnaround']), 'values' => array_values($accountOpenings['turnaround'])],
                'cbs' => ['labels' => array_values(\App\Services\DashboardService::CBS_STATES), 'values' => array_values($accountOpenings['cbs'])],
                'editions' => ['labels' => array_keys($accountOpenings['editions']), 'values' => array_values($accountOpenings['editions'])],
                'classes' => ['labels' => array_keys($accountOpenings['account_classes']), 'values' => array_values($accountOpenings['account_classes'])],
                'services' => [
                    'labels' => array_keys($accountOpenings['services']),
                    'values' => array_map(fn ($v) => $accountOpenings['opened_accounts'] ? round($v / $accountOpenings['opened_accounts'] * 100, 1) : 0, array_values($accountOpenings['services'])),
                    'counts' => array_values($accountOpenings['services']),
                ],
                'risk' => ['labels' => array_keys($accountOpenings['risk']), 'values' => array_values($accountOpenings['risk'])],
            ] : null,
            'files' => $files && $files['totals']['files'] > 0 ? [
                'monthly' => $files['monthly'],
                'categories' => ['labels' => array_keys($files['categories']), 'values' => array_values($files['categories'])],
            ] : null,
        ];
    @endphp

    @push('modals')
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) { return; }
                document.querySelectorAll('.db-page .pk-kpi-value, .db-page .ak-kpi-value').forEach(function (el) {
                    const node = el.firstChild;
                    if (! node || node.nodeType !== 3 || ! /^\d[\d,]*$/.test(node.textContent.trim())) { return; }
                    const target = parseInt(node.textContent.replace(/,/g, ''), 10);
                    if (! target || target > 1e9) { return; }
                    const t0 = performance.now();
                    const tick = function (t) {
                        const p = Math.min(1, (t - t0) / 900);
                        node.textContent = Math.round(target * (1 - Math.pow(1 - p, 3))).toLocaleString('en-US');
                        if (p < 1) { requestAnimationFrame(tick); }
                    };
                    requestAnimationFrame(tick);
                });
            });
            document.addEventListener('DOMContentLoaded', function () {
                if (typeof ApexCharts === 'undefined') { return; }
                const data = {{ Illuminate\Support\Js::from($chartData) }};
                const css = getComputedStyle(document.querySelector('.db-page'));
                const c = ['--s1', '--s2', '--s3', '--s4', '--s5', '--s6'].map(v => css.getPropertyValue(v).trim());
                const st = ['--idle', '--s1', '--ok', '--bad'].map(v => css.getPropertyValue(v).trim());
                const ink = '#475569', grid = '#e2e8f0';
                const whole = v => Math.round(v).toLocaleString();
                const intOnly = v => Number.isInteger(Math.round(+v * 1000) / 1000) ? whole(v) : '';
                // Whole-number ticks: small counts would otherwise repeat (0, 0, 1, 1 ...).
                const ticks = values => Math.max(1, Math.min(6, Math.max(0, ...values)));
                const base = {
                    chart: { fontFamily: 'inherit', toolbar: { show: false }, zoom: { enabled: false }, animations: { enabled: false } },
                    dataLabels: { enabled: false },
                    grid: { borderColor: grid, strokeDashArray: 3, padding: { left: 6, right: 8 } },
                    legend: { position: 'top', horizontalAlign: 'left', fontSize: '12px', labels: { colors: ink }, markers: { size: 6 } },
                    xaxis: { labels: { style: { colors: ink, fontSize: '11px' } }, axisBorder: { color: grid }, axisTicks: { show: false } },
                    yaxis: { labels: { style: { colors: ink, fontSize: '11px' }, formatter: intOnly }, forceNiceScale: true, min: 0 },
                    tooltip: { y: { formatter: whole } },
                    states: { active: { filter: { type: 'none' } } },
                };
                const draw = (id, opts) => {
                    const el = document.getElementById(id);
                    if (el) { new ApexCharts(el, Object.assign({}, base, opts, { chart: Object.assign({}, base.chart, opts.chart) })).render(); }
                };

                if (data.aksic) {
                    const empty = (id, text) => { const el = document.getElementById(id); if (el) { el.innerHTML = '<div class="db-empty" style="min-height:200px"><span>' + text + '</span></div>'; } };
                    draw('db-aksic-monthly', {
                        chart: { type: 'bar', height: 290 },
                        series: [{ name: 'Cases disbursed', data: data.aksic.monthly.cases }],
                        colors: [c[0]],
                        plotOptions: { bar: { columnWidth: '58%', borderRadius: 4, borderRadiusApplication: 'end' } },
                        dataLabels: { enabled: true, style: { fontSize: '10px', colors: [ink] }, offsetY: -18, formatter: v => v > 0 ? whole(v) : '' },
                        tooltip: { y: { formatter: (v, o) => whole(v) + ' cases, Rs ' + (data.aksic.monthly.amount[o.dataPointIndex] / 1000000).toFixed(1) + ' M' } },
                        xaxis: Object.assign({}, base.xaxis, { categories: data.aksic.monthly.labels }),
                        yaxis: Object.assign({}, base.yaxis, { tickAmount: ticks(data.aksic.monthly.cases) }),
                    });
                    draw('db-aksic-status', {
                        chart: { type: 'donut', height: 290 },
                        series: data.aksic.status.values,
                        labels: data.aksic.status.labels,
                        colors: [c[2], c[3]],
                        tooltip: { y: { formatter: v => whole(v) + ' cases' } },
                        stroke: { width: 2, colors: ['#fff'] },
                        legend: Object.assign({}, base.legend, { position: 'bottom', horizontalAlign: 'center' }),
                        dataLabels: { enabled: true, formatter: v => v >= 5 ? Math.round(v) + '%' : '', dropShadow: { enabled: false } },
                        plotOptions: { pie: { donut: { size: '64%', labels: { show: true, total: { show: true, label: 'Cases', color: ink, formatter: w => whole(w.globals.seriesTotals.reduce((a, b) => a + b, 0)) } } } } },
                    });
                    draw('db-aksic-districts', {
                        chart: { type: 'bar', height: 290, stacked: true },
                        series: [{ name: 'Disbursed', data: data.aksic.districts.disbursed }, { name: 'Not disbursed', data: data.aksic.districts.pending }],
                        colors: [c[2], c[3]],
                        plotOptions: { bar: { columnWidth: '60%', borderRadius: 4, borderRadiusApplication: 'end', borderRadiusWhenStacked: 'last' } },
                        stroke: { show: true, width: 2, colors: ['#fff'] },
                        xaxis: Object.assign({}, base.xaxis, { categories: data.aksic.districts.labels, labels: { rotate: -35, rotateAlways: data.aksic.districts.labels.length > 6, style: { colors: ink, fontSize: '11px' } } }),
                        yaxis: Object.assign({}, base.yaxis, { tickAmount: ticks(data.aksic.districts.disbursed.map((a, i) => a + data.aksic.districts.pending[i])) }),
                    });
                    if (data.aksic.gender.values.length) {
                        draw('db-aksic-gender', {
                            chart: { type: 'donut', height: 290 },
                            series: data.aksic.gender.values,
                            labels: data.aksic.gender.labels,
                            colors: [c[0], c[4], c[5], c[3]],
                            tooltip: { y: { formatter: v => whole(v) + ' cases' } },
                            stroke: { width: 2, colors: ['#fff'] },
                            legend: Object.assign({}, base.legend, { position: 'bottom', horizontalAlign: 'center' }),
                            dataLabels: { enabled: true, formatter: v => v >= 5 ? Math.round(v) + '%' : '', dropShadow: { enabled: false } },
                            plotOptions: { pie: { donut: { size: '64%', labels: { show: true, total: { show: true, label: 'Disbursed', color: ink, formatter: w => whole(w.globals.seriesTotals.reduce((a, b) => a + b, 0)) } } } } },
                        });
                    } else { empty('db-aksic-gender', 'No disbursed cases yet.'); }
                    if (data.aksic.qregion.values.some(v => v > 0)) {
                        draw('db-aksic-qregion', {
                            chart: { type: 'bar', height: 290 },
                            series: [{ name: 'Quarter claim (Rs M)', data: data.aksic.qregion.values }],
                            colors: [c[5]],
                            plotOptions: { bar: { columnWidth: '50%', borderRadius: 4, borderRadiusApplication: 'end' } },
                            dataLabels: { enabled: true, offsetY: -18, style: { fontSize: '10px', colors: [ink] }, formatter: v => v.toFixed(2) },
                            tooltip: { y: { formatter: v => 'Rs ' + v.toFixed(2) + ' M' } },
                            xaxis: Object.assign({}, base.xaxis, { categories: data.aksic.qregion.labels }),
                            yaxis: Object.assign({}, base.yaxis, { labels: { style: { colors: ink, fontSize: '11px' }, formatter: v => (+v).toFixed(0) } }),
                        });
                    } else { empty('db-aksic-qregion', 'No mark-up falls due this quarter (repayment schedules not generated yet).'); }
                    if (data.aksic.qbranch.values.length) {
                        draw('db-aksic-qbranch', {
                            chart: { type: 'bar', height: Math.max(220, data.aksic.qbranch.labels.length * 32 + 80) },
                            series: [{ name: 'Quarter claim (Rs 000)', data: data.aksic.qbranch.values }],
                            colors: [c[1]],
                            plotOptions: { bar: { horizontal: true, barHeight: '62%', borderRadius: 4, borderRadiusApplication: 'end' } },
                            dataLabels: { enabled: true, style: { fontSize: '10px' }, formatter: whole },
                            tooltip: { y: { formatter: v => 'Rs ' + whole(v) + ' thousand' } },
                            xaxis: Object.assign({}, base.xaxis, { categories: data.aksic.qbranch.labels, labels: { style: { colors: ink, fontSize: '11px' }, formatter: intOnly } }),
                            yaxis: { labels: { style: { colors: ink, fontSize: '12px' }, maxWidth: 170 } },
                        });
                    } else { empty('db-aksic-qbranch', 'No branch claim for this quarter yet.'); }
                }

                if (data.aof) {
                    draw('db-aof-monthly', {
                        chart: { type: 'bar', height: 290 },
                        series: [
                            { name: 'Requests', data: data.aof.monthly.total },
                            { name: 'Approved', data: data.aof.monthly.approved },
                        ],
                        colors: [c[0], c[1]],
                        plotOptions: { bar: { columnWidth: '58%', borderRadius: 4, borderRadiusApplication: 'end' } },
                        stroke: { show: true, width: 2, colors: ['#fff'] },
                        xaxis: Object.assign({}, base.xaxis, { categories: data.aof.monthly.labels }),
                        yaxis: Object.assign({}, base.yaxis, { tickAmount: ticks(data.aof.monthly.total) }),
                    });
                    draw('db-aof-status', {
                        chart: { type: 'donut', height: 290 },
                        series: data.aof.status.values,
                        labels: data.aof.status.labels,
                        colors: c,
                        stroke: { width: 2, colors: ['#fff'] },
                        tooltip: { y: { formatter: v => whole(v) + ' requests' } },
                        legend: Object.assign({}, base.legend, { position: 'bottom', horizontalAlign: 'center' }),
                        dataLabels: { enabled: true, formatter: v => v >= 5 ? Math.round(v) + '%' : '', dropShadow: { enabled: false } },
                        plotOptions: { pie: { donut: { size: '64%', labels: { show: true, total: { show: true, label: 'Requests', color: ink, formatter: w => whole(w.globals.seriesTotals.reduce((a, b) => a + b, 0)) } } } } },
                    });
                    draw('db-aof-breakdown', {
                        chart: { type: 'bar', height: Math.max(190, data.aof.breakdown.labels.length * 34 + 90), stacked: true },
                        series: [
                            { name: 'Opened', data: data.aof.breakdown.approved },
                            { name: 'Still open', data: data.aof.breakdown.pending },
                        ],
                        colors: [c[0], c[1]],
                        plotOptions: { bar: { horizontal: true, barHeight: '62%', borderRadius: 4, borderRadiusApplication: 'end', borderRadiusWhenStacked: 'last' } },
                        stroke: { show: true, width: 2, colors: ['#fff'] },
                        xaxis: Object.assign({}, base.xaxis, { categories: data.aof.breakdown.labels, tickAmount: ticks(data.aof.breakdown.approved.map((a, i) => a + data.aof.breakdown.pending[i])), labels: { style: { colors: ink, fontSize: '11px' }, formatter: intOnly } }),
                        yaxis: { labels: { style: { colors: ink, fontSize: '12px' }, maxWidth: 190 } },
                    });
                    draw('db-aof-daily', {
                        chart: { type: 'bar', height: 250 },
                        series: [{ name: 'Requests', data: data.aof.daily.total }],
                        colors: [c[0]],
                        plotOptions: { bar: { columnWidth: '62%', borderRadius: 3, borderRadiusApplication: 'end' } },
                        legend: { show: false },
                        xaxis: Object.assign({}, base.xaxis, { categories: data.aof.daily.labels, tickAmount: 6, labels: { rotate: 0, hideOverlappingLabels: true, style: { colors: ink, fontSize: '11px' } } }),
                        yaxis: Object.assign({}, base.yaxis, { tickAmount: ticks(data.aof.daily.total) }),
                    });
                    const started = Math.max(1, data.aof.funnel.values[0]);
                    draw('db-aof-funnel', {
                        chart: { type: 'bar', height: 250 },
                        series: [{ name: 'Requests', data: data.aof.funnel.values }],
                        colors: [c[0]],
                        plotOptions: { bar: { horizontal: true, barHeight: '62%', borderRadius: 4, borderRadiusApplication: 'end', dataLabels: { position: 'top' } } },
                        dataLabels: { enabled: true, offsetX: 44, formatter: v => whole(v) + ' · ' + Math.round(v / started * 100) + '%', style: { fontSize: '11px', fontWeight: 600, colors: [ink] }, dropShadow: { enabled: false } },
                        legend: { show: false },
                        xaxis: Object.assign({}, base.xaxis, { categories: data.aof.funnel.labels, max: started * 1.35, tickAmount: 3, labels: { show: false } }),
                        yaxis: { labels: { style: { colors: ink, fontSize: '12px' }, maxWidth: 150 } },
                        grid: Object.assign({}, base.grid, { xaxis: { lines: { show: false } }, yaxis: { lines: { show: false } } }),
                        tooltip: { y: { formatter: v => whole(v) + ' requests (' + Math.round(v / started * 100) + '% of started)' } },
                    });
                    draw('db-aof-turnaround', {
                        chart: { type: 'bar', height: 250 },
                        series: [{ name: 'Approved requests', data: data.aof.turnaround.values }],
                        colors: [c[2]],
                        plotOptions: { bar: { columnWidth: '52%', borderRadius: 4, borderRadiusApplication: 'end' } },
                        legend: { show: false },
                        xaxis: Object.assign({}, base.xaxis, { categories: data.aof.turnaround.labels }),
                        yaxis: Object.assign({}, base.yaxis, { tickAmount: ticks(data.aof.turnaround.values) }),
                    });
                    draw('db-aof-cbs', {
                        chart: { type: 'donut', height: 250 },
                        series: data.aof.cbs.values,
                        labels: data.aof.cbs.labels,
                        colors: st,
                        stroke: { width: 2, colors: ['#fff'] },
                        tooltip: { y: { formatter: v => whole(v) + ' requests' } },
                        legend: Object.assign({}, base.legend, { position: 'bottom', horizontalAlign: 'center' }),
                        dataLabels: { enabled: false },
                        plotOptions: { pie: { donut: { size: '66%', labels: { show: true, total: { show: true, label: 'Approved', color: ink, formatter: w => whole(w.globals.seriesTotals.reduce((a, b) => a + b, 0)) } } } } },
                    });
                    draw('db-aof-editions', {
                        chart: { type: 'donut', height: 250 },
                        series: data.aof.editions.values,
                        labels: data.aof.editions.labels,
                        colors: [c[0], c[3]],
                        stroke: { width: 2, colors: ['#fff'] },
                        tooltip: { y: { formatter: v => whole(v) + ' requests' } },
                        legend: Object.assign({}, base.legend, { position: 'bottom', horizontalAlign: 'center' }),
                        dataLabels: { enabled: true, formatter: v => v >= 5 ? Math.round(v) + '%' : '', dropShadow: { enabled: false } },
                        plotOptions: { pie: { donut: { size: '66%', labels: { show: true, total: { show: true, label: 'Requests', color: ink, formatter: w => whole(w.globals.seriesTotals.reduce((a, b) => a + b, 0)) } } } } },
                    });
                    draw('db-aof-classes', {
                        chart: { type: 'donut', height: 250 },
                        series: data.aof.classes.values,
                        labels: data.aof.classes.labels,
                        colors: [c[0], c[2], c[5]],
                        stroke: { width: 2, colors: ['#fff'] },
                        tooltip: { y: { formatter: v => whole(v) + ' accounts' } },
                        legend: Object.assign({}, base.legend, { position: 'bottom', horizontalAlign: 'center' }),
                        dataLabels: { enabled: true, formatter: v => v >= 5 ? Math.round(v) + '%' : '', dropShadow: { enabled: false } },
                        plotOptions: { pie: { donut: { size: '66%', labels: { show: true, total: { show: true, label: 'Accounts', color: ink, formatter: w => whole(w.globals.seriesTotals.reduce((a, b) => a + b, 0)) } } } } },
                    });
                    draw('db-aof-services', {
                        chart: { type: 'bar', height: 250 },
                        series: [{ name: 'Share of accounts', data: data.aof.services.values }],
                        colors: [c[0]],
                        plotOptions: { bar: { horizontal: true, barHeight: '56%', borderRadius: 4, borderRadiusApplication: 'end' } },
                        dataLabels: { enabled: true, formatter: v => Math.round(v) + '%', offsetX: 0, style: { fontSize: '11px', fontWeight: 600, colors: ['#fff'] }, dropShadow: { enabled: false } },
                        legend: { show: false },
                        xaxis: Object.assign({}, base.xaxis, { categories: data.aof.services.labels, min: 0, max: 100, tickAmount: 4, labels: { style: { colors: ink, fontSize: '11px' }, formatter: v => Math.round(v) + '%' } }),
                        yaxis: { labels: { style: { colors: ink, fontSize: '12px' }, maxWidth: 140 } },
                        tooltip: { y: { formatter: (v, o) => Math.round(v) + '% (' + whole(data.aof.services.counts[o.dataPointIndex]) + ' accounts)' } },
                    });
                    draw('db-aof-risk', {
                        chart: { type: 'bar', height: Math.max(200, data.aof.risk.labels.length * 34 + 70) },
                        series: [{ name: 'Requests', data: data.aof.risk.values }],
                        colors: [c[1]],
                        plotOptions: { bar: { horizontal: true, barHeight: '58%', borderRadius: 4, borderRadiusApplication: 'end' } },
                        legend: { show: false },
                        xaxis: Object.assign({}, base.xaxis, { categories: data.aof.risk.labels, tickAmount: ticks(data.aof.risk.values), labels: { style: { colors: ink, fontSize: '11px' }, formatter: intOnly } }),
                        yaxis: { labels: { style: { colors: ink, fontSize: '12px' }, maxWidth: 150 } },
                    });
                    if (data.aof.products.labels.length) {
                        draw('db-aof-products', {
                            chart: { type: 'bar', height: Math.max(170, data.aof.products.labels.length * 32 + 70) },
                            series: [{ name: 'Accounts', data: data.aof.products.values }],
                            colors: [c[0]],
                            plotOptions: { bar: { horizontal: true, barHeight: '60%', borderRadius: 4, borderRadiusApplication: 'end' } },
                            legend: { show: false },
                            xaxis: Object.assign({}, base.xaxis, { categories: data.aof.products.labels, tickAmount: ticks(data.aof.products.values), labels: { style: { colors: ink, fontSize: '11px' }, formatter: intOnly } }),
                            yaxis: { labels: { style: { colors: ink, fontSize: '12px' }, maxWidth: 170 } },
                        });
                    }
                }

                if (data.files) {
                    draw('db-files-monthly', {
                        chart: { type: 'area', height: 290 },
                        series: [{ name: 'Files added', data: data.files.monthly.total }],
                        colors: [c[0]],
                        stroke: { curve: 'monotoneCubic', width: 2 },
                        fill: { type: 'gradient', gradient: { opacityFrom: 0.28, opacityTo: 0.02 } },
                        markers: { size: 0, hover: { size: 5 } },
                        legend: { show: false },
                        xaxis: Object.assign({}, base.xaxis, { categories: data.files.monthly.labels }),
                        yaxis: Object.assign({}, base.yaxis, { tickAmount: ticks(data.files.monthly.total) }),
                    });
                    draw('db-files-category', {
                        chart: { type: 'bar', height: Math.max(190, data.files.categories.labels.length * 34 + 80) },
                        series: [{ name: 'Files', data: data.files.categories.values }],
                        colors: [c[0]],
                        plotOptions: { bar: { horizontal: true, barHeight: '60%', borderRadius: 4, borderRadiusApplication: 'end' } },
                        legend: { show: false },
                        xaxis: Object.assign({}, base.xaxis, { categories: data.files.categories.labels, tickAmount: ticks(data.files.categories.values), labels: { style: { colors: ink, fontSize: '11px' }, formatter: intOnly } }),
                        yaxis: { labels: { style: { colors: ink, fontSize: '12px' }, maxWidth: 190 } },
                    });
                }
            });
        </script>
    @endpush
</x-app-layout>
