{{-- One report as plain HTML for the Excel export (PhpSpreadsheet HTML reader). --}}
<html>
<body>
<table>
    <tr><td><b>The Bank of Azad Jammu &amp; Kashmir</b></td></tr>
    <tr><td><b>MARK-UP {{ strtoupper($reportTitles[$number]) }}</b></td></tr>
    <tr><td>Position as on {{ $asOn->format('d.m.Y') }} - Amounts in Rupees</td></tr>
</table>
@if ($report['budget'])
    @include('reports.aksic-markup._report-'.$number, ['excel' => true])
@endif
</body>
</html>
