@props(['request', 'decided' => false])

{{--
    Issue #325: where a request stands against its SBP turnaround. While the clock runs: "Due in N working days",
    "Due today" or "Overdue by N". With decided=true, a decided request also shows "Within TAT" or "Late by N".
--}}
@php
    $tatState = \App\Support\AccountOpeningTurnaround::shared()->state($request);
    $showTat = $tatState !== null && ($decided || in_array($tatState['state'], ['due', 'due_today', 'overdue'], true));
@endphp
@if ($showTat)
    <span {{ $attributes->merge(['class' => 'mt-1 inline-flex items-center rounded-full border px-2 py-0.5 text-xs font-bold '.\App\Support\AccountOpeningTurnaround::tone($tatState['state'])]) }}
        data-tat="{{ $tatState['state'] }}" title="SBP turnaround: due {{ $tatState['due_on']->format('d-m-Y') }}">
        {{ \App\Support\AccountOpeningTurnaround::label($tatState) }}
    </span>
@endif
