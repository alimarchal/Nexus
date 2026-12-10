{{--
    Apple-style layer for the User module screens (users, roles, permissions, managers, designations).
    Opt-in: include after settings.partials.ui-style and add the "apple-ui" class to the page's .ak-page.
    System font, soft borderless cards with hairline separators, iOS grey-filled inputs, capsule
    pills and buttons, and a floating frosted capsule for bulk actions. Other screens are untouched.
--}}
@once
<style>
    .apple-ui, body:has(.ak-page.apple-ui) .ak-head {
        --ap-text: #1d1d1f; --ap-muted: #6e6e73; --ap-hair: rgba(60,60,67,.14); --ap-hair-soft: rgba(60,60,67,.08);
        --ap-fill: #f2f2f7; --ap-fill-hover: #e9e9ef; --ap-blue: #0071e3; --ap-ring: rgba(0,113,227,.18);
        --ap-card-shadow: 0 0 0 .5px rgba(0,0,0,.06), 0 1px 2px rgba(0,0,0,.04), 0 10px 30px -12px rgba(0,0,0,.10);
        font-family: -apple-system, BlinkMacSystemFont, "SF Pro Text", "SF Pro Display", "Inter", "Segoe UI", system-ui, sans-serif;
        -webkit-font-smoothing: antialiased; -moz-osx-font-smoothing: grayscale; color: var(--ap-text);
    }

    /* Header */
    body:has(.ak-page.apple-ui) .ak-title { font-weight: 700; letter-spacing: -.022em; color: var(--ap-text); }
    body:has(.ak-page.apple-ui) .ak-sub, body:has(.ak-page.apple-ui) .ak-crumbs { color: var(--ap-muted); }
    body:has(.ak-page.apple-ui) .ak-crumbs a { color: var(--ap-blue); }

    /* Buttons: capsules; secondary ones are white with a hairline, like macOS */
    body:has(.ak-page.apple-ui) .ak-btn, .apple-ui .ak-btn { font-weight: 600; letter-spacing: -.005em; transition: background .15s, box-shadow .15s, transform .06s; }
    body:has(.ak-page.apple-ui) .ak-btn:active, .apple-ui .ak-btn:active { transform: scale(.98); }
    body:has(.ak-page.apple-ui) .ak-btn-outline, .apple-ui .ak-btn-outline, .apple-ui .ak-btn-ghost {
        background: #fff; border-color: transparent; color: var(--ap-text); box-shadow: 0 0 0 .5px rgba(0,0,0,.14), 0 1px 2px rgba(0,0,0,.05); }
    body:has(.ak-page.apple-ui) .ak-btn-outline:hover, .apple-ui .ak-btn-outline:hover, .apple-ui .ak-btn-ghost:hover { background: #fafafa; border-color: transparent; }
    .apple-ui .ak-btn-danger-outline { background: #fff; border-color: transparent; color: #d70015; box-shadow: 0 0 0 .5px rgba(215,0,21,.35); }
    .apple-ui .ak-btn-danger-outline:hover { background: #fff5f5; }
    body:has(.ak-page.apple-ui) .ak-head .ak-btn-primary, .apple-ui .ak-btn-primary { box-shadow: 0 1px 2px rgba(0,0,0,.08), 0 4px 12px -4px rgba(0,113,227,.45); }

    /* Cards */
    .apple-ui .ak-card, .apple-ui .uf-card, .apple-ui .nexus-filter-surface {
        border: 0 !important; border-radius: 18px !important; background: #fff; box-shadow: var(--ap-card-shadow) !important; }
    .apple-ui .uf-card-head { background: transparent; border-bottom: .5px solid var(--ap-hair); border-radius: 18px 18px 0 0; }
    .apple-ui .uf-card-title { letter-spacing: -.01em; }
    .apple-ui .uf-step { background: var(--ap-blue); }

    /* Fields: iOS grey fill, blue focus ring */
    .apple-ui .ak-field label, .apple-ui .uf-field label { font-size: 12.5px; font-weight: 600; color: var(--ap-muted); }
    .apple-ui .ak-field input, .apple-ui .ak-field select, .apple-ui .uf-field input, .apple-ui .uf-field select,
    .apple-ui .ak-search input, .apple-ui .pm-toolbar .ak-search input {
        background: var(--ap-fill); border: 1px solid transparent; border-radius: 10px; color: var(--ap-text); }
    .apple-ui .ak-field input:focus, .apple-ui .ak-field select:focus, .apple-ui .uf-field input:focus, .apple-ui .uf-field select:focus,
    .apple-ui .ak-search input:focus { background: #fff; border-color: var(--ap-blue); box-shadow: 0 0 0 4px var(--ap-ring); outline: none; }
    .apple-ui .uf-field input[readonly] { background: var(--ap-fill); color: var(--ap-muted); }
    .apple-ui .select2-container .select2-selection--single { background: var(--ap-fill) !important; border: 1px solid transparent !important; border-radius: 10px !important; }
    .apple-ui .select2-container--focus .select2-selection--single, .apple-ui .select2-container--open .select2-selection--single {
        background: #fff !important; border-color: var(--ap-blue) !important; box-shadow: 0 0 0 4px var(--ap-ring) !important; }

    /* Segmented tabs, chips and pills */
    .apple-ui .ak-tabs { background: rgba(118,118,128,.12); border-radius: 10px; padding: 3px; }
    .apple-ui .ak-tab { border-radius: 8px; color: var(--ap-text); font-weight: 500; }
    .apple-ui .ak-tab.is-active { font-weight: 600; box-shadow: 0 3px 8px rgba(0,0,0,.12), 0 3px 1px rgba(0,0,0,.04); }
    .apple-ui .ak-count { background: rgba(118,118,128,.14); color: var(--ap-text); font-weight: 600; }
    .apple-ui .ak-tab.is-active .ak-count, .apple-ui .ak-count-dark { background: var(--ap-blue); color: #fff; }
    .apple-ui .ak-chip { background: var(--ap-fill); border: 0; border-radius: 999px; color: var(--ap-text); }
    .apple-ui .ak-chip:hover { background: var(--ap-fill-hover); }
    .apple-ui .ak-pill { background: rgba(0,113,227,.09); color: #0058b0; border-radius: 999px; font-weight: 600; }
    .apple-ui .ak-pill-red { background: rgba(255,59,48,.12); color: #c4161c; }
    .apple-ui .ak-status { border-radius: 999px; font-weight: 600; }
    .apple-ui .ak-status-green { background: rgba(52,199,89,.14); color: #1a7f37; }
    .apple-ui .ak-status-red { background: rgba(255,59,48,.12); color: #c4161c; }
    .apple-ui .ak-status-slate { background: rgba(118,118,128,.14); color: #48484a; }
    .apple-ui .ak-status-amber { background: rgba(255,149,0,.16); color: #9a5b00; }

    /* Table: hairlines, frosted sticky header, gentle hover */
    .apple-ui .ak-dt-scroll { border-top: .5px solid var(--ap-hair); border-bottom: .5px solid var(--ap-hair); }
    .apple-ui .ak-dt thead th { background: rgba(250,250,252,.88); -webkit-backdrop-filter: saturate(180%) blur(20px); backdrop-filter: saturate(180%) blur(20px);
        text-transform: none; letter-spacing: 0; font-size: 12px; font-weight: 600; color: var(--ap-muted); border-bottom: .5px solid var(--ap-hair); }
    .apple-ui .ak-dt thead th a { color: inherit; }
    .apple-ui .ak-dt td { border-bottom: .5px solid var(--ap-hair-soft); }
    .apple-ui .ak-dt tbody tr { transition: background .12s; }
    .apple-ui .ak-dt tbody tr:hover > td { background: #f9f9fb; }
    .apple-ui .ak-dt td.ak-mono { white-space: nowrap; }
    .apple-ui .ak-primary-link { color: var(--ap-text); font-weight: 600; }
    .apple-ui .ak-primary-link:hover { color: var(--ap-blue); }
    .apple-ui .ak-avatar { background: linear-gradient(180deg, #a1a1aa, #71717a); color: #fff; }
    .apple-ui .ak-icon { border-radius: 999px; color: var(--ap-muted); }
    .apple-ui .ak-icon:hover { background: rgba(118,118,128,.12); color: var(--ap-text); }
    .apple-ui .ak-icon-view { color: var(--ap-blue); }
    .apple-ui .ak-icon-danger:hover { background: rgba(255,59,48,.12); color: #d70015; }
    .apple-ui .ak-seg { border: 0; background: rgba(118,118,128,.12); border-radius: 9px; padding: 2px; }
    .apple-ui .ak-seg-sm button { background: transparent; border-radius: 7px; color: var(--ap-text); font-weight: 500; }
    .apple-ui .ak-seg-sm button + button { border-left: 0; }
    .apple-ui .ak-seg-sm button.is-on { background: #fff; color: var(--ap-text); font-weight: 600; box-shadow: 0 3px 8px rgba(0,0,0,.12), 0 3px 1px rgba(0,0,0,.04); }
    .apple-ui .ak-dt input[type="checkbox"] { border-radius: 5px; color: var(--ap-blue); }

    /* Bulk actions: a floating frosted capsule that stays in view while scrolling the table */
    .apple-ui .ak-bulk { position: sticky; top: 12px; z-index: 30; width: fit-content; max-width: calc(100% - 32px); margin: 10px auto;
        padding: 7px 8px 7px 18px; border: 0; border-radius: 999px; color: #fff;
        background: rgba(29,29,31,.86); -webkit-backdrop-filter: saturate(180%) blur(20px); backdrop-filter: saturate(180%) blur(20px);
        box-shadow: 0 14px 34px -10px rgba(0,0,0,.45); }
    .apple-ui .ak-bulk b { font-weight: 600; }
    .apple-ui .ak-bulk .ak-link-btn { color: #64b5ff; }
    .apple-ui .ak-bulk .select2-container .select2-selection--single { background: rgba(255,255,255,.14) !important; border-color: transparent !important; border-radius: 999px !important; height: 32px; }
    .apple-ui .ak-bulk .select2-container .select2-selection__rendered, .apple-ui .ak-bulk .select2-selection__placeholder { color: #fff !important; }
    .apple-ui .ak-bulk .ak-btn-primary { background: #fff; color: #1d1d1f; box-shadow: none; border-radius: 999px; }
    .apple-ui .ak-bulk .ak-btn-primary[disabled] { opacity: .45; }
    .apple-ui .ak-bulk .ak-btn-ghost { background: transparent; color: #fff; box-shadow: none; border-radius: 999px; }
    .apple-ui .ak-bulk .ak-btn-ghost:hover { background: rgba(255,255,255,.12); }

    /* Sticky action bar on forms: frosted */
    .apple-ui .uf-actions { border: 0; border-radius: 18px; background: rgba(255,255,255,.78); -webkit-backdrop-filter: saturate(180%) blur(20px); backdrop-filter: saturate(180%) blur(20px);
        box-shadow: 0 0 0 .5px rgba(0,0,0,.08), 0 12px 30px -12px rgba(0,0,0,.18); }

    /* Permission matrix pills */
    .apple-ui .pm-tabs { border-bottom: .5px solid var(--ap-hair); }
    .apple-ui .pm-tabs button.is-active { color: var(--ap-blue); border-bottom-color: var(--ap-blue); }
    .apple-ui .pm-section-head { background: rgba(246,246,248,.92); -webkit-backdrop-filter: blur(16px); backdrop-filter: blur(16px); border-bottom: .5px solid var(--ap-hair); }
    .apple-ui .pm-section-head h4 { text-transform: none; letter-spacing: -.005em; font-size: 13px; }
    .apple-ui .pm-row { border-bottom: .5px solid var(--ap-hair-soft); }
    .apple-ui .pm-act { border: 0; background: var(--ap-fill); color: var(--ap-text); }
    .apple-ui .pm-act.is-on { background: rgba(0,113,227,.12); color: #0058b0; box-shadow: inset 0 0 0 1px rgba(0,113,227,.35); }
    .apple-ui .pm-act.is-role { background: rgba(52,199,89,.14); color: #1a7f37; box-shadow: inset 0 0 0 1px rgba(52,199,89,.35); }

    /* Pager and empty state */
    .apple-ui .ak-pager { color: var(--ap-muted); }
    .apple-ui .ak-empty h2 { letter-spacing: -.015em; }
</style>
@endonce
