@include('reports.aksic-markup._heading', ['number' => $number])
@php
    $freshPct = $share($report['budget']?->new_business_percentage ?? 0);
    $existingPct = $share($report['budget']?->existing_business_percentage ?? 0);
    $cells = fn (array $c): array => [
        $money($c['quota']), $money($c['utilised']),
        $money($c['fresh_quota']), $money($c['fresh_utilised']), $rate($c['fresh_utilised'], $c['fresh_quota'], 1), '—',
        $money($c['existing_quota']), $money($c['existing_utilised']), $rate($c['existing_utilised'], $c['existing_quota'], 1), '—',
    ];
@endphp
@foreach (['male', 'female'] as $key)
    <table class="mk-table">
        <thead>
            <tr><th colspan="12" class="mk-caption">{{ strtoupper($categories[$key][0]) }} ({{ $share($report['totals']['categories'][$key]['share']) }} of quota)</th></tr>
            <tr>
                <th>Region</th><th>District</th><th class="num">Total quota</th><th class="num">Total utilised</th>
                <th class="num">Fresh quota ({{ $freshPct }})</th><th class="num">Fresh utilised</th><th class="num">Fresh %</th><th class="ctr">Dept letter (Fresh)</th>
                <th class="num">Existing quota ({{ $existingPct }})</th><th class="num">Existing utilised</th><th class="num">Existing %</th><th class="ctr">Dept letter (Existing)</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($report['regions'] as $region)
                @foreach ($region['districts'] as $d)
                    <tr>
                        <td>{{ $loop->first ? $region['name'] : '' }}</td>
                        <td>{{ $d['district'] }}</td>
                        @foreach ($cells($d['categories'][$key]) as $cell)
                            <td class="{{ $cell === '—' ? 'ctr' : 'num' }}">{{ $cell }}</td>
                        @endforeach
                    </tr>
                @endforeach
                <tr class="mk-subtotal">
                    <td colspan="2">{{ $region['name'] }} Region</td>
                    @foreach ($cells($region['totals']['categories'][$key]) as $cell)
                        <td class="{{ $cell === '—' ? 'ctr' : 'num' }}">{{ $cell === '—' ? '' : $cell }}</td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                <td colspan="2">TOTAL {{ strtoupper($categories[$key][0]) }}</td>
                @foreach ($cells($report['totals']['categories'][$key]) as $cell)
                    <td class="num">{{ $cell === '—' ? '' : $cell }}</td>
                @endforeach
            </tr>
        </tfoot>
    </table>
@endforeach
<p class="mk-foot">Fresh = cases with business nature "New"; Existing = business nature "Existing". Department letter receipt is not recorded in the system yet, so those columns show "—".</p>
