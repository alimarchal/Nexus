@props(['request'])

{{--
    Issue #309: a form the Inputter corrected and sent again, now with an approver. Amber, unlike the stage and status
    badges, with the count when it came back more than once and, under it, who sent it back, when and why.
--}}
@if ($request->isResubmitted())
    @php($summary = $request->lastReturnSummary())
    <span {{ $attributes->merge(['class' => 'mt-1 flex flex-col items-start']) }} data-resubmitted="{{ $request->return_count }}">
        <span class="inline-flex items-center gap-1 rounded-full border border-amber-400 bg-amber-100 px-2 py-0.5 text-xs font-bold text-amber-900" title="{{ $summary }}">
            <svg class="h-3 w-3" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M15.312 11.424a5.5 5.5 0 0 1-9.201 2.466l-.312-.311h2.433a.75.75 0 0 0 0-1.5H3.989a.75.75 0 0 0-.75.75v4.242a.75.75 0 0 0 1.5 0v-2.43l.31.31a7 7 0 0 0 11.712-3.138.75.75 0 0 0-1.449-.39Zm1.23-3.723a.75.75 0 0 0 .219-.53V2.929a.75.75 0 0 0-1.5 0V5.36l-.31-.31A7 7 0 0 0 3.239 8.188a.75.75 0 1 0 1.448.389A5.5 5.5 0 0 1 13.89 6.11l.311.31h-2.432a.75.75 0 0 0 0 1.5h4.243a.75.75 0 0 0 .53-.219Z" clip-rule="evenodd" /></svg>
            Resubmitted{{ $request->return_count > 1 ? ' ×'.$request->return_count : '' }}
        </span>
        @if ($summary)
            <span class="mt-0.5 block max-w-xs text-xs text-amber-900" data-resubmitted-detail>{{ $summary }}</span>
        @endif
    </span>
@endif
