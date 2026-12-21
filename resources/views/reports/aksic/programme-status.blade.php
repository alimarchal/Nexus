@php
    $o = $data['overall'];
    $money = fn ($v) => number_format((float) $v, 0);
    $pct = fn ($part, $whole) => $whole > 0 ? round($part / $whole * 100, 1) : 0;
    $casesPct = $pct($o['disbursed'], $o['cases']);
    $amountPct = $pct($o['disbursed_amount'], $o['amount']);
    $routeName = \App\Support\AksicReports::route('programme-status');
@endphp

<x-app-layout>
    <x-slot name="header">
        <x-page-header title="Programme status" :createRoute="null" createLabel="" :showSearch="false" :showRefresh="true" backRoute="reports.index">
            <a href="{{ route($routeName.'.export') }}" class="nexus-toolbar-action print:hidden px-3 text-xs font-semibold" title="Download as CSV (opens in Excel)">Excel</a>
            <button type="button" onclick="window.print()" class="nexus-toolbar-action print:hidden px-3 text-xs font-semibold" title="Print">Print</button>
        </x-page-header>
    </x-slot>

    @include('aksics._ui-style')
    @include('aksics._programme-style')

    <div class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
        <div class="pk-head" style="margin-bottom:0">
            <div>
                <h2>AKSIC PM Youth Loan Programme &mdash; Status</h2>
                <p class="pk-sub">{{ $data['office']['label'] }} &middot; as on {{ $generatedAt->format('d-m-Y H:i') }} &middot; a case with no disbursement date is not disbursed</p>
            </div>
            <div class="pk-noprint" style="display:flex;gap:8px">
                <a href="{{ route('dashboard.section', 'aksic') }}" class="ak-btn ak-btn-outline">Dashboard</a>
                <a href="{{ route('aksic.index') }}" class="ak-btn ak-btn-outline">Open cases</a>
            </div>
        </div>

        {{-- A. Overall --}}
        <section class="pk-card" aria-labelledby="pk-overall">
            <div class="pk-head">
                <div><h3 id="pk-overall">A. Overall</h3><p class="pk-sub">All sanctioned cases by disbursement status</p></div>
            </div>
            <div class="pk-split" role="img" aria-label="{{ $casesPct }}% of cases disbursed">
                <span style="width: {{ $casesPct }}%"></span><span style="width: {{ $o['cases'] ? 100 - $casesPct : 0 }}%"></span>
            </div>
            <div class="pk-legend"><span><i style="background:#1baf7a"></i>Disbursed {{ $casesPct }}% of cases &middot; {{ $amountPct }}% of amount</span><span><i style="background:#eda100"></i>Sanctioned, not disbursed</span></div>
            <div class="pk-table-wrap" style="margin-top:12px">
                <table class="pk-table">
                    <thead><tr><th>#</th><th class="l">Status</th><th>Cases</th><th>% of cases</th><th>Amount (Rs)</th><th>% of amount</th></tr></thead>
                    <tbody>
                        <tr><td>1</td><td class="l"><b>Disbursed</b></td><td>{{ number_format($o['disbursed']) }}</td><td>{{ $casesPct }}%</td><td>{{ $money($o['disbursed_amount']) }}</td><td>{{ $amountPct }}%</td></tr>
                        <tr><td>2</td><td class="l"><b>Sanctioned - not disbursed</b></td><td>{{ number_format($o['pending']) }}</td><td>{{ $o['cases'] ? round(100 - $casesPct, 1) : 0 }}%</td><td>{{ $money($o['pending_amount']) }}</td><td>{{ $o['amount'] ? round(100 - $amountPct, 1) : 0 }}%</td></tr>
                    </tbody>
                    <tfoot><tr><td></td><td class="l">All cases</td><td>{{ number_format($o['cases']) }}</td><td>{{ $o['cases'] ? '100%' : '0%' }}</td><td>{{ $money($o['amount']) }}</td><td>{{ $o['amount'] ? '100%' : '0%' }}</td></tr></tfoot>
                </table>
            </div>
        </section>

        <section class="pk-card" aria-labelledby="pk-region">
            <div class="pk-head"><div><h3 id="pk-region">B. Region-wise</h3><p class="pk-sub">Region of the case's branch</p></div></div>
            @include('reports.aksic._programme-table', ['rows' => $data['regions'], 'label' => 'Region'])
        </section>

        <section class="pk-card" aria-labelledby="pk-district">
            <div class="pk-head"><div><h3 id="pk-district">C. District-wise</h3><p class="pk-sub">District of the case</p></div></div>
            @include('reports.aksic._programme-table', ['rows' => $data['districts'], 'label' => 'District', 'showRegion' => true])
        </section>

        <section class="pk-card" aria-labelledby="pk-branch">
            <div class="pk-head">
                <div><h3 id="pk-branch">D. Branch-wise</h3><p class="pk-sub">{{ count($data['branches']) }} {{ \Illuminate\Support\Str::plural('branch', count($data['branches'])) }}, grouped by region</p></div>
                <input type="search" class="pk-search pk-noprint" id="pk-branch-search" placeholder="Search branch or region" aria-label="Search branches">
            </div>
            @include('reports.aksic._programme-table', ['rows' => $data['branches'], 'label' => 'Branch', 'showRegion' => true, 'tableId' => 'pk-branch-table'])
        </section>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const box = document.getElementById('pk-branch-search');
            if (!box) { return; }
            box.addEventListener('input', function () {
                const q = box.value.trim().toLowerCase();
                document.querySelectorAll('#pk-branch-table tbody tr[data-search]').forEach(function (tr) {
                    tr.style.display = tr.dataset.search.indexOf(q) === -1 ? 'none' : '';
                });
            });
        });
    </script>
</x-app-layout>
