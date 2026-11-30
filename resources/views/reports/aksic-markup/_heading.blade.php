{{-- Reference-format heading for one report of the AKSIC mark-up pack. --}}
@php
    $budgetMillions = rtrim(rtrim(number_format((float) ($report['budget']?->total_amount ?? 0) / 1000000, 3), '0'), '.');
    // Titles as on the bank's reference pack (the hub cards use shorter names).
    $printTitles = [
        1 => 'Quota Utilisation by Region & District',
        2 => 'District-wise Quota vs Utilisation by Category',
        3 => 'Fresh (75%) vs Existing (25%) Business as per MOU',
        4 => 'Disabled (2%) & Transgender (2%)',
        5 => 'Grand Total, All Categories',
        6 => 'Undisbursed Summary, Utilisation and Average Rate of Return',
        7 => 'Quota Utilisation by Region & District',
        8 => 'District-wise Quota vs Utilisation by Category',
        9 => 'Fresh (75%) vs Existing (25%) Business as per MOU',
        10 => 'Consent-Awaited Cases',
    ];
    $programme = rtrim(rtrim(number_format((float) config('aksic.principal_programme_size') / 1000000, 3), '0'), '.');
    $headline = match ($number) {
        1 => 'MARK-UP (budget Rs '.$budgetMillions.' million) — '.$printTitles[1],
        6 => $printTitles[6],
        7 => 'PRINCIPAL (LENDING) (Rs '.$programme.' million) — '.$printTitles[7],
        8, 9 => 'PRINCIPAL (LENDING) — '.$printTitles[$number],
        10 => 'Consent-Awaited Cases — included in the quota utilisation',
        default => 'MARK-UP — '.$printTitles[$number],
    };
@endphp
@unless ($excel ?? false)
    <div class="mk-head">
        <p class="mk-bank">The Bank of Azad Jammu &amp; Kashmir</p>
        <p class="mk-title">{{ $headline }}</p>
        <p class="mk-sub">Position as on {{ $asOn->format('d.m.Y') }}@if ($number === 3) &nbsp;|&nbsp; Mark-up budget Rs {{ $budgetMillions }} million @endif @if ($number === 9) &nbsp;|&nbsp; Lending Rs {{ $programme }} million @endif &nbsp;|&nbsp; Amounts in Rupees</p>
        @if ($filterSummary ?? null)
            <p class="mk-sub">Filtered: {{ $filterSummary }}</p>
        @endif
    </div>
@else
    <table>
        <tr><td><b>The Bank of Azad Jammu &amp; Kashmir</b></td></tr>
        <tr><td><b>{{ $headline }}</b></td></tr>
        <tr><td>Position as on {{ $asOn->format('d.m.Y') }} | Amounts in Rupees</td></tr>
        @if ($filterSummary ?? null)
            <tr><td>Filtered: {{ $filterSummary }}</td></tr>
        @endif
    </table>
@endunless
