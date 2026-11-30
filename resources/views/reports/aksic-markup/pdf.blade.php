<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>AKSIC Mark-up Quota &amp; Utilisation</title>
    @include('reports.aksic-markup._style')
    <style>
        @page { margin: 8mm; }
        body { margin: 0; }
        table.mk-table { font-size: 9px; }
        table.mk-table th, table.mk-table td { padding: 2px 3px; }
    </style>
</head>
<body>
    @include('reports.aksic-markup._sections')
</body>
</html>
