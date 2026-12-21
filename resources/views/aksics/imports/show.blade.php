<x-app-layout>
    <x-slot name="header">
        <div class="ak-head">
            <div>
                <nav class="ak-crumbs" aria-label="Breadcrumb">
                    <a href="{{ route('aksic.index') }}">AKSIC Loan Cases</a><span aria-hidden="true">›</span>
                    <a href="{{ route('aksic-imports.index') }}">Imports</a><span aria-hidden="true">›</span>
                    <span aria-current="page">Import #{{ $import->id }}</span>
                </nav>
                <h1 class="ak-title">Excel import</h1>
                <p class="ak-sub">{{ $import->original_name }} &middot; uploaded {{ $import->created_at->format('d.m.Y H:i') }}@if ($import->user) by {{ $import->user->name }}@endif</p>
            </div>
            <a href="{{ route('aksic.index') }}" class="nexus-toolbar-action px-4 text-sm font-medium"><span aria-hidden="true">←</span> Back to cases</a>
        </div>
    </x-slot>

    @include('aksics._ui-style')

    <div class="ak-page" x-data="aksicImportProgress(@js($payload), @js(route('aksic-imports.status', $import)))" x-init="start()">
        @if (session('success'))
            <div class="ak-alert" style="background:#dcfce7;border-color:#86efac;color:#14532d" role="status">{{ session('success') }}</div>
        @endif
        @if (session('error'))
            <div class="ak-alert ak-alert-error" role="alert">{{ session('error') }}</div>
        @endif

        <div class="ak-card" style="padding:20px 24px">
            <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px">
                <div>
                    <span class="ak-scope" :style="statusStyle()" x-text="statusLabel()"></span>
                    <span class="ak-sub" style="margin-left:8px" x-show="state.total_rows !== null">
                        <span x-text="state.processed_rows"></span> of <span x-text="state.total_rows"></span> rows checked
                    </span>
                    <span class="ak-sub" style="margin-left:8px" x-show="state.total_rows === null">Reading the file…</span>
                </div>
                <div class="ak-head-actions">
                    <form method="POST" action="{{ route('aksic-imports.retry', $import) }}" x-show="state.can_retry" x-cloak x-data="{ busy: false }" @submit="if (busy) { $event.preventDefault(); return; } busy = true;">
                        @csrf
                        <button type="submit" class="ak-btn ak-btn-primary" :disabled="busy" :style="busy ? 'opacity:.6;cursor:not-allowed' : ''">
                            <span x-show="!busy">Retry (continues where it stopped)</span><span x-show="busy" x-cloak>Retrying…</span>
                        </button>
                    </form>
                    <a :href="'{{ route('aksic-imports.errors', $import) }}'" class="ak-btn ak-btn-outline" x-show="state.error_count > 0" x-cloak>Download skipped rows (CSV)</a>
                    <a href="{{ route('aksic.index') }}" class="ak-btn ak-btn-outline" x-show="state.finished" x-cloak>View cases</a>
                </div>
            </div>

            <div role="progressbar" aria-label="Import progress" aria-valuemin="0" aria-valuemax="100" :aria-valuenow="state.percent"
                style="margin-top:16px;height:14px;border-radius:999px;background:var(--ak-slate-bg);overflow:hidden;border:1px solid var(--ak-line)">
                <div :style="'width:' + state.percent + '%;height:100%;transition:width .4s;background:' + barColour()"></div>
            </div>
            <p class="ak-sub" style="margin-top:6px"><b x-text="state.percent + '%'"></b> <span x-show="state.started_at">&middot; started <span x-text="state.started_at"></span></span> <span x-show="state.finished_at">&middot; finished <span x-text="state.finished_at"></span></span></p>

            <div style="display:grid;gap:12px;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));margin-top:16px">
                <div class="ak-kpi" style="display:block"><div class="ak-sub">Imported</div><div class="ak-title" style="color:var(--ak-green)" x-text="state.imported"></div></div>
                <div class="ak-kpi" style="display:block"><div class="ak-sub">Skipped</div><div class="ak-title" style="color:var(--ak-amber)" x-text="state.skipped"></div></div>
                <div class="ak-kpi" style="display:block" x-show="state.approve_after" x-cloak><div class="ak-sub">Approved</div><div class="ak-title" style="color:var(--ak-green)" x-text="state.approved"></div></div>
                <div class="ak-kpi" style="display:block" x-show="state.approve_after && state.waiting_date > 0" x-cloak><div class="ak-sub">Waiting for disbursement date</div><div class="ak-title" style="color:var(--ak-amber)" x-text="state.waiting_date"></div></div>
                <div class="ak-kpi" style="display:block"><div class="ak-sub">Rows in file</div><div class="ak-title" x-text="state.total_rows ?? '…'"></div></div>
            </div>

            <div class="ak-alert ak-alert-error" role="alert" style="margin-top:16px" x-show="state.status === 'failed'" x-cloak>
                <b>The import stopped.</b> <span x-text="state.message"></span>
                Rows already imported are kept. Press Retry to continue from the next row.
            </div>
            <div class="ak-alert ak-alert-warn" role="status" style="margin-top:16px" x-show="state.stalled && state.status !== 'failed'" x-cloak>
                No progress for a few minutes. The queue worker may not be running. Start it (<code>php artisan queue:work</code>) or press Retry.
            </div>
        </div>

        <div class="ak-card" style="padding:20px 24px;margin-top:16px" x-show="state.error_count > 0" x-cloak>
            <h2 style="font-weight:700;font-size:1.1rem">Skipped rows (<span x-text="state.error_count"></span>)</h2>
            <p class="ak-sub">Nothing was saved for these rows. Fix them in the Excel file and import again; rows already imported are skipped automatically.</p>
            <ul style="margin:10px 0 0 18px;list-style:disc;font-size:13px;max-height:420px;overflow:auto">
                <template x-for="error in state.errors" :key="error">
                    <li x-text="error"></li>
                </template>
            </ul>
            <p class="ak-sub" x-show="state.error_count > state.errors.length">Showing the first <span x-text="state.errors.length"></span>. Download the CSV for all of them.</p>
        </div>
    </div>

    <script>
        document.addEventListener('alpine:init', () => {
            Alpine.data('aksicImportProgress', (initial, url) => ({
                state: initial,
                timer: null,
                start() {
                    if (! this.state.finished) { this.timer = setInterval(() => this.poll(), 2000); }
                },
                async poll() {
                    try {
                        const response = await fetch(url, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' });
                        if (! response.ok) { return; }
                        this.state = await response.json();
                        if (this.state.finished) { clearInterval(this.timer); }
                    } catch (e) { /* network blip: keep polling */ }
                },
                statusLabel() {
                    return { queued: 'Waiting in the queue', processing: (this.state.approve_after && this.state.message === 'Approving cases...') ? 'Approving…' : 'Importing…', completed: 'Completed', failed: 'Failed' }[this.state.status] ?? this.state.status;
                },
                statusStyle() {
                    const colours = { queued: '#fef3c7;color:#78350f', processing: '#dbeafe;color:#1e3a8a', completed: '#dcfce7;color:#14532d', failed: '#fee2e2;color:#7f1d1d' };
                    return 'background:' + (colours[this.state.status] ?? '#f1f5f9');
                },
                barColour() {
                    return this.state.status === 'failed' ? '#dc2626' : (this.state.status === 'completed' ? '#15803d' : '#1e3a8a');
                },
            }));
        });
    </script>
</x-app-layout>
