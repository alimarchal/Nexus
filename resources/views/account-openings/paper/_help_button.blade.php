{{-- The "?" of one box: opens that box's own help (PaperFieldHelp) in the help window of the page. Needs $name, $shown. --}}
<button type="button" class="paper-help-btn" @click.prevent="openHelp(@js($name))" aria-label="Help: {{ $shown }}" title="Help: {{ $shown }}" data-field-help="{{ $name }}">?</button>
