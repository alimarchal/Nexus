<style>
    .pk-card { background: #fff; border: 1px solid var(--ak-border); border-radius: var(--ak-radius); box-shadow: var(--ak-shadow); padding: 16px 18px; min-width: 0; }
    .pk-card h3 { font-size: 14px; font-weight: 700; color: var(--ak-text); }
    .pk-sub { font-size: 12px; color: var(--ak-muted); margin-top: 2px; }
    .pk-head { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: 12px; margin-bottom: 12px; }
    .pk-head h2 { font-size: 18px; font-weight: 700; color: var(--ak-text); }
    .pk-kpis { display: grid; gap: 14px; grid-template-columns: repeat(1, minmax(0, 1fr)); }
    @media (min-width: 560px) { .pk-kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    @media (min-width: 1024px) { .pk-kpis { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
    @media (min-width: 1360px) { .pk-kpis { grid-template-columns: repeat(6, minmax(0, 1fr)); } }
    .pk-kpi { position: relative; display: flex; flex-direction: column; gap: 3px; padding: 14px 16px 14px 18px; background: #fff; border: 1px solid var(--ak-border); border-radius: var(--ak-radius); box-shadow: var(--ak-shadow); overflow: hidden; min-width: 0; }
    .pk-kpi::before { content: ''; position: absolute; left: 0; top: 0; bottom: 0; width: 4px; background: var(--pk-c, #2a78d6); }
    .pk-kpi-label { font-size: 12px; font-weight: 700; color: var(--ak-muted); text-transform: uppercase; letter-spacing: .03em; }
    .pk-kpi-value { font-size: 24px; line-height: 1.2; font-weight: 700; color: var(--ak-text); font-variant-numeric: tabular-nums; letter-spacing: -.01em; }
    .pk-kpi-value small { font-size: 13px; font-weight: 600; color: var(--ak-muted); margin-left: 2px; }
    .pk-kpi-hint { font-size: 12px; color: var(--ak-muted); }
    .pk-meter { height: 8px; background: #e2e8f0; border-radius: 999px; overflow: hidden; margin-top: 6px; }
    .pk-meter > span { display: block; height: 100%; border-radius: 999px; background: var(--pk-c, #2a78d6); }
    .pk-split { display: flex; height: 14px; border-radius: 999px; overflow: hidden; background: #e2e8f0; }
    .pk-split > span:first-child { background: #1baf7a; }
    .pk-split > span:last-child { background: #eda100; }
    .pk-legend { display: flex; flex-wrap: wrap; gap: 14px; margin-top: 8px; font-size: 12px; color: var(--ak-muted); }
    .pk-legend i { display: inline-block; width: 10px; height: 10px; border-radius: 3px; margin-right: 5px; vertical-align: -1px; }
    .pk-grid { display: grid; gap: 16px; grid-template-columns: minmax(0, 1fr); }
    @media (min-width: 1024px) { .pk-grid-2 { grid-template-columns: repeat(2, minmax(0, 1fr)); } .pk-grid-3 { grid-template-columns: repeat(3, minmax(0, 1fr)); } .pk-grid-21 { grid-template-columns: minmax(0, 2fr) minmax(0, 1fr); } }
    .pk-chart { min-height: 260px; }
    .pk-filters { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 12px; padding: 12px 14px; background: #fff; border: 1px solid var(--ak-border); border-radius: var(--ak-radius); box-shadow: var(--ak-shadow); }
    .pk-filters label { display: block; margin-bottom: 4px; font-size: 12px; font-weight: 600; color: var(--ak-muted); }
    .pk-filters select, .pk-search { height: 36px; min-width: 170px; padding: 0 28px 0 10px; border: 1px solid var(--ak-border); border-radius: 8px; background: #fff; color: var(--ak-text); font-size: 13px; }
    .pk-search { padding: 0 10px; min-width: 220px; }
    .pk-table-wrap { overflow-x: auto; }
    .pk-table { width: 100%; border-collapse: collapse; font-size: 13px; font-variant-numeric: tabular-nums; }
    .pk-table th { position: sticky; top: 0; z-index: 1; padding: 9px 10px; background: #f1f5f9; color: #334155; font-size: 11.5px; font-weight: 700; text-align: right; white-space: nowrap; border-bottom: 1px solid var(--ak-border); }
    .pk-table td { padding: 8px 10px; text-align: right; border-bottom: 1px solid var(--ak-line); white-space: nowrap; }
    .pk-table th:first-child, .pk-table td:first-child, .pk-table th.l, .pk-table td.l { text-align: left; }
    .pk-table tbody tr:hover { background: var(--ak-soft); }
    .pk-table tfoot td { font-weight: 700; background: #f8fafc; border-top: 2px solid var(--ak-border); border-bottom: 0; }
    .pk-table .muted { color: #94a3b8; }
    .pk-pct { display: inline-flex; align-items: center; gap: 8px; justify-content: flex-end; min-width: 120px; }
    .pk-pct .pk-meter { width: 64px; margin: 0; }
    .pk-pct b { min-width: 42px; text-align: right; font-weight: 700; }
    .pk-good { --pk-c: #15803d; } .pk-mid { --pk-c: #d97706; } .pk-low { --pk-c: #dc2626; }
    .pk-note { font-size: 12px; color: var(--ak-muted); }
    @media print {
        .pk-filters, .pk-noprint { display: none !important; }
        .pk-card, .pk-kpi { box-shadow: none !important; break-inside: avoid; }
        .pk-table th { position: static; }
        .pk-table-wrap { overflow: visible; }
    }
</style>
