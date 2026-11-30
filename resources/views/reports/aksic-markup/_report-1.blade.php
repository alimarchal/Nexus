@include('reports.aksic-markup._heading', ['number' => $number])
<table class="mk-table mk-narrow mk-budget">
    @if (($measure ?? 'markup') === 'principal')
        <tr><td><strong>Prog Size (Tent)</strong></td><td class="num"><strong>{{ $money(config('aksic.principal_programme_size')) }}</strong></td></tr>
    @else
        <tr><td><strong>Budget (Rs)</strong></td><td class="num"><strong>{{ $money($report['budget']?->total_amount ?? 0) }}</strong></td></tr>
    @endif
</table>
<table class="mk-table">
    <thead>
        <tr>
            <th>Region</th><th>District</th><th class="num">Population %</th><th class="num">Quota</th>
            <th class="num">Utilised</th><th class="num">Remaining</th><th class="num">Utilisation %</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($report['regions'] as $region)
            @foreach ($region['districts'] as $d)
                <tr>
                    <td>{{ $loop->first ? $region['name'] : '' }}</td>
                    <td>{{ $d['district'] }}</td>
                    <td class="num">{{ $pct($d['population_percentage']) }}</td>
                    <td class="num">{{ $money($d['quota']) }}</td>
                    <td class="num">{{ $money($d['utilised']) }}</td>
                    <td class="num {{ $d['quota'] - $d['utilised'] < 0 ? 'neg' : '' }}">{{ $money($d['quota'] - $d['utilised']) }}</td>
                    <td class="num">{{ $rate($d['utilised'], $d['quota']) }}</td>
                </tr>
            @endforeach
            @php $t = $region['totals']; @endphp
            <tr class="mk-subtotal">
                <td colspan="2">{{ $region['name'] }} Region</td>
                <td class="num">{{ $pct($t['population_percentage']) }}</td>
                <td class="num">{{ $money($t['quota']) }}</td>
                <td class="num">{{ $money($t['utilised']) }}</td>
                <td class="num">{{ $money($t['quota'] - $t['utilised']) }}</td>
                <td class="num">{{ $rate($t['utilised'], $t['quota']) }}</td>
            </tr>
        @endforeach
    </tbody>
    <tfoot>
        @php $t = $report['totals']; @endphp
        <tr>
            <td colspan="2">GRAND TOTAL</td>
            <td class="num">{{ $pct($t['population_percentage']) }}</td>
            <td class="num">{{ $money($t['quota']) }}</td>
            <td class="num">{{ $money($t['utilised']) }}</td>
            <td class="num">{{ $money($t['quota'] - $t['utilised']) }}</td>
            <td class="num">{{ $rate($t['utilised'], $t['quota']) }}</td>
        </tr>
    </tfoot>
</table>
<p class="mk-foot">Population share per the district rules (total {{ $pct($report['totals']['population_percentage']) }}). Quota = the district's allocation in the active mark-up budget. Utilised = disbursed + pipeline. District quotas by borrower domicile. Category detail in report 2.</p>
