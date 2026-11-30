@include('reports.aksic-markup._heading', ['number' => $number])
@foreach ($report['regions'] as $region)
    <p class="mk-bar">{{ strtoupper($region['name']) }} REGION</p>
    @foreach ($region['districts'] as $d)
        <p class="mk-district">{{ strtoupper($d['district']) }} &mdash; population share {{ $pct($d['population_percentage']) }}</p>
        @include('reports.aksic-markup._category-table', ['caption' => null, 'figures' => $d, 'totalLabel' => 'TOTAL'])
    @endforeach
    @include('reports.aksic-markup._category-table', ['caption' => strtoupper($region['name']).' REGION — TOTAL BY CATEGORY', 'figures' => $region['totals'], 'totalLabel' => 'REGION TOTAL'])
@endforeach
@include('reports.aksic-markup._category-table', ['caption' => 'AJ&K — GRAND TOTAL BY CATEGORY', 'figures' => $report['totals'], 'totalLabel' => 'GRAND TOTAL'])
