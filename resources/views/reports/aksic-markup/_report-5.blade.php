@include('reports.aksic-markup._heading', ['number' => 5])
@php $t = $report['totals']; @endphp
<table class="mk-table">
    <thead>
        <tr><th>Category</th><th class="num">Quota</th><th class="num">Utilised</th><th class="num">Utilisation %</th></tr>
    </thead>
    <tbody>
        @foreach ($categories as $key => [$label])
            @php $c = $t['categories'][$key]; @endphp
            <tr>
                <td>{{ $label }}</td>
                <td class="num">{{ $money($c['quota']) }}</td>
                <td class="num">{{ $money($c['utilised']) }}</td>
                <td class="num">{{ $rate($c['utilised'], $c['quota']) }}</td>
            </tr>
        @endforeach
    </tbody>
    <tfoot>
        @php
            $q = collect($t['categories'])->sum('quota');
            $u = collect($t['categories'])->sum('utilised');
        @endphp
        <tr>
            <td>Total</td>
            <td class="num">{{ $money($q) }}</td>
            <td class="num">{{ $money($u) }}</td>
            <td class="num">{{ $rate($u, $q) }}</td>
        </tr>
    </tfoot>
</table>
