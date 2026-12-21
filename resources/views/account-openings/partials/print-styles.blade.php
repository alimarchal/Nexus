{{--
    The page around both print copies (new and old form): A4 pages with a running header and a "Page X of Y" footer,
    the toolbar, the bank's header and the request strip. The form itself takes its look from sheet-styles. Needs $request.
--}}
@php
    $cssText = fn (?string $text): string => json_encode((string) $text, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG);
    $runningTitle = 'BAJK · Account Opening Form · '.$request->request_number;
    $runningBranch = trim(($request->branch?->code ?? '').' '.($request->branch?->name ?? ''));
    $runningPrinted = 'Printed '.now()->bank()->format('d-m-Y H:i').(auth()->user() ? ' by '.auth()->user()->name : '');
@endphp
@include('account-openings.partials.sheet-styles')
<style>
    /* Margin boxes repeat on every printed page and take the place of the browser's own date and address lines. */
    @page {
        size: A4;
        margin: 14mm 11mm 13mm;
        @top-left { content: {!! $cssText($runningTitle) !!}; font: 8px Arial, sans-serif; color: #666; }
        @top-right { content: {!! $cssText($runningBranch) !!}; font: 8px Arial, sans-serif; color: #666; }
        @bottom-left { content: {!! $cssText($runningPrinted) !!}; font: 8px Arial, sans-serif; color: #666; }
        @bottom-right { content: "Page " counter(page) " of " counter(pages); font: 8px Arial, sans-serif; color: #666; }
    }

    * { box-sizing: border-box; }
    body { font-family: "Helvetica Neue", Arial, sans-serif; font-size: 11px; color: #111; margin: 0; padding: 24px; background: #f3f4f6; }
    .sheet { max-width: 900px; margin: 0 auto; background: #fff; padding: 28px 32px; box-shadow: 0 1px 3px rgba(0, 0, 0, .12); }
    .toolbar { max-width: 900px; margin: 0 auto 12px; display: flex; justify-content: space-between; align-items: center; }
    .btn { display: inline-block; padding: 8px 18px; background: #14532d; color: #fff; text-decoration: none; font-size: 11px; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; border: 0; border-radius: 4px; cursor: pointer; }
    .btn.secondary { background: #1e3a5f; }

    header.form-head { display: flex; align-items: center; gap: 16px; border-bottom: 3px double #14532d; padding-bottom: 10px; margin-bottom: 10px; }
    header.form-head img { height: 48px; width: auto; }
    header.form-head .titles { flex: 1; text-align: right; }
    header.form-head .bank { font-size: 15px; font-weight: 800; color: #14532d; letter-spacing: .02em; }
    header.form-head .doc { font-size: 13px; font-weight: 700; margin-top: 2px; }
    header.form-head .variant { font-size: 9.5px; color: #555; margin-top: 2px; }

    table.meta { width: 100%; border-collapse: collapse; margin-bottom: 4px; }
    table.meta td { border: 1px solid #c4c4c4; padding: 4px 6px; width: 25%; background: #f4f7f5; }
    table.meta span { display: block; font-size: 9px; color: #666; }
    table.meta b { font-size: 11px; }

    footer.meta { margin-top: 16px; border-top: 1px solid #ccc; padding-top: 6px; font-size: 9px; color: #666; display: flex; justify-content: space-between; }

    @media print {
        body { background: #fff; padding: 0; font-size: 10px; }
        .sheet { max-width: none; padding: 0; box-shadow: none; }
        .toolbar { display: none; }
        /* The page footer already says who printed it and when. */
        footer.meta { display: none; }
        table.meta td { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    }
</style>
