@include('reports.aksic-markup._heading', ['number' => 2])
@php
    $rowsFor = function (array $figures) use ($categories) {
        return collect($categories)->map(fn ($meta, $key) => [$meta[0], $figures['categories'][$key]]);
    };
    $totalsOf = fn (array $figures) => [collect($figures['categories'])->sum('quota'), collect($figures['categories'])->sum('utilised')];
@endphp
<table class="mk-table">
    <thead>
        <tr>
            <th>Region</th><th>District</th><th>Category</th><th class="num">Share</th>
            <th class="num">Quota</th><th class="num">Utilised</th><th class="num">Remaining</th><th class="num">Utilisation %</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($report['regions'] as $region)
            @foreach ($region['districts'] as $d)
                @foreach ($categories as $key => [$label])
                    @php $c = $d['categories'][$key]; @endphp
                    <tr>
                        <td>{{ $loop->parent->first && $loop->first ? $region['name'] : '' }}</td>
                        <td>{{ $loop->first ? $d['district'] : '' }}</td>
                        <td>{{ $label }}</td>
                        <td class="num">{{ $share($c['share']) }}</td>
                        <td class="num">{{ $money($c['quota']) }}</td>
                        <td class="num">{{ $money($c['utilised']) }}</td>
                        <td class="num {{ $c['quota'] - $c['utilised'] < 0 ? 'neg' : '' }}">{{ $money($c['quota'] - $c['utilised']) }}</td>
                        <td class="num">{{ $rate($c['utilised'], $c['quota']) }}</td>
                    </tr>
                @endforeach
                @php [$q, $u] = $totalsOf($d); @endphp
                <tr class="mk-subtotal">
                    <td colspan="4">{{ $d['district'] }} total</td>
                    <td class="num">{{ $money($q) }}</td><td class="num">{{ $money($u) }}</td><td class="num">{{ $money($q - $u) }}</td><td class="num">{{ $rate($u, $q) }}</td>
                </tr>
            @endforeach
            @foreach ($categories as $key => [$label])
                @php $c = $region['totals']['categories'][$key]; @endphp
                <tr class="mk-subtotal">
                    <td colspan="2">{{ $region['name'] }} region</td>
                    <td>{{ $label }}</td>
                    <td class="num">{{ $share($c['share']) }}</td>
                    <td class="num">{{ $money($c['quota']) }}</td>
                    <td class="num">{{ $money($c['utilised']) }}</td>
                    <td class="num">{{ $money($c['quota'] - $c['utilised']) }}</td>
                    <td class="num">{{ $rate($c['utilised'], $c['quota']) }}</td>
                </tr>
            @endforeach
        @endforeach
    </tbody>
    <tfoot>
        @foreach ($categories as $key => [$label])
            @php $c = $report['totals']['categories'][$key]; @endphp
            <tr>
                <td colspan="2">AJ&amp;K</td>
                <td>{{ $label }}</td>
                <td class="num">{{ $share($c['share']) }}</td>
                <td class="num">{{ $money($c['quota']) }}</td>
                <td class="num">{{ $money($c['utilised']) }}</td>
                <td class="num">{{ $money($c['quota'] - $c['utilised']) }}</td>
                <td class="num">{{ $rate($c['utilised'], $c['quota']) }}</td>
            </tr>
        @endforeach
        @php [$q, $u] = $totalsOf($report['totals']); @endphp
        <tr>
            <td colspan="4">AJ&amp;K GRAND TOTAL</td>
            <td class="num">{{ $money($q) }}</td><td class="num">{{ $money($u) }}</td><td class="num">{{ $money($q - $u) }}</td><td class="num">{{ $rate($u, $q) }}</td>
        </tr>
    </tfoot>
</table>
