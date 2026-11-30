{{-- Reference-format heading for one report of the AKSIC mark-up pack. --}}
@unless ($excel ?? false)
<div class="mk-head">
    <p class="mk-bank">The Bank of Azad Jammu &amp; Kashmir</p>
    <p class="mk-title">MARK-UP {{ strtoupper($reportTitles[$number]) }}</p>
    <p class="mk-sub">Position as on {{ $asOn->format('d.m.Y') }} &nbsp;&middot;&nbsp; Amounts in Rupees</p>
</div>
@endunless
