{{-- Styles of the Urdu help (after the Moon Traders guide): the full guide page and the per-screen Help window share them. --}}
@once
    @push('header')
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400..700&family=Noto+Nastaliq+Urdu:wght@400..700&display=swap" rel="stylesheet">
    @endpush
    <style>
        .bh { --bh-navy: var(--ak-navy, #1e3a8a); --bh-border: var(--ak-border, #e5e5ea); --bh-muted: var(--ak-muted, #6e6e73); --bh-text: var(--ak-text, #1d1d1f);
            font-family: 'Noto Nastaliq Urdu', 'Jameel Noori Nastaleeq', 'Noto Naskh Arabic', Tahoma, serif; font-size: 17px; line-height: 2.9; color: var(--bh-text); direction: rtl; text-align: right; }
        .bh-layout { display: grid; gap: 20px; grid-template-columns: 1fr; align-items: start; }
        @media (min-width: 1024px) { .bh-layout { grid-template-columns: 260px minmax(0, 1fr); } .bh-toc { position: sticky; top: 16px; } }
        .bh-toc, .bh section { background: #fff; border: 1px solid var(--bh-border); border-radius: 14px; box-shadow: 0 1px 2px rgba(0,0,0,.04); }
        .bh-toc { padding: 12px 18px; font-size: 15px; line-height: 2.6; }
        .bh-toc b { display: block; color: var(--bh-navy); font-size: 17px; }
        .bh-toc ol { margin: 0; padding-inline-start: 24px; list-style: decimal; }
        .bh-toc a { color: var(--bh-text); text-decoration: none; } .bh-toc a:hover { color: var(--bh-navy); text-decoration: underline; }
        .bh-main { display: flex; flex-direction: column; gap: 20px; min-width: 0; }
        .bh section { padding: 20px 26px; scroll-margin-top: 16px; }
        .bh h2 { margin: 0 0 10px; padding-bottom: 6px; border-bottom: 2px solid #e8edf7; font-size: 24px; font-weight: 700; line-height: 2.2; color: var(--bh-navy); }
        .bh h3 { margin: 16px 0 4px; font-size: 19px; font-weight: 700; line-height: 2.2; color: #166534; }
        .bh p { margin: 10px 0; }
        .bh ol, .bh ul { margin: 6px 0; padding-inline-start: 28px; } .bh ol { list-style: decimal; } .bh ul { list-style: disc; } .bh li { margin: 6px 0; }
        .bh .en { direction: ltr; unicode-bidi: isolate; display: inline-block; padding: 1px 8px; border-radius: 7px; background: #eef4ff; color: #0b3d91; font-family: 'Inter', -apple-system, 'Segoe UI', Arial, sans-serif; font-size: 13px; font-weight: 600; line-height: 1.6; letter-spacing: 0; vertical-align: .15em; white-space: nowrap; }
        .bh bdi.lt { direction: ltr; unicode-bidi: isolate; font-family: 'Inter', -apple-system, 'Segoe UI', Arial, sans-serif; font-size: .82em; font-weight: 500; line-height: 1; vertical-align: .12em; padding: 0 .15em; color: inherit; }
        .bh b bdi.lt, .bh th bdi.lt, .bh h2 bdi.lt, .bh h3 bdi.lt { font-weight: 700; }
        .bh .note, .bh .tip, .bh .warn { margin: 12px 0; padding: 8px 16px; border-radius: 10px; border: 1px solid; font-size: 16px; }
        .bh .note { background: #fffbeb; border-color: #fcd34d; } .bh .tip { background: #eff6ff; border-color: #bfdbfe; } .bh .warn { background: #fef2f2; border-color: #fecaca; }
        .bh table { width: 100%; border-collapse: collapse; margin: 10px 0; font-size: 15.5px; line-height: 2.6; }
        .bh th, .bh td { border: .75pt solid #000; padding: 4px 12px; text-align: right; vertical-align: top; }
        .bh th { background: #e6e6e6; font-weight: 700; white-space: nowrap; }
        .bh .badge { display: inline-block; padding: 0 12px; border-radius: 999px; direction: ltr; font-family: Figtree, Inter, Arial, sans-serif; font-size: 13px; font-weight: 700; line-height: 1.9; white-space: nowrap; }
        .bh .b-gray { background: #f1f5f9; color: #334155; } .bh .b-blue { background: #dbeafe; color: #1e40af; } .bh .b-amber { background: #fef3c7; color: #92400e; }
        .bh .b-red { background: #fee2e2; color: #991b1b; } .bh .b-green { background: #dcfce7; color: #166534; } .bh .b-indigo { background: #e0e7ff; color: #3730a3; }
        .bh figure { margin: 14px 0; }
        .bh figure img { display: block; width: 100%; height: auto; border: 1px solid var(--bh-border); border-radius: 10px; }
        .bh figcaption { margin-top: 2px; font-size: 14.5px; color: var(--bh-muted); text-align: center; }
        .bh .hf { margin-top: 4px; padding: 16px 18px 6px; border-radius: 16px; background: #fbfbfd; border: 1px solid var(--bh-border); }
        .bh .hf-title { display: flex; align-items: center; gap: 10px; margin: 0 0 12px; color: var(--bh-navy); font-size: 19px; line-height: 2; }
        .bh .hf-steps { margin: 0; padding: 0; list-style: none; }
        .bh .hf-step { position: relative; display: grid; grid-template-columns: 30px minmax(0, 1fr); column-gap: 14px; margin: 0; padding-bottom: 14px; }
        .bh .hf-step:not(:last-child)::before { content: ''; position: absolute; inset-inline-start: 14px; top: 32px; bottom: 2px; width: 2px; border-radius: 2px; background: #d6e4ff; }
        .bh .hf-num { display: inline-grid; place-items: center; width: 30px; height: 30px; margin-top: 6px; border-radius: 50%; background: #0071e3; color: #fff; font-family: Inter, Arial, sans-serif; font-size: 14px; font-weight: 700; line-height: 1; }
        .bh .hf-body { display: flex; flex-wrap: wrap; align-items: baseline; gap: 2px 12px; min-width: 0; padding: 6px 14px 8px; border-radius: 12px; background: #fff; border: 1px solid #ececf0; box-shadow: 0 1px 2px rgba(0,0,0,.03); }
        .bh .hf-body b { font-size: 16px; line-height: 2.5; }
        .bh .hf-body small { flex-basis: 100%; order: 3; font-size: 14px; line-height: 2.4; color: #55555b; }
        .bh .hf-body .en { order: 2; margin-inline-start: auto; font-size: 12px; background: #f0f0f5; color: #3a3a40; }

        .rgh-scrim { position: fixed; inset: 0; z-index: 60; background: rgba(0,0,0,.32); -webkit-backdrop-filter: blur(4px); backdrop-filter: blur(4px); }
        .rgh-wrap { position: fixed; inset: 0; z-index: 61; display: flex; align-items: center; justify-content: center; padding: 16px; }
        .rgh-box { width: 100%; max-width: 900px; max-height: calc(100vh - 32px); display: flex; flex-direction: column; overflow: hidden; border-radius: 20px; background: #f5f5f7; box-shadow: 0 24px 64px rgba(0,0,0,.22); }
        .rgh-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; padding: 16px 18px 12px 22px; background: rgba(255,255,255,.9); border-bottom: 1px solid #e5e5ea; }
        .rgh-head h3 { margin: 0; font-size: 19px; font-weight: 600; letter-spacing: -.02em; color: #1d1d1f; }
        .rgh-head p { margin: 2px 0 0; font-size: 13px; color: #6e6e73; }
        .rgh-actions { display: flex; gap: 8px; align-items: center; }
        .rgh-guide { padding: 5px 12px; border-radius: 999px; background: #e8e8ed; color: #1d1d1f; font-size: 13px; font-weight: 600; text-decoration: none; }
        .rgh-guide:hover { background: #dcdce1; }
        .rgh-close { display: inline-grid; place-items: center; width: 30px; height: 30px; border: 0; border-radius: 50%; background: #e8e8ed; color: #1d1d1f; cursor: pointer; }
        .rgh-close:hover { background: #dcdce1; }
        .rgh-body { position: relative; overflow-y: auto; padding: 16px 18px 20px; }
        .rgh-body .bh-main { gap: 14px; }
        .rgh-state { padding: 24px 8px; text-align: center; color: #64748b; font-size: 15px; }
        .rgh-body .bh section { padding: 14px 20px; border-radius: 14px; box-shadow: none; transition: box-shadow .4s ease, background-color .4s ease; }
        .rgh-body .bh h2 { font-size: 20px; }
        .rgh-body .bh section.rgh-hit { box-shadow: 0 0 0 2px #0071e3, 0 8px 24px -8px rgba(0,113,227,.35); background: #f7fbff; }
        @media (max-width: 640px) { .rgh-wrap { padding: 0; align-items: flex-end; } .rgh-box { max-height: 92vh; border-radius: 20px 20px 0 0; } }
        @media (prefers-reduced-motion: reduce) { .rgh-body .bh section { transition: none; } }

        .hx-help-btn { display: inline-flex; align-items: center; gap: 6px; height: 36px; padding: 0 12px; border: 1px solid #cbd5e1; border-radius: 8px; background: #fff; color: #1e3a8a; font-size: 13px; font-weight: 600; white-space: nowrap; cursor: pointer; }
        .hx-help-btn:hover { background: #f1f5f9; border-color: #94a3b8; }
        .hx-help-btn:focus-visible { outline: 3px solid #93c5fd; outline-offset: 2px; }
        .hx-info { display: inline-grid; place-items: center; width: 20px; height: 20px; border: 0; border-radius: 50%; background: #e8eefc; color: #1e3a8a; font: 700 12px/1 Inter, Arial, sans-serif; cursor: pointer; vertical-align: middle; }
        .hx-info:hover { background: #d4defa; }
        .hx-info:focus-visible { outline: 3px solid #93c5fd; outline-offset: 2px; }
        @media print {
            .rgh-scrim, .rgh-wrap, .hx-info, .hx-help-btn { display: none !important; }
            .bh .hf { break-inside: avoid; background: none; }
            .bh-layout { display: block; } .bh-toc { display: none; } .bh { font-size: 13px; line-height: 2.2; }
            .bh section { border: 0; box-shadow: none; padding: 0 0 10px; } .bh figure, .bh table tr { break-inside: avoid; }
        }
    </style>
@endonce
