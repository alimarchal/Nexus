{{-- One report of the AKSIC mark-up pack (each report has its own page and route). --}}
<div class="mk-report">
    @if (! $report['budget'])
        <p class="mk-note">No active AKSIC markup budget. Create and activate one on the Markup budget page first.</p>
    @elseif ($report['regions'] === [])
        <p class="mk-note">No districts match these filters.</p>
    @else
        <section class="mk-section" id="report-{{ $number }}">
            @include('reports.aksic-markup._report-'.($definition['partial'] ?? $number), ['measure' => $definition['measure'] ?? 'markup'])
        </section>
    @endif
</div>
