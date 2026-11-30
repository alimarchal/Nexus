{{-- One report as plain HTML for the Excel export (PhpSpreadsheet HTML reader). --}}
<html>
<body>
@if ($report['budget'])
    @include('reports.aksic-markup._report-'.$number, ['excel' => true])
@endif
</body>
</html>
