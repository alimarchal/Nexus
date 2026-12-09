{{--
    Header button that opens the module's Urdu Help window (<x-help.window>) on a topic.
    compact: a round icon button for the toolbar row (the list pages), named in its tooltip and label.
--}}
@props(['topic' => null, 'compact' => false])

@if ($compact)
    <button type="button" class="nexus-toolbar-action print:hidden" x-data @click="$dispatch('nx-help', { topic: @js($topic) })" aria-haspopup="dialog" aria-label="Help in Urdu" title="How this screen works, in Urdu" data-help-button>
        <svg aria-hidden="true" class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path stroke-linecap="round" stroke-linejoin="round" d="M9.879 7.519c1.171-1.025 3.071-1.025 4.242 0 1.172 1.025 1.172 2.687 0 3.712-.203.179-.43.326-.67.442-.745.361-1.45.999-1.45 1.827v.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 5.25h.008v.008H12v-.008Z" /></svg>
    </button>
@else
    <button type="button" class="hx-help-btn print:hidden" x-data @click="$dispatch('nx-help', { topic: @js($topic) })" aria-haspopup="dialog" title="How this screen works, in Urdu" data-help-button>
        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9.879 7.519c1.171-1.025 3.071-1.025 4.242 0 1.172 1.025 1.172 2.687 0 3.712-.203.179-.43.326-.67.442-.745.361-1.45.999-1.45 1.827v.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 5.25h.008v.008H12v-.008Z" /></svg>
        Help <span dir="rtl" lang="ur">(اردو)</span>
    </button>
@endif
