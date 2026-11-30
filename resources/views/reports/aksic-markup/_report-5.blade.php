@include('reports.aksic-markup._heading', ['number' => 5])
@php $t = $report['totals']; @endphp
<table class="mk-table mk-narrow">
    <thead>
        <tr><th colspan="4" class="mk-caption">GRAND TOTAL &mdash; ALL CATEGORIES</th></tr>
        <tr><th>Category</th><th class="num">Quota</th><th class="num">Utilised</th><th class="num">Utilisation %</th></tr>
    </thead>
    <tbody>
        @foreach ($categories as $key => [$label])
            @php $c = $t['categories'][$key]; @endphp
            <tr>
                <td>{{ $label }} ({{ $share($c['share']) }})</td>
                <td class="num">{{ $money($c['quota']) }}</td>
                <td class="num">{{ $money($c['utilised']) }}</td>
                <td class="num">{{ $rate($c['utilised'], $c['quota'], 1) }}</td>
            </tr>
        @endforeach
    </tbody>
    <tfoot>
        @php
            $q = collect($t['categories'])->sum('quota');
            $u = collect($t['categories'])->sum('utilised');
        @endphp
        <tr>
            <td>TOTAL</td>
            <td class="num">{{ $money($q) }}</td>
            <td class="num">{{ $money($u) }}</td>
            <td class="num">{{ $rate($u, $q, 1) }}</td>
        </tr>
    </tfoot>
</table>
