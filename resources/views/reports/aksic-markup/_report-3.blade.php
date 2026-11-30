@include('reports.aksic-markup._heading', ['number' => 3])
@php
    $freshPct = rtrim(rtrim(number_format((float) ($report['budget']?->new_business_percentage ?? 0), 2), '0'), '.');
    $existingPct = rtrim(rtrim(number_format((float) ($report['budget']?->existing_business_percentage ?? 0), 2), '0'), '.');
    $cells = function (array $c) use ($money, $rate): array {
        return [
            $money($c['quota']), $money($c['utilised']),
            $money($c['fresh_quota']), $money($c['fresh_utilised']), $rate($c['fresh_utilised'], $c['fresh_quota']), '—',
            $money($c['existing_quota']), $money($c['existing_utilised']), $rate($c['existing_utilised'], $c['existing_quota']), '—',
        ];
    };
@endphp
@foreach (['male', 'female'] as $key)
    <table class="mk-table">
        <thead>
            <tr><th colspan="12" class="mk-caption">{{ $categories[$key][0] }} ({{ rtrim(rtrim(number_format($report['totals']['categories'][$key]['share'], 2), '0'), '.') }}% of quota)</th></tr>
            <tr>
                <th>Region</th><th>District</th><th class="num">Total quota</th><th class="num">Total utilised</th>
                <th class="num">Fresh quota ({{ $freshPct }}%)</th><th class="num">Fresh utilised</th><th class="num">Fresh %</th><th>Dept letter (Fresh)</th>
                <th class="num">Existing quota ({{ $existingPct }}%)</th><th class="num">Existing utilised</th><th class="num">Existing %</th><th>Dept letter (Existing)</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($report['regions'] as $region)
                @foreach ($region['districts'] as $d)
                    <tr>
                        <td>{{ $loop->first ? $region['name'] : '' }}</td>
                        <td>{{ $d['district'] }}</td>
                        @foreach ($cells($d['categories'][$key]) as $cell)
                            <td class="num">{{ $cell }}</td>
                        @endforeach
                    </tr>
                @endforeach
                <tr class="mk-subtotal">
                    <td colspan="2">{{ $region['name'] }} Region Total</td>
                    @foreach ($cells($region['totals']['categories'][$key]) as $cell)
                        <td class="num">{{ $cell }}</td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                <td colspan="2">Grand Total</td>
                @foreach ($cells($report['totals']['categories'][$key]) as $cell)
                    <td class="num">{{ $cell }}</td>
                @endforeach
            </tr>
        </tfoot>
    </table>
@endforeach
<p class="mk-foot">Fresh = cases with business nature "New"; Existing = business nature "Existing". Department letter receipt is not recorded in the system yet, so those columns show "—".</p>
