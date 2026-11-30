{{-- The selected reports of the pack, each starting on a new printed page. --}}
<div class="mk-report">
    @if (! $report['budget'])
        <p class="mk-note">No active AKSIC markup budget. Create and activate one on the Markup budget page first.</p>
    @else
        @foreach ($selected as $number)
            <section class="mk-section {{ $loop->first ? '' : 'mk-break' }}" id="report-{{ $number }}">
                @include('reports.aksic-markup._report-'.$number)
            </section>
        @endforeach
    @endif
</div>
