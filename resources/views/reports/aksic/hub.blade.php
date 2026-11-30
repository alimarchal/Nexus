@php
    /** Simple line icons (24px grid, 1.6 stroke) so every card reads at a glance. */
    $icons = [
        'map' => 'M9 4 3 6v14l6-2 6 2 6-2V4l-6 2-6-2Zm0 0v14m6-12v14',
        'users' => 'M16 19v-1a4 4 0 0 0-4-4H7a4 4 0 0 0-4 4v1M9.5 10a3 3 0 1 0 0-6 3 3 0 0 0 0 6Zm11.5 9v-1a4 4 0 0 0-3-3.87M15.5 4.13a3 3 0 0 1 0 5.74',
        'split' => 'M12 3v18M5 8h4M5 12h4m6-4h4m-4 4h4M5 16h4m6 0h4',
        'heart' => 'M12 20s-7-4.35-7-10a4 4 0 0 1 7-2.65A4 4 0 0 1 19 10c0 5.65-7 10-7 10Z',
        'sum' => 'M18 5H6l6 7-6 7h12',
        'clock' => 'M12 7v5l3 2m6-2a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z',
        'rules' => 'M9 6h11M9 12h11M9 18h11M4.5 6h.01M4.5 12h.01M4.5 18h.01',
        'calendar' => 'M7 3v3m10-3v3M4 9h16M5 5h14a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1Z',
        'alert' => 'M12 9v4m0 4h.01M10.3 4.3 2.6 18a2 2 0 0 0 1.7 3h15.4a2 2 0 0 0 1.7-3L13.7 4.3a2 2 0 0 0-3.4 0Z',
        'check' => 'M9 12l2 2 4-4m6 2a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z',
    ];
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <nav class="rh-crumbs" aria-label="Breadcrumb">
                    <a href="{{ route('reports.index') }}">Reports</a><span aria-hidden="true">›</span><span aria-current="page">AKSIC</span>
                </nav>
                <h2 class="rh-title">AKSIC reports</h2>
            </div>
            <a href="{{ route('reports.index') }}" class="nexus-toolbar-action" aria-label="Back to reports" title="Back to reports">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-5" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 15 3 9m0 0 6-6M3 9h12a6 6 0 0 1 0 12h-3" />
                </svg>
            </a>
        </div>
    </x-slot>

    <style>
        .rh-crumbs { display: flex; gap: .4rem; font-size: .8125rem; color: #6b6e78; margin-bottom: .15rem; }
        .rh-crumbs a { color: inherit; text-decoration: none; }
        .rh-crumbs a:hover { color: var(--nexus-navy, #1e3a8a); text-decoration: underline; }
        .rh-title { font-size: 1.5rem; font-weight: 650; letter-spacing: -.025em; line-height: 1.15; color: #191a20; }
        .rh-section + .rh-section { margin-top: 2.25rem; }
        .rh-section-head { margin-bottom: .875rem; }
        .rh-section-title { font-size: 1.0625rem; font-weight: 650; letter-spacing: -.01em; color: #191a20; }
        .rh-section-hint { font-size: .875rem; color: #6b6e78; margin-top: .125rem; }
        .rh-grid { display: grid; gap: 1rem; grid-template-columns: repeat(auto-fill, minmax(min(100%, 17.5rem), 1fr)); }
        .rh-card {
            display: flex; gap: .875rem; align-items: flex-start; height: 100%;
            padding: 1.125rem 1.125rem 1.25rem; background: #fff; color: inherit; text-decoration: none;
        }
        .rh-icon {
            flex: none; display: grid; place-items: center; width: 2.5rem; height: 2.5rem;
            border-radius: .75rem; background: #eef2fb; color: var(--nexus-navy, #1e3a8a);
        }
        .rh-card-title { font-size: 1rem; font-weight: 600; letter-spacing: -.01em; line-height: 1.3; color: #191a20; }
        .rh-card-text { font-size: .875rem; line-height: 1.45; color: #5f626c; margin-top: .25rem; }
        .rh-card-go { margin-left: auto; align-self: center; color: #a3a6b0; flex: none; }
        /* Instant press feedback; a small lift only for precise pointers that allow motion. */
        .rh-card:active { transform: scale(.985); transition: transform 100ms ease-out; }
        @media (hover: hover) and (pointer: fine) and (prefers-reduced-motion: no-preference) {
            .rh-card { transition: transform 150ms ease-out, border-color 150ms ease, box-shadow 150ms ease; }
            .rh-card:hover { transform: translateY(-2px); }
            .rh-card:hover .rh-card-go { color: var(--nexus-navy, #1e3a8a); }
        }
        @media (prefers-reduced-motion: reduce) { .rh-card, .rh-card:active { transform: none; transition: none; } }
        @media (prefers-contrast: more) { .rh-card { border-color: #6b6e78; } .rh-card-text, .rh-section-hint { color: #3c3f47; } }
    </style>

    <div class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8">
        @foreach ($groups as $groupKey => $group)
            <section class="rh-section" aria-labelledby="rh-{{ $groupKey }}">
                <div class="rh-section-head">
                    <h3 class="rh-section-title" id="rh-{{ $groupKey }}">{{ $group['title'] }}</h3>
                    <p class="rh-section-hint">{{ $group['hint'] }}</p>
                </div>
                <div class="rh-grid">
                    @foreach ($group['reports'] as $reportKey => $report)
                        <a href="{{ route(\App\Support\AksicReports::route($reportKey)) }}" class="rh-card nexus-module-card" data-report="{{ $reportKey }}">
                            <span class="rh-icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24" class="size-5" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="{{ $icons[$report['icon']] ?? $icons['map'] }}" />
                                </svg>
                            </span>
                            <span>
                                <span class="rh-card-title block">{{ $report['title'] }}</span>
                                <span class="rh-card-text block">{{ $report['description'] }}</span>
                            </span>
                            <svg class="rh-card-go size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="m9 6 6 6-6 6" /></svg>
                        </a>
                    @endforeach
                </div>
            </section>
        @endforeach
    </div>
</x-app-layout>
