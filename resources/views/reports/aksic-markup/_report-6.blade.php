@include('reports.aksic-markup._heading', ['number' => 6])
@php
    $u = $report['undisbursed'];
    $t = $report['totals'];
    $ratePct = fn (float $v): string => number_format($v, 2).'%';
@endphp
<table class="mk-table">
    <thead>
        <tr><th colspan="4" class="mk-caption">Part A - Undisbursed summary (consent received, not yet disbursed)</th></tr>
        <tr><th>Region</th><th>District</th><th class="num">Cases</th><th class="num">Amount</th></tr>
    </thead>
    <tbody>
        @foreach ($report['regions'] as $region)
            @foreach ($region['districts'] as $d)
                <tr>
                    <td>{{ $loop->first ? $region['name'] : '' }}</td>
                    <td>{{ $d['district'] }}</td>
                    <td class="num">{{ number_format($d['undisbursed_cases']) }}</td>
                    <td class="num">{{ $money($d['undisbursed_amount']) }}</td>
                </tr>
            @endforeach
            <tr class="mk-subtotal">
                <td colspan="2">{{ $region['name'] }} Region Total</td>
                <td class="num">{{ number_format($region['totals']['undisbursed_cases']) }}</td>
                <td class="num">{{ $money($region['totals']['undisbursed_amount']) }}</td>
            </tr>
        @endforeach
    </tbody>
    <tfoot>
        <tr>
            <td colspan="2">Grand Total</td>
            <td class="num">{{ number_format($t['undisbursed_cases']) }}</td>
            <td class="num">{{ $money($t['undisbursed_amount']) }}</td>
        </tr>
    </tfoot>
</table>

<table class="mk-table mk-narrow">
    <thead>
        <tr><th colspan="2" class="mk-caption">Part B - Principal utilisation</th></tr>
    </thead>
    <tbody>
        <tr><td>Total utilisation (disbursed + undisbursed)</td><td class="num">{{ $money($u['total']['principal']) }}</td></tr>
        <tr><td>Less: undisbursed</td><td class="num">{{ $money($u['undisbursed']['principal']) }}</td></tr>
    </tbody>
    <tfoot>
        <tr><td>Disbursed</td><td class="num">{{ $money($u['disbursed']['principal']) }}</td></tr>
    </tfoot>
</table>

<table class="mk-table mk-narrow">
    <thead>
        <tr><th colspan="5" class="mk-caption">Part C - Average rate of return (per annum)</th></tr>
        <tr><th></th><th class="num">Cases</th><th class="num">Principal</th><th class="num">Mark-up</th><th class="num">Avg rate of return</th></tr>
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
    {{ number_format($u['total']['cases']) }} cases ({{ number_format($u['disbursed']['cases']) }} disbursed, {{ number_format($u['undisbursed']['cases']) }} undisbursed).
    Rate = SBP 1-year KIBOR on sanction + spread as recorded on each case (latest recorded KIBOR + 2% where a case has none); average weighted by principal.
    Disbursed mark-up is the ledger (amortisation schedule) total; undisbursed mark-up is the schedule projected from {{ $asOn->format('d.m.Y') }} at the case's rate.
    @if ($u['disbursed_rate_min'] !== null)
        Disbursed rates range from {{ $ratePct($u['disbursed_rate_min']) }} to {{ $ratePct($u['disbursed_rate_max']) }}.
    @endif
</p>
