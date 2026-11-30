@include('reports.aksic-markup._heading', ['number' => 6])
@php
    $u = $report['undisbursed'];
    $t = $report['totals'];
    $ratePct = fn (float $v): string => number_format($v, 2).'%';
    $sr = 0;
@endphp
<table class="mk-table">
    <thead>
        <tr><th colspan="5" class="mk-caption">PART A &mdash; UNDISBURSED SUMMARY (sanctioned but not disbursed)</th></tr>
        <tr><th class="ctr">Sr.</th><th>Region</th><th>District</th><th class="num">Cases</th><th class="num">Amount (Rs)</th></tr>
    </thead>
    <tbody>
        @foreach ($report['regions'] as $region)
            @foreach ($region['districts'] as $d)
                <tr>
                    <td class="ctr">{{ ++$sr }}</td>
                    <td>{{ $loop->first ? $region['name'] : '' }}</td>
                    <td>{{ $d['district'] }}</td>
                    <td class="num">{{ number_format($d['undisbursed_cases']) }}</td>
                    <td class="num">{{ $money($d['undisbursed_amount']) }}</td>
                </tr>
            @endforeach
            <tr class="mk-subtotal">
                <td colspan="3">{{ $region['name'] }} Region</td>
                <td class="num">{{ number_format($region['totals']['undisbursed_cases']) }}</td>
                <td class="num">{{ $money($region['totals']['undisbursed_amount']) }}</td>
            </tr>
        @endforeach
    </tbody>
    <tfoot>
        <tr>
            <td colspan="3">GRAND TOTAL</td>
            <td class="num">{{ number_format($t['undisbursed_cases']) }}</td>
            <td class="num">{{ $money($t['undisbursed_amount']) }}</td>
        </tr>
    </tfoot>
</table>

<table class="mk-table">
    <thead>
        <tr><th colspan="2" class="mk-caption">PART B &mdash; PRINCIPAL UTILISATION</th></tr>
    </thead>
    <tbody>
        <tr><td>Total utilisation (disbursed + undisbursed)</td><td class="num">{{ $money($u['total']['principal']) }}</td></tr>
        <tr><td>Less: undisbursed</td><td class="num">{{ $money($u['undisbursed']['principal']) }}</td></tr>
        <tr class="mk-subtotal"><td>Disbursed</td><td class="num">{{ $money($u['disbursed']['principal']) }}</td></tr>
    </tbody>
</table>

<table class="mk-table">
    <thead>
        <tr><th colspan="5" class="mk-caption">PART C &mdash; AVERAGE RATE OF RETURN (per annum)</th></tr>
        <tr><th>Particulars</th><th class="num">Cases</th><th class="num">Principal (Rs)</th><th class="num">Mark-up (Rs)</th><th class="num">Avg rate of return</th></tr>
    </thead>
    <tbody>
        @foreach (['disbursed' => 'Disbursed', 'undisbursed' => 'Undisbursed'] as $key => $label)
            <tr>
                <td>{{ $label }}</td>
                <td class="num">{{ number_format($u[$key]['cases']) }}</td>
                <td class="num">{{ $money($u[$key]['principal']) }}</td>
                <td class="num">{{ $money($u[$key]['markup']) }}</td>
                <td class="num">{{ $ratePct($u[$key]['rate']) }}</td>
            </tr>
        @endforeach
    </tbody>
    <tfoot>
        <tr>
            <td>Total</td>
            <td class="num">{{ number_format($u['total']['cases']) }}</td>
            <td class="num">{{ $money($u['total']['principal']) }}</td>
            <td class="num">{{ $money($u['total']['markup']) }}</td>
            <td class="num">{{ $ratePct($u['total']['rate']) }}</td>
        </tr>
    </tfoot>
</table>
<p class="mk-foot">
    {{ number_format($u['total']['cases']) }} consented cases. Rates: SBP 1-Year KIBOR on sanction date + spread as recorded on each case. Disbursed mark-up = lifetime mark-up per borrower ledger (amortisation schedule).
    Undisbursed mark-up estimated at each case's rate (latest recorded KIBOR + 2% where the case has none)
    @if ($u['ledger_factor'] !== null)
        &times; ledger factor {{ number_format($u['ledger_factor'], 4) }} (disbursed ledger mark-up &divide; disbursed principal &times; rate).
    @else
        &times; its projected repayment schedule (no disbursed ledger yet to derive a factor).
    @endif
    Average rate weighted by principal.
    @if ($u['disbursed_rate_min'] !== null)
        Disbursed rates range {{ $ratePct($u['disbursed_rate_min']) }}&ndash;{{ $ratePct($u['disbursed_rate_max']) }}.
    @endif
</p>
@if (($report['awaiting']['cases'] ?? 0) > 0)
    <p class="mk-foot">
        PART D &mdash; CONSENT AWAITED: {{ number_format($report['awaiting']['cases']) }} cases, principal Rs {{ $money($report['awaiting']['principal']) }},
        estimated mark-up Rs {{ $money($report['awaiting']['markup']) }} (average rate {{ number_format($report['awaiting']['rate'], 2) }}%).
        Included in the quota utilisation; not in Parts A&ndash;C.
    </p>
@endif
