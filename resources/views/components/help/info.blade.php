{{-- Small ⓘ next to a field or panel: opens the Help window on one topic. --}}
@props(['topic', 'label' => 'Help on this'])

<button type="button" class="hx-info print:hidden" x-data @click.prevent="$dispatch('nx-help', { topic: @js($topic) })" aria-label="{{ $label }}" title="{{ $label }} (Urdu)" data-help-topic="{{ $topic }}">i</button>
