@php
    /**
     * AKSIC case ledger statement (issue #238) -- standalone printable
     * document (browser print / save as PDF), same pattern as aksics.print.
     */
    $money = fn ($value) => (float) $value === 0.0 ? '' : number_format((float) $value, 2);
    $date = fn ($value) => \App\Support\AksicDate::display($value, '&mdash;');
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $aksic->application_no }} — AKSIC Ledger Statement</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: "Helvetica Neue", Arial, sans-serif; font-size: 10px; color: #111; margin: 0; padding: 24px; background: #f3f4f6; }
        .sheet { max-width: 1100px; margin: 0 auto; background: #fff; padding: 28px 32px; }
        .toolbar { max-width: 1100px; margin: 0 auto 12px; display: flex; justify-content: space-between; align-items: center; }
        .btn { display: inline-block; padding: 8px 18px; background: #14532d; color: #fff; text-decoration: none; font-size: 11px; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; border: 0; border-radius: 4px; cursor: pointer; }
        .btn.secondary { background: #1e3a5f; }
        header.form-head { text-align: center; border-bottom: 3px double #14532d; padding-bottom: 10px; margin-bottom: 14px; }
        header.form-head .bank { font-size: 19px; font-weight: 800; color: #14532d; }
        header.form-head .doc { font-size: 13px; font-weight: 700; margin-top: 2px; }
        header.form-head .variant { font-size: 10px; color: #555; margin-top: 2px; }
        table.list { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
        table.list th { border: 1px solid #b8b8b8; background: #f1f5f2; padding: 4px 5px; font-size: 9px; text-transform: uppercase; text-align: left; }
        table.list td { border: 1px solid #b8b8b8; padding: 3px 5px; }
        table.list tfoot td { background: #f1f5f2; font-weight: 700; }
        .num { text-align: right; font-variant-numeric: tabular-nums; }
        .muted { color: #777; }
        footer.meta { margin-top: 16px; border-top: 1px solid #ccc; padding-top: 6px; font-size: 9px; color: #666; display: flex; justify-content: space-between; }
        @media print {
            @page { size: A4 landscape; }
            body { background: #fff; padding: 0; font-size: 8.5px; }
            .sheet { max-width: none; padding: 0; }
            .toolbar { display: none; }
            table.list th, table.list tfoot td { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
            table.list thead { display: table-header-group; }
            table.list tr { break-inside: avoid; page-break-inside: avoid; }
        }
    </style>
</head>
<body>
<div class="toolbar">
    <a class="btn secondary" href="{{ route('aksic-ledger.show', $aksic) }}">&larr; Back</a>
    <button class="btn" onclick="window.print()">Print</button>
</div>

<div class="sheet">
    <header class="form-head">
        <div class="bank">The Bank of Azad Jammu &amp; Kashmir</div>
        <div class="doc">AKSIC Financing &mdash; Ledger Statement</div>
        <div class="variant">
            Application No. {{ $aksic->application_no }} &middot; {{ $aksic->name }}
            @if ($aksic->account_no) &middot; A/C {{ $aksic->account_no }} @endif
            @if ($aksic->branch) &middot; {{ $aksic->branch->code }} - {{ $aksic->branch->name }} @endif
        </div>
    </header>

    <table class="list">
        <thead>
            <tr>
                <th>Date</th>
                <th>Particulars</th>
                <th class="num">Principal due</th>
                <th class="num">Principal paid</th>
                <th class="num">Mark-up due</th>
                <th>Claim no</th>
                <th class="num">Mark-up claimed</th>
                <th class="num">Mark-up received</th>
                <th class="num">Customer share</th>
                <th class="num">Principal balance</th>
                <th class="num">Mark-up receivable</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $row)
                <tr>
                    <td>{!! $date($row->date) !!}</td>
                    <td>{{ $row->description }}</td>
                    <td class="num">{{ $money($row->principal_due) }}</td>
                    <td class="num">{{ $money($row->principal_paid) }}</td>
                    <td class="num">{{ $money($row->markup_due) }}</td>
                    <td>{{ $row->claim_no }}@if ($row->claim_status) <span class="muted">({{ $row->claim_status }})</span>@endif</td>
                    <td class="num">{{ $money($row->markup_claimed) }}</td>
                    <td class="num">{{ $money($row->markup_received) }}</td>
                    <td class="num">{{ $money($row->customer_paid) }}</td>
                    <td class="num">{{ number_format($row->principal_balance, 2) }}</td>
                    <td class="num">{{ number_format($row->markup_receivable, 2) }}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                <td colspan="2">Total</td>
                <td class="num">{{ number_format($totals['principal_scheduled'], 2) }}</td>
                <td class="num">{{ number_format($totals['principal_paid'], 2) }}</td>
                <td class="num">{{ number_format($totals['markup_scheduled'], 2) }}</td>
                <td></td>
                <td class="num">{{ number_format($totals['markup_claimed'], 2) }}</td>
                <td class="num">{{ number_format($totals['markup_received'], 2) }}</td>
                <td class="num">{{ number_format($totals['customer_paid'], 2) }}</td>
                <td class="num">{{ number_format($totals['principal_balance'], 2) }}</td>
                <td class="num">{{ number_format($totals['markup_receivable'], 2) }}</td>
            </tr>
        </tfoot>
    </table>

    <footer class="meta">
        <span>Principal overdue: {{ number_format($totals['principal_overdue'], 2) }} &middot; Mark-up past due and unclaimed: {{ number_format($totals['markup_unclaimed_due'], 2) }}</span>
        <span>Printed {{ now()->format('d.m.Y H:i') }}</span>
    </footer>
</div>
</body>
</html>
