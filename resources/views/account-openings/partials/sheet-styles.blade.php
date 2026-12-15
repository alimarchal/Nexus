{{--
    The look of a saved form laid out as a sheet (section headings, label/value tables, lists, tick boxes, pictures and
    signature boxes), scoped to .aof-sheet so the request page and both print copies can share it.
--}}
<style>
    .aof-sheet { color: #111; }
    .aof-sheet h2.section { font-size: 10.5px; font-weight: 800; text-transform: uppercase; letter-spacing: .06em; color: #14532d; border-bottom: 2px solid #14532d; padding: 0 0 3px; margin: 16px 0 0; break-after: avoid; page-break-after: avoid; }
    .aof-sheet section:first-of-type h2.section { margin-top: 4px; }

    .aof-sheet table.kv, .aof-sheet table.list { width: 100%; border-collapse: collapse; margin-bottom: 4px; }
    .aof-sheet table.kv th, .aof-sheet table.kv td, .aof-sheet table.list th, .aof-sheet table.list td { border: 1px solid #c4c4c4; padding: 4px 6px; vertical-align: top; text-align: left; overflow-wrap: anywhere; }
    .aof-sheet table.kv th { width: 19%; background: #f4f7f5; font-weight: 400; font-size: 9.5px; color: #555; }
    .aof-sheet table.kv td { font-weight: 600; }
    .aof-sheet table.kv.kv-fixed { table-layout: fixed; }
    .aof-sheet table.kv.kv-fixed col.label { width: 19%; }
    .aof-sheet table.kv.kv-fixed th { width: auto; }
    .aof-sheet table.kv td.longtext { font-weight: 400; white-space: pre-line; }
    .aof-sheet table.kv td.nested { padding: 0; border: 0; font-weight: 400; }
    .aof-sheet table.kv tr.legend td { background: #e7efe9; font-weight: 700; font-size: 9.5px; text-transform: uppercase; letter-spacing: .04em; color: #14532d; }
    .aof-sheet table.list th { background: #f4f7f5; font-weight: 400; font-size: 9.5px; color: #555; }
    .aof-sheet table.list td { font-weight: 400; }
    .aof-sheet table.list .sno { width: 44px; text-align: center; white-space: nowrap; }
    .aof-sheet table.kv tr, .aof-sheet table.list tr { break-inside: avoid; page-break-inside: avoid; }
    .aof-sheet table.list thead { display: table-header-group; }

    .aof-sheet .checks span { display: inline-block; margin-right: 14px; white-space: nowrap; }
    .aof-sheet ul.checklist { list-style: none; margin: 0; padding: 0; columns: 2; column-gap: 18px; font-weight: 400; }
    .aof-sheet ul.checklist li { break-inside: avoid; margin-bottom: 2px; color: #666; }
    .aof-sheet ul.checklist li.on { color: #111; font-weight: 600; }
    .aof-sheet .muted { color: #777; font-weight: 400; }

    /* On a phone the request page stacks each label above its value; repeated lists scroll sideways. Print is untouched. */
    @media screen and (max-width: 639px) {
        .aof-sheet.on-screen table.kv, .aof-sheet.on-screen table.kv > tbody, .aof-sheet.on-screen table.kv > tbody > tr,
        .aof-sheet.on-screen table.kv > tbody > tr > th, .aof-sheet.on-screen table.kv > tbody > tr > td { display: block; width: 100%; }
        .aof-sheet.on-screen table.kv > colgroup { display: none; }
        .aof-sheet.on-screen table.kv > tbody > tr > th { border-bottom: 0; padding-bottom: 0; }
        .aof-sheet.on-screen table.kv > tbody > tr > td { border-top: 0; }
        .aof-sheet.on-screen table.kv > tbody > tr > td.nested { overflow-x: auto; }
        .aof-sheet.on-screen table.kv table.list { min-width: 32rem; }
        .aof-sheet.on-screen ul.checklist { columns: 1; }
    }

    .aof-sheet .legal, .aof-sheet .paper-terms > div { border: 1px solid #c4c4c4; padding: 6px 10px; font-size: 8.5pt; line-height: 1.35; margin-bottom: 8px; }
    .aof-sheet .legal h3, .aof-sheet .paper-terms h4 { margin: 0 0 4px; font-size: 9pt; }
    .aof-sheet .legal ol, .aof-sheet .paper-terms ol { margin: 0 0 6px; padding-left: 18px; columns: 2; column-gap: 24px; list-style: decimal; }
    .aof-sheet .legal li, .aof-sheet .paper-terms li { break-inside: avoid; margin-bottom: 2px; }
    .aof-sheet .legal p, .aof-sheet .paper-terms p { margin: 0; white-space: pre-line; }

    .aof-sheet .pictures { display: flex; flex-wrap: wrap; gap: 10px; margin: 6px 0; }
    .aof-sheet .pictures figure { margin: 0; border: 1px solid #c4c4c4; padding: 4px; text-align: center; font-size: 9px; color: #555; break-inside: avoid; }
    .aof-sheet .pictures img { display: block; max-height: 110px; max-width: 160px; margin: 0 auto 2px; }

    /* The old form's uploads, laid out the same on the request page and in the print. */
    .aof-sheet [data-section="uploads"] > h3 { font-size: 10.5px; font-weight: 800; text-transform: uppercase; letter-spacing: .06em; color: #14532d; border-bottom: 2px solid #14532d; padding: 0 0 3px; margin: 16px 0 6px; }
    .aof-sheet [data-section="uploads"] h4 { font-size: 10px; font-weight: 600; margin: 8px 0 4px; color: #333; }
    .aof-sheet [data-section="uploads"] .grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px; }
    .aof-sheet [data-section="uploads"] figure { margin: 0; border: 1px solid #c4c4c4; border-radius: 0; padding: 4px; font-size: 9px; text-align: center; break-inside: avoid; }
    .aof-sheet [data-section="uploads"] figure img { display: block; height: 80px; width: 100%; object-fit: contain; margin-bottom: 2px; }
    .aof-sheet [data-section="uploads"] figure a { color: inherit; text-decoration: none; }

    .aof-sheet .sig-row { display: flex; gap: 18px; margin-top: 22px; break-inside: avoid; page-break-inside: avoid; }
    .aof-sheet .sig-box { flex: 1; border: 1px solid #b8b8b8; height: 76px; padding: 4px 6px; font-size: 9px; position: relative; }
    .aof-sheet .sig-box .cap { position: absolute; bottom: 4px; left: 6px; right: 6px; border-top: 1px solid #999; padding-top: 2px; color: #555; }
    .aof-sheet .sig-box img { max-height: 44px; max-width: 100%; }
    .aof-sheet .sig-box .pics { display: flex; gap: 6px; align-items: flex-start; }
    .aof-sheet .sig-box .pics img { max-width: 32%; }

    /* On the request page the sheet is read on screen, so the type is a size up from the print. */
    .aof-sheet.on-screen { font-size: 13px; }
    .aof-sheet.on-screen h2.section { font-size: 13px; margin-top: 26px; padding-bottom: 5px; }
    .aof-sheet.on-screen section:first-of-type h2.section { margin-top: 0; }
    .aof-sheet.on-screen table.kv th, .aof-sheet.on-screen table.list th, .aof-sheet.on-screen table.kv tr.legend td { font-size: 12px; }
    .aof-sheet.on-screen table.kv th, .aof-sheet.on-screen table.kv td, .aof-sheet.on-screen table.list th, .aof-sheet.on-screen table.list td { padding: 7px 10px; border-color: #dfe3e0; }
    .aof-sheet.on-screen table.kv td.nested { padding: 0; border: 0; }
    .aof-sheet.on-screen table.kv tr:not(.legend):hover td:not(.nested) { background: #fafcfb; }
    .aof-sheet.on-screen [data-section="uploads"] > h3 { font-size: 13px; }
    .aof-sheet.on-screen [data-section="uploads"] figure { font-size: 11px; }
    .aof-sheet.on-screen [data-section="uploads"] figure img { height: 110px; }

    @media print {
        .aof-sheet table.kv th, .aof-sheet table.kv tr.legend td, .aof-sheet table.list th { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    }
</style>
