{{-- Reference-format heading for one report of the AKSIC mark-up pack. --}}
@php
    $budgetMillions = rtrim(rtrim(number_format((float) ($report['budget']?->total_amount ?? 0) / 1000000, 3), '0'), '.');
    $headline = match ($number) {
        1 => 'MARK-UP (budget Rs '.$budgetMillions.' million) — Quota Utilisation by Region & District',
        6 => $reportTitles[6],
        default => 'MARK-UP — '.$reportTitles[$number],
    };
@endphp
@unless ($excel ?? false)
    <div class="mk-head">
        <p class="mk-bank">The Bank of Azad Jammu &amp; Kashmir</p>
        <p class="mk-title">{{ $headline }}</p>
        <p class="mk-sub">Position as on {{ $asOn->format('d.m.Y') }}@if ($number === 3) &nbsp;|&nbsp; Mark-up budget Rs {{ $budgetMillions }} million @endif &nbsp;|&nbsp; Amounts in Rupees</p>
    </div>
@else
    <table>
        <tr><td><b>The Bank of Azad Jammu &amp; Kashmir</b></td></tr>
        <tr><td><b>{{ $headline }}</b></td></tr>
        <tr><td>Position as on {{ $asOn->format('d.m.Y') }} | Amounts in Rupees</td></tr>
    </table>
@endunless
