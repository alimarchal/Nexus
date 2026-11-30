@include('reports.aksic-markup._heading', ['number' => 2])
@foreach ($report['regions'] as $region)
    <p class="mk-region">{{ $region['name'] }} Region</p>
    @foreach ($region['districts'] as $d)
        @include('reports.aksic-markup._category-table', ['title' => 'District '.$d['district'].' - Quota Rs '.$money($d['quota']), 'figures' => $d])
    @endforeach
    @include('reports.aksic-markup._category-table', ['title' => $region['name'].' Region Total by Category', 'figures' => $region['totals']])
@endforeach
@include('reports.aksic-markup._category-table', ['title' => 'AJ&K Grand Total by Category', 'figures' => $report['totals']])
