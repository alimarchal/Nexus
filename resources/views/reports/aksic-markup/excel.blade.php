{{-- One report as plain HTML for the Excel export (PhpSpreadsheet HTML reader). --}}
<html>
<body>
@if ($report['budget'])
    @include('reports.aksic-markup._report-'.($definition['partial'] ?? $number), ['excel' => true, 'measure' => $definition['measure'] ?? 'markup'])
@endif
</body>
</html>
