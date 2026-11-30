{{-- Reference-format styles; plain CSS so it renders the same on screen, in print and in dompdf. --}}
<style>
    .mk-report { color: #000; font-family: Arial, Helvetica, sans-serif; }
    .mk-head { text-align: center; margin: 0 0 8px; }
    .mk-head p { margin: 0; }
    .mk-bank { font-size: 16px; font-weight: 800; }
    .mk-title { font-size: 13px; font-weight: 700; margin-top: 2px !important; }
    .mk-sub { font-size: 11px; margin-top: 2px !important; }
    .mk-note { font-size: 12px; margin: 4px 0 6px; }
    .mk-bar { background: #1f2937; color: #fff; font-size: 12px; font-weight: 800; padding: 3px 6px; margin: 12px 0 4px; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    .mk-district { font-size: 11px; font-weight: 700; margin: 8px 0 2px; }
    .mk-foot { font-size: 10px; margin: 4px 0 0; color: #111; }
    table.mk-table { width: 100%; border-collapse: collapse; font-size: 11px; margin-bottom: 10px; page-break-inside: auto; }
    table.mk-table .ctr { text-align: center; }
    table.mk-table th.ctr:first-child { width: 32px; }
    table.mk-table th, table.mk-table td { border: 1px solid #000; padding: 3px 5px; vertical-align: middle; }
    table.mk-table thead th { background: #000; color: #fff; font-weight: 700; text-align: left; }
    table.mk-table th.mk-caption { text-align: center; background: #1f2937; }
    table.mk-table .num { text-align: right; white-space: nowrap; }
    table.mk-table tr.mk-subtotal td { background: #e5e7eb; font-weight: 700; }
    table.mk-table tfoot td { background: #000; color: #fff; font-weight: 700; }
    table.mk-table td.neg { color: #b91c1c; font-weight: 700; }
    .mk-section { margin-bottom: 18px; }
    .mk-break { page-break-before: always; }
    /* Laser printer: black on white only, ruled tables, no fills or colours. */
    @media print {
        @page { size: A4 landscape; margin: 10mm 8mm 12mm 8mm; @bottom-center { content: "Page " counter(page) " of " counter(pages); font: 8px Arial, sans-serif; color: #000; } }
        html, body { background: #fff !important; color: #000 !important; }
        .mk-report, .mk-report * { color: #000 !important; background: transparent !important; box-shadow: none !important; text-shadow: none !important; }
        .mk-bank { font-size: 15px; letter-spacing: .02em; text-transform: uppercase; }
        .mk-title { font-size: 12px; font-weight: 700; }
        .mk-sub { font-size: 10px; }
        .mk-bar { border-top: 1.5pt solid #000; border-bottom: .75pt solid #000; padding: 2px 0; font-size: 11px; text-transform: uppercase; }
        table.mk-table { font-size: 9px; border-collapse: collapse; width: 100%; page-break-inside: auto; }
        table.mk-table thead { display: table-header-group; }
        table.mk-table tr { page-break-inside: avoid; }
        table.mk-table th, table.mk-table td { border: .5pt solid #000; padding: 2px 4px; }
        table.mk-table thead th { font-weight: 700; border-top: 1.5pt solid #000; border-bottom: 1pt solid #000; }
        table.mk-table th.mk-caption { text-align: left; text-transform: uppercase; border-bottom: .5pt solid #000; }
        table.mk-table tr.mk-subtotal td { font-weight: 700; border-top: 1pt solid #000; }
        table.mk-table tfoot td { font-weight: 700; border-top: 1.5pt solid #000; border-bottom: 1.5pt solid #000; }
        table.mk-table td.neg { font-weight: 700; text-decoration: underline; }
        .mk-foot { font-size: 8px; border-top: .5pt solid #000; padding-top: 2px; }
        .mk-section { margin-bottom: 8px; }
    }
</style>
