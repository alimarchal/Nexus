@include('reports.aksic-markup._heading', ['number' => 4])
@php
    $cells = fn (array $f): array => [
        $money($f['categories']['special']['quota']), $money($f['categories']['special']['utilised']), $rate($f['categories']['special']['utilised'], $f['categories']['special']['quota'], 1),
        $money($f['categories']['transgender']['quota']), $money($f['categories']['transgender']['utilised']), $rate($f['categories']['transgender']['utilised'], $f['categories']['transgender']['quota'], 1),
    ];
@endphp
<table class="mk-table">
    <thead>
        <tr><th colspan="8" class="mk-caption">DISABLED ({{ $share($report['totals']['categories']['special']['share']) }}) &amp; TRANSGENDER ({{ $share($report['totals']['categories']['transgender']['share']) }}) &mdash; 25/75 split not applicable</th></tr>
        <tr>
            <th>Region</th><th>District</th>
            <th class="num">Disabled quota</th><th class="num">Disabled utilised</th><th class="num">Disabled %</th>
            <th class="num">Transgender quota</th><th class="num">Transgender utilised</th><th class="num">Transgender %</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($report['regions'] as $region)
            @foreach ($region['districts'] as $d)
                <tr>
                    <td>{{ $loop->first ? $region['name'] : '' }}</td>
                    <td>{{ $d['district'] }}</td>
                    @foreach ($cells($d) as $cell)
                        <td class="num">{{ $cell }}</td>
                    @endforeach
                </tr>
            @endforeach
            <tr class="mk-subtotal">
                <td colspan="2">{{ $region['name'] }} Region</td>
                @foreach ($cells($region['totals']) as $cell)
                    <td class="num">{{ $cell }}</td>
                @endforeach
            </tr>
        @endforeach
    </tbody>
    <tfoot>
        <tr>
            <td colspan="2">TOTAL</td>
            @foreach ($cells($report['totals']) as $cell)
                <td class="num">{{ $cell }}</td>
            @endforeach
        </tr>
    </tfoot>
</table>
