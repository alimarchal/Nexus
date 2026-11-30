<x-app-layout>
    <x-slot name="header">
        <div class="ak-head print:hidden">
            <div class="ak-head-text">
                <nav class="ak-crumbs" aria-label="Breadcrumb">
                    <a href="{{ route('reports.index') }}">Reports</a><span aria-hidden="true">›</span><span>AKSIC</span>
                </nav>
                <h1 class="ak-title">Mark-up Quota &amp; Utilisation</h1>
                <p class="ak-sub">Position as on {{ $asOn->format('d.m.Y') }} &middot; amounts in Rupees</p>
            </div>
            <div class="ak-head-actions">
                <a href="{{ route('reports.index') }}" class="ak-btn ak-btn-outline" title="Back"><span aria-hidden="true">←</span> Back</a>
                <a href="{{ route('reports.aksic-markup.export', ['format' => 'xlsx'] + request()->only('as_on', 'report')) }}" class="ak-btn ak-btn-outline">Excel</a>
                <a href="{{ route('reports.aksic-markup.export', ['format' => 'pdf'] + request()->only('as_on', 'report')) }}" class="ak-btn ak-btn-outline">PDF</a>
                <button type="button" onclick="window.print()" class="ak-btn ak-btn-primary">Print report</button>
            </div>
        </div>
    </x-slot>

    @include('aksics._ui-style')
    @include('reports.aksic-markup._style')

    <style>
        .mk-filter { display: flex; flex-wrap: wrap; gap: 10px; align-items: flex-end; background: #fff; border: 1px solid #d1d5db; border-radius: 10px; padding: 12px 14px; }
        .mk-filter label { display: block; font-size: 12px; font-weight: 600; color: #374151; margin-bottom: 3px; }
        .mk-filter input, .mk-filter select { border: 1px solid #9ca3af; border-radius: 6px; padding: 5px 8px; font-size: 13px; }
        .mk-card { background: #fff; border: 1px solid #d1d5db; border-radius: 10px; padding: 16px; overflow-x: auto; }
        @media print {
            html, body { background: #fff !important; }
            .mk-page { max-width: none !important; padding: 0 !important; margin: 0 !important; }
            .mk-card { border: 0 !important; padding: 0 !important; overflow: visible !important; }
            table.mk-table { font-size: 8px !important; }
            table.mk-table th, table.mk-table td { padding: 2px 3px !important; }
        }
    </style>

    <div class="mk-page mx-auto max-w-7xl space-y-5 px-4 py-6 sm:px-6 lg:px-8">
        <form method="GET" action="{{ route('reports.aksic-markup') }}" class="mk-filter print:hidden">
            <div>
                <label for="as_on">Position as on</label>
                <input type="text" id="as_on" name="as_on" value="{{ $asOn->format('d.m.Y') }}" placeholder="dd.mm.yyyy">
            </div>
            <div>
                <label for="report">Report</label>
                <select id="report" name="report">
                    <option value="">All six reports</option>
                    @foreach ($reportTitles as $number => $title)
                        <option value="{{ $number }}" @selected(count($selected) === 1 && $selected[0] === $number)>{{ $number }}. {{ $title }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="ak-btn ak-btn-primary">Show</button>
        </form>

        <div class="mk-card">
            @include('reports.aksic-markup._sections')
        </div>
    </div>
</x-app-layout>
