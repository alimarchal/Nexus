@include('reports.aksic-markup._heading', ['number' => $number])
@php
    $a = $report['awaiting'];
    $byDistrict = collect($a['rows'])->groupBy(fn ($c) => $c['district_id'].'|'.$c['category']);
    $districtNames = collect($report['regions'])->flatMap(fn ($r) => $r['districts'])->pluck('district', 'district_id');
@endphp
<table class="mk-table">
    <thead>
        <tr>
            <th class="ctr">Sr.</th><th>District</th><th>Counted in quota</th><th>Application</th><th>Applicant</th><th>CNIC</th><th>Branch</th>
            <th>Business</th><th class="num">Loan amount</th><th>Date</th><th class="num">Rate %</th><th class="num">Est. mark-up</th>
        </tr>
    </thead>
    <tbody>
        @forelse (collect($a['rows'])->sortBy([['district_id', 'asc'], ['category', 'asc']]) as $row)
            <tr>
                <td class="ctr">{{ $loop->iteration }}</td>
                <td>{{ $districtNames[$row['district_id']] ?? '' }}</td>
                <td>{{ $categories[$row['category']][0] ?? ucfirst((string) $row['category']) }}</td>
                <td>{{ $row['info']['application_no'] }}</td>
                <td>{{ $row['info']['name'] }}</td>
                <td>{{ $row['info']['cnic'] }}</td>
                <td>{{ $row['info']['branch'] }}</td>
                <td>{{ $row['info']['nature'] }}</td>
                <td class="num">{{ $money($row['principal']) }}</td>
                <td>{{ $row['info']['date']?->format('d-m-Y') }}</td>
                <td class="num">{{ number_format($row['rate'], 2) }}</td>
                <td class="num">{{ $money($row['markup']) }}</td>
            </tr>
        @empty
            <tr><td colspan="12" class="ctr">No consent-awaited cases.</td></tr>
        @endforelse
    </tbody>
    <tfoot>
        <tr>
            <td colspan="8">TOTAL &mdash; {{ number_format($a['cases']) }} cases</td>
            <td class="num">{{ $money($a['principal']) }}</td><td></td><td class="num">{{ number_format($a['rate'], 2) }}</td><td class="num">{{ $money($a['markup']) }}</td>
        </tr>
    </tfoot>
</table>
<table class="mk-table">
    <thead>
        <tr><th colspan="5" class="mk-caption">SUMMARY</th></tr>
        <tr><th>District</th><th>Counted in quota</th><th class="num">Cases</th><th class="num">Loan amount</th><th class="num">Est. mark-up</th></tr>
    </thead>
    <tbody>
        @foreach ($byDistrict->sortKeys() as $group)
            <tr>
                <td>{{ $districtNames[$group->first()['district_id']] ?? '' }}</td>
                <td>{{ $categories[$group->first()['category']][0] ?? ucfirst((string) $group->first()['category']) }}</td>
                <td class="num">{{ number_format($group->count()) }}</td>
                <td class="num">{{ $money($group->sum('principal')) }}</td>
                <td class="num">{{ $money($group->sum('markup')) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
<p class="mk-foot">Cases whose consent is not yet received. They are counted as utilised in every quota report but are not in the undisbursed summary. Mark-up is estimated at each case's rate &times; the ledger factor.</p>
