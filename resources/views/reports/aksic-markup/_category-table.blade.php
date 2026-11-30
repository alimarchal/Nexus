{{-- Sr | Category | Quota | Utilised | Remaining | Utilisation % for one district, region or the whole AJ&K. --}}
<table class="mk-table mk-cat">
    <thead>
        @if ($caption ?? null)
            <tr><th colspan="6" class="mk-caption">{{ $caption }}</th></tr>
        @endif
        <tr><th class="ctr">Sr.</th><th>Category</th><th class="num">Quota</th><th class="num">Utilised</th><th class="num">Remaining</th><th class="num">Utilisation %</th></tr>
    </thead>
    <tbody>
        @foreach ($categories as $key => [$label])
            @php $c = $figures['categories'][$key]; @endphp
            <tr>
                <td class="ctr">{{ $loop->iteration }}</td>
                <td>{{ $label }} ({{ $share($c['share']) }})</td>
                <td class="num">{{ $money($c['quota']) }}</td>
                <td class="num">{{ $money($c['utilised']) }}</td>
                <td class="num {{ $c['quota'] - $c['utilised'] < 0 ? 'neg' : '' }}">{{ $money($c['quota'] - $c['utilised']) }}</td>
                <td class="num">{{ $rate($c['utilised'], $c['quota']) }}</td>
            </tr>
        @endforeach
    </tbody>
    <tfoot>
        @php
            $q = collect($figures['categories'])->sum('quota');
            $u = collect($figures['categories'])->sum('utilised');
        @endphp
        <tr>
            <td colspan="2">{{ $totalLabel }}</td>
            <td class="num">{{ $money($q) }}</td>
            <td class="num">{{ $money($u) }}</td>
            <td class="num">{{ $money($q - $u) }}</td>
            <td class="num">{{ $rate($u, $q) }}</td>
        </tr>
    </tfoot>
</table>
