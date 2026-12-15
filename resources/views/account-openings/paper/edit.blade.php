@php
    // Alpine needs every field present so x-model and the conditions never meet an undefined value.
    $state = [];
    foreach (\App\Support\PaperForm\PaperFormSchema::sections() as $section) {
        foreach ($section['fields'] as $field) {
            if (in_array($field['type'], ['heading', 'terms'], true)) {
                continue;
            }

            $default = match ($field['type']) {
                'checks' => [],
                'checkbox' => false,
                default => '',
            };
            $state[$field['name']] = $values[$field['name']] ?? $default;
            if (isset($field['other'])) {
                $state[$field['name'].'_other'] = $values[$field['name'].'_other'] ?? '';
            }
        }
    }
    $sections = \App\Support\PaperForm\PaperFormSchema::sections();
    // Steps of neighbouring sections (issue #308): the wizard moves a step at a time, each step shows its sections in order.
    $stepList = \App\Support\PaperForm\PaperFormLayout::steps();
    $sectionShows = collect($sections)->mapWithKeys(fn (array $section): array => [$section['key'] => (object) ($section['show'] ?? [])])->all();
    $stepOf = collect($stepList)->flatMap(fn (array $step): array => array_fill_keys($step['sections'], $step['key']))->all();
    $help = \App\Support\PaperForm\PaperFormHelp::SECTIONS;
    $fieldHelp = \App\Support\PaperForm\PaperFieldHelp::all();
    $requiredBySection = \App\Support\PaperForm\PaperFormLayout::requiredBySection();
    $conditions = \App\Support\PaperForm\PaperFormLayout::conditions();
    // A number whose format follows an earlier answer (the identification number after its type) => that answer.
    $followers = collect(array_keys($conditions))
        ->mapWithKeys(fn (string $name): array => [$name => \App\Support\PaperForm\PaperFieldFormats::byAnswer($name)['field'] ?? null])
        ->filter()->all();
    // Section 19 (issue #300): its checklists with the answers that switch them on, and the documents already uploaded.
    $documentFields = collect(collect($sections)->firstWhere('key', 'documents')['fields'] ?? [])
        ->mapWithKeys(fn (array $field): array => [$field['name'] => (object) ($field['show'] ?? [])])->all();
    $uploadedSlots = $accountOpeningRequest->getMedia(\App\Support\PaperForm\PaperUploads::COLLECTION)
        ->map(fn ($media) => $media->getCustomProperty('slot'))->filter()->values()->all();
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="min-w-0">
                <h2 class="inline-block text-lg font-semibold leading-tight text-gray-800 dark:text-gray-200 sm:text-xl">Old Account Opening Form (BAJK paper form)</h2>
                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ $accountOpeningRequest->request_number }} &middot; {{ $accountOpeningRequest->branch?->code }} {{ $accountOpeningRequest->branch?->name }}</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <x-help.button :topic="'fill'" />
                <a href="{{ route('account-openings.show', $accountOpeningRequest) }}"
                    class="inline-flex items-center rounded-md border border-transparent bg-blue-950 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white transition duration-150 ease-in-out hover:bg-green-800">Summary</a>
                <a href="{{ route('account-openings.index') }}"
                    class="inline-flex items-center rounded-md border border-transparent bg-blue-950 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white transition duration-150 ease-in-out hover:bg-green-800">Back to list</a>
            </div>
        </div>
    </x-slot>

    <x-help.window :guide="'account-opening-old'" :topic="'fill'" />

    <div class="py-6">
        <div class="mx-auto max-w-7xl sm:px-6 lg:px-8">
            <x-status-message />
            @include('account-openings.paper._error_summary')

            {{--
                One section at a time (Previous / Next, or jump from the list), in the paper's order. Every section stays
                in the one form, so Save still posts all of it exactly as before; "Show all" puts the whole form on one page.
            --}}
            <form method="POST" action="{{ route('account-openings.paper.update', $accountOpeningRequest) }}" id="paper-form" novalidate
                x-data="{
                    d: @js($state),
                    steps: @js($stepList),
                    sectionShows: @js((object) $sectionShows),
                    stepOf: @js((object) $stepOf),
                    fieldHelp: @js($fieldHelp),
                    required: @js((object) $requiredBySection),
                    conditions: @js((object) $conditions),
                    // A box that an earlier answer now hides is emptied at once (Joint back to Single, another nature of
                    // account, a Pak Rupee type after a Foreign Currency one …), and so is an Other (specify) text once
                    // Other is no longer chosen, so nothing hidden is kept or checked.
                    prune() {
                        let cleared = false;
                        for (const [name, rule] of Object.entries(this.conditions)) {
                            const applies = rule.when.some((all) => all.every((show) => this.holds(show)));
                            if (! applies && ! this.blank(this.d[name])) { this.d[name] = Array.isArray(rule.empty) ? [] : rule.empty; cleared = true; }
                            if (rule.other && (! applies || ! this.picked(name, rule.other)) && this.d[name + '_other']) { this.d[name + '_other'] = ''; cleared = true; }
                        }
                        if (cleared && window.jQuery) { this.$nextTick(() => window.jQuery(this.$root).find('select.select2-hidden-accessible').trigger('change.select2')); }
                    },
                    documentFields: @js((object) $documentFields),
                    uploaded: @js($uploadedSlots),
                    // Whether the nature of account switches on any checklist of section 19.
                    hasDocuments() { return Object.values(this.documentFields).some((show) => this.holds(show)); },
                    // The ticked documents of section 19, and how many of them have a file.
                    documentCount() {
                        let ticked = 0, done = 0;
                        for (const [name, show] of Object.entries(this.documentFields)) {
                            if (! this.holds(show)) { continue; }
                            for (const key of [].concat(this.d[name] ?? [])) { ticked++; if (this.uploaded.includes('document:' + name + '.' + key)) { done++; } }
                        }
                        return { ticked, done };
                    },
                    noteUpload(detail) { this.uploaded = this.uploaded.filter((slot) => slot !== detail.slot).concat(detail.uploaded ? [detail.slot] : []); },
                    helpName: null,
                    openHelp(name) { this.helpName = name; this.$nextTick(() => this.$refs.fieldHelp.showModal()); },
                    help() { return this.fieldHelp[this.helpName] || { title: '', note: null, rules: [] }; },
                    blank(value) { return value === null || value === undefined || value === '' || value === false || (Array.isArray(value) && value.length === 0); },
                    // A step's badge adds up its shown sections: mandatory boxes still empty, or a tick once all are filled.
                    shownSections(stepKey) { return ((this.steps.find((step) => step.key === stepKey) || {}).sections || []).filter((key) => this.holds(this.sectionShows[key] || {})); },
                    left(stepKey) { return this.shownSections(stepKey).reduce((total, key) => total + (this.required[key] || []).filter((field) => this.holds(field.show) && this.blank(this.d[field.name])).length, 0); },
                    hasRequired(stepKey) { return this.shownSections(stepKey).some((key) => (this.required[key] || []).some((field) => this.holds(field.show))); },
                    current: null,
                    showAll: false,
                    storeKey: 'aof-paper-step-{{ $accountOpeningRequest->id }}',
                    holds(show) { return Object.entries(show).every(([name, expected]) => name === 'any' ? expected.some((alternative) => this.holds(alternative)) : [].concat(expected).some((value) => [].concat(this.d[name] ?? []).includes(value))); },
                    picked(name, keys) { return [].concat(keys).some((key) => [].concat(this.d[name] ?? []).includes(key)); },
                    visible() { return this.steps.filter((step) => this.shownSections(step.key).length > 0); },
                    position() { return Math.max(0, this.visible().findIndex((step) => step.key === this.current)); },
                    // A section is open when its step is the current one (or every section is shown).
                    isOpen(sectionKey) { return this.showAll || this.stepOf[sectionKey] === this.current; },
                    // Go to a step, or to a section (an Edit link, an error, a remembered place): its step opens and the page scrolls to it.
                    go(key, focus = true) {
                        const list = this.visible();
                        const stepKey = this.stepOf[key] || key;
                        this.current = list.some((step) => step.key === stepKey) ? stepKey : (list[0] || {}).key;
                        const sectionKey = this.stepOf[key] === this.current ? key : this.shownSections(this.current)[0];
                        try { localStorage.setItem(this.storeKey, this.current); } catch (e) {}
                        this.markCompact();
                        history.replaceState(null, '', '#' + (sectionKey || this.current));
                        if (focus || sectionKey !== this.shownSections(this.current)[0]) { this.$nextTick(() => { const el = document.getElementById('step-' + sectionKey); if (el) { el.scrollIntoView({ block: 'start', behavior: 'smooth' }); if (focus) { el.focus({ preventScroll: true }); } } }); }
                    },
                    // A section showing a single short question (Currency, Nature, Zakat …) takes half the row, so two sit side by side.
                    markCompact() {
                        // After the frame in which x-show has opened the step's sections, so what is on screen can be measured.
                        this.$nextTick(() => requestAnimationFrame(() => this.$root.querySelectorAll('.paper-section').forEach((section) => {
                            const shown = [...section.querySelectorAll('[data-field]')].filter((field) => field.getClientRects().length > 0);
                            const wide = shown.some((field) => field.classList.contains('md:col-span-full'))
                                || [...section.querySelectorAll('fieldset')].some((group) => group.getClientRects().length > 0);
                            section.toggleAttribute('data-compact', shown.length === 1 && ! wide);
                        })));
                    },
                    // Previous / Next: with unsaved changes the form is saved first and reopens on the step asked for.
                    step(delta) {
                        const next = this.visible()[this.position() + delta];
                        if (! next) { return; }
                        if (this.$root.hasAttribute('data-dirty')) {
                            try { localStorage.setItem(this.storeKey, next.key); } catch (e) {}
                            this.$refs.stay.click();
                            return;
                        }
                        this.go(next.key);
                    },
                    // Same as Applicant 1: what a joint applicant usually shares. The copied boxes count as edits (unsaved mark).
                    copyApplicant() {
                        const pairs = { a1_nationality: 'a2_nationality', a1_country_of_residence: 'a2_country_of_residence', preferred_language_1: 'preferred_language_2' };
                        Object.entries(pairs).forEach(([from, to]) => { if (! this.blank(this.d[from])) { this.d[to] = this.d[from]; } });
                        this.$nextTick(() => Object.values(pairs).forEach((to) => this.$root.querySelector('[name=&quot;data[' + to + ']&quot;]')?.dispatchEvent(new Event('change', { bubbles: true }))));
                    },
                    hasError(stepKey) { return ((this.steps.find((step) => step.key === stepKey) || {}).sections || []).some((key) => !! this.$root.querySelector('[data-section=&quot;' + key + '&quot;] [data-invalid]')); },
                    init() {
                        const bad = this.$root.querySelector('[data-section] [data-invalid]');
                        let saved = null;
                        try { saved = localStorage.getItem(this.storeKey); } catch (e) {}
                        this.go(bad ? bad.closest('[data-section]').dataset.section : (location.hash.slice(1) || saved), false);
                        this.prune();
                        this.$watch('showAll', () => this.markCompact());
                        this.$watch('d', () => this.markCompact());
                        // Another identification type means another number format: the old number is cleared.
                        for (const [name, answer] of Object.entries(@js((object) $followers))) { this.$watch('d.' + answer, () => { this.d[name] = ''; }); }
                        this.$watch('d', () => { this.prune(); if (! this.visible().some((step) => step.key === this.current)) { this.go(this.current, false); } });
                    },
                    // Browser checks (CNIC, phone …) only on boxes that apply: a stale value in a hidden box is not sent anyway.
                    check(event) {
                        const bad = [...this.$el.elements].find((el) => {
                            if (el.disabled || el.type === 'hidden' || el.checkValidity()) { return false; }
                            const field = el.closest('[data-field]');
                            const section = el.closest('[data-section]');
                            const applies = (node) => ! node || node.dataset.applies !== 'no';
                            return section && this.holds(this.sectionShows[section.dataset.section] || {}) && applies(field) && (! field || field.style.display !== 'none');
                        });
                        if (bad) {
                            event.preventDefault();
                            this.go(bad.closest('[data-section]').dataset.section, false);
                            this.$nextTick(() => { bad.focus(); bad.reportValidity(); });
                        }
                    },
                }" @submit="check($event)" @paper-upload.window="noteUpload($event.detail)" @paper-go.window="showAll = false; go($event.detail)">
                @csrf
                @method('PUT')

                <div>
                    {{-- Steps in a row above the form, like the new form's step tabs: the form keeps the full width. --}}
                    <nav aria-label="Form sections" class="mb-4 px-4 sm:px-0">
                        <div class="mb-2 flex items-center justify-between text-xs text-gray-600">
                            <span x-show="! showAll">Step <b x-text="position() + 1"></b> of <b x-text="visible().length"></b></span>
                            <button type="button" class="ms-auto font-semibold text-blue-900 underline" @click="showAll = ! showAll" x-text="showAll ? 'One section at a time' : 'Show all sections'" data-paper-show-all></button>
                        </div>
                        <ol class="flex gap-2 overflow-x-auto pb-1 lg:grid lg:grid-cols-6 lg:overflow-visible lg:pb-0" data-paper-steps>
                            <template x-for="(step, i) in visible()" :key="step.key">
                                <li class="flex w-48 shrink-0 lg:w-auto">
                                    <button type="button" @click="showAll = false; go(step.key)"
                                        class="flex w-full items-center gap-2.5 rounded-lg border px-3 py-2 text-left text-xs transition"
                                        :class="current === step.key && ! showAll ? 'border-blue-950 bg-blue-950 text-white shadow-sm' : 'border-gray-200 bg-white text-gray-800 hover:border-gray-400'"
                                        :aria-current="current === step.key ? 'step' : null" :data-paper-step="step.key">
                                        <span class="inline-flex size-7 shrink-0 items-center justify-center rounded-full text-xs font-bold"
                                            :class="hasError(step.key) ? 'bg-red-600 text-white' : (current === step.key && ! showAll ? 'bg-white text-blue-950' : (hasRequired(step.key) && left(step.key) === 0 ? 'bg-green-700 text-white' : 'border border-gray-300 bg-white text-gray-700'))"
                                            x-text="i + 1"></span>
                                        <span class="min-w-0 flex-1">
                                            <span class="block font-semibold leading-tight" x-text="step.title"></span>
                                            <span class="mt-0.5 flex flex-wrap items-center gap-x-1.5 gap-y-0.5">
                                                <span class="text-[10px] opacity-75" x-text="(step.numbers.includes('–') ? 'Sections ' : 'Section ') + step.numbers"></span>
                                                {{-- Mandatory boxes still empty in the step's sections, or a tick once they are all filled. --}}
                                                <template x-if="hasRequired(step.key)">
                                                    <span class="rounded-full px-1.5 text-[10px] font-bold" data-paper-left
                                                        :class="left(step.key) === 0 ? 'bg-green-100 text-green-800' : 'bg-amber-100 text-amber-900'"
                                                        :title="left(step.key) === 0 ? 'All mandatory boxes filled' : left(step.key) + ' mandatory left'"
                                                        x-text="left(step.key) === 0 ? '✓' : left(step.key) + ' left'"></span>
                                                </template>
                                                {{-- Section 19: how many of the ticked documents have their file uploaded. --}}
                                                <template x-if="step.key === 'documents' && documentCount().ticked > 0">
                                                    <span class="rounded-full px-1.5 text-[10px] font-bold" data-paper-documents-count
                                                        :class="documentCount().done === documentCount().ticked ? 'bg-green-100 text-green-800' : 'bg-amber-100 text-amber-900'"
                                                        x-text="documentCount().done + ' of ' + documentCount().ticked + ' uploaded'"></span>
                                                </template>
                                            </span>
                                        </span>
                                        <span x-show="hasError(step.key)" class="sr-only">(has errors)</span>
                                    </button>
                                </li>
                            </template>
                        </ol>
                    </nav>

                    <div>
                        {{-- Sections with a single short question (Currency, Nature, Zakat …) sit two to a row. --}}
                        <div class="overflow-hidden bg-white p-4 shadow-xl dark:bg-gray-800 sm:rounded-t-lg sm:p-6 md:grid md:grid-cols-2 md:gap-x-8">
                            @foreach ($sections as $section)
                                {{-- A wrapper carries the x-show: Blade does not compile @js inside a component tag. --}}
                                <div data-section="{{ $section['key'] }}" x-show="holds(@js($section['show'] ?? [])) && isOpen(@js($section['key']))" x-cloak
                                    id="step-{{ $section['key'] }}" tabindex="-1" class="paper-section scroll-mt-4 outline-none">
                                    @if (isset($help[$section['key']]))
                                        <div class="float-right ms-2" x-data="{ open: false }">
                                            <button type="button" class="inline-flex size-5 cursor-pointer items-center justify-center rounded-full bg-gray-100 text-[11px] font-semibold text-gray-500 hover:bg-gray-200 hover:text-gray-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-green-600"
                                                @click="open = true; $nextTick(() => $refs.dialog.showModal())" aria-label="Help: {{ $section['title'] }}" title="Help: {{ $section['title'] }}" data-section-help="{{ $section['key'] }}">i</button>
                                            <dialog x-ref="dialog" class="paper-dialog" @close="open = false" aria-labelledby="help-{{ $section['key'] }}">
                                                <div class="flex items-start justify-between gap-4 border-b border-gray-200 bg-gray-50 px-6 py-4">
                                                    <div>
                                                        <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">Section help</p>
                                                        <h4 id="help-{{ $section['key'] }}" class="mt-1 text-base font-bold text-gray-900">{{ $section['number'] }}. {{ $section['title'] }}</h4>
                                                    </div>
                                                    <button type="button" class="rounded-md p-1 text-gray-500 hover:bg-gray-200 hover:text-gray-900" @click="$refs.dialog.close()" aria-label="Close">✕</button>
                                                </div>
                                                <p class="px-6 py-5 text-sm leading-7 text-gray-800">{{ $help[$section['key']] }}</p>
                                                <div class="flex justify-end border-t border-gray-200 px-6 py-4">
                                                    <button type="button" class="inline-flex items-center rounded-md bg-blue-950 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white hover:bg-green-800" @click="$refs.dialog.close()">Got it</button>
                                                </div>
                                            </dialog>
                                        </div>
                                    @endif
                                    <x-aof-section :title="$section['number'].'. '.$section['title']" :subtitle="$section['subtitle'] ?? null">
                                        @if ($section['key'] === 'documents')
                                            {{-- Every checklist follows the nature of account: say so rather than show an empty section (issue #300). --}}
                                            <div x-show="! hasDocuments()" x-cloak class="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-md border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900" data-documents-empty>
                                                <p>Choose the <b>Nature of Account</b> in section 3 first. The documents to collect, and their uploads, depend on it.</p>
                                                <button type="button" @click="showAll = false; go('nature')" class="rounded-md bg-blue-950 px-3 py-1.5 text-xs font-semibold uppercase tracking-wide text-white hover:bg-green-800">Go to section 3</button>
                                            </div>
                                        @endif
                                        <div class="paper-fields grid grid-cols-1 gap-x-6 gap-y-5 md:grid-cols-2 lg:grid-cols-3">
                                            @foreach (\App\Support\PaperForm\PaperFormLayout::groups($section) as $layoutGroup)
                                                @if ($layoutGroup['legend'] !== null)
                                                    {{-- Boxes that belong together (Applicant 1, Mailing Address …) in one frame, in the paper's order. --}}
                                                    <fieldset class="paper-group md:col-span-full" data-group="{{ \Illuminate\Support\Str::slug($layoutGroup['legend']) }}"
                                                        @if ($layoutGroup['show'] !== []) x-show="holds(@js($layoutGroup['show']))" x-cloak @endif>
                                                        <legend class="paper-legend">{{ $layoutGroup['legend'] }}@if ($layoutGroup['required']) <span class="text-red-600">*</span>@endif</legend>
                                                        <div class="grid grid-cols-1 gap-x-6 gap-y-5 md:grid-cols-2 lg:grid-cols-3">
                                                            @if ($layoutGroup['legend'] === 'Applicant 2')
                                                                <div class="-mt-1 flex justify-end md:col-span-full">
                                                                    <button type="button" @click="copyApplicant()" data-copy-applicant
                                                                        class="rounded-md border border-gray-300 bg-white px-3 py-1.5 text-xs font-semibold text-blue-950 hover:bg-blue-50"
                                                                        title="Copy the nationality, country of residence and preferred language of Applicant 1">Same as Applicant 1</button>
                                                                </div>
                                                            @endif
                                                            @foreach ($layoutGroup['items'] as $item)
                                                                @include('account-openings.paper._field', ['field' => $item['field'], 'values' => $values, 'label' => $item['label'], 'number' => $item['number']])
                                                            @endforeach
                                                        </div>
                                                    </fieldset>
                                                @else
                                                    @foreach ($layoutGroup['items'] as $item)
                                                        @include('account-openings.paper._field', ['field' => $item['field'], 'values' => $values, 'label' => $item['label'], 'number' => $item['number']])
                                                    @endforeach
                                                @endif
                                            @endforeach
                                        </div>
                                    </x-aof-section>
                                </div>
                            @endforeach

                            @include('account-openings.paper._upload_forms')
                        </div>

                        {{-- Joined to the bottom of the form card, and kept on screen while the section scrolls. --}}
                        <div class="sticky bottom-0 z-10 flex flex-wrap items-center justify-between gap-3 border-t border-gray-200 bg-white/95 px-4 py-3 shadow-[0_-4px_12px_-6px_rgba(15,23,42,0.15)] backdrop-blur sm:rounded-b-lg sm:px-6 dark:bg-gray-800/95"
                            data-paper-save-bar>
                            <p class="hidden text-xs text-gray-500 sm:block" title="Mandatory boxes must be filled before the form can be submitted for approval."><span class="font-bold text-red-600">*</span> required to submit for approval</p>
                            <div class="flex w-full flex-wrap items-center justify-between gap-2 sm:w-auto sm:justify-end">
                                <button type="button" x-show="! showAll" :disabled="position() === 0" @click="step(-1)" data-paper-prev
                                    class="inline-flex items-center rounded-md border border-gray-300 bg-white px-4 py-2 text-xs font-semibold uppercase tracking-widest text-gray-800 hover:bg-gray-50 disabled:opacity-40">← Previous</button>
                                <button type="submit" name="save_and_stay" value="1" x-ref="stay" hidden data-paper-save-stay></button>
                                <button type="submit" x-ref="save" data-paper-save title="Save (Ctrl+S saves and stays here)"
                                    class="inline-flex items-center rounded-md border border-transparent bg-blue-950 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white transition duration-150 ease-in-out hover:bg-green-800">Save</button>
                                <button type="button" x-show="! showAll" :disabled="position() >= visible().length - 1" @click="step(1)" data-paper-next
                                    class="inline-flex items-center rounded-md border border-blue-950 bg-white px-4 py-2 text-xs font-semibold uppercase tracking-widest text-blue-950 hover:bg-blue-50 disabled:opacity-40">Next →</button>
                            </div>
                        </div>
                    </div>
                </div>
                {{-- The help of the one box whose "?" was pressed: its own note and rules only. --}}
                <dialog x-ref="fieldHelp" class="paper-dialog" @close="helpName = null" aria-labelledby="field-help-title" data-field-help-window>
                    <div class="flex items-start justify-between gap-4 border-b border-gray-200 bg-gray-50 px-6 py-4">
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">Field help</p>
                            <h4 id="field-help-title" class="mt-1 text-base font-bold text-gray-900" x-text="help().title"></h4>
                        </div>
                        <button type="button" class="rounded-md p-1 text-gray-500 hover:bg-gray-200 hover:text-gray-900" @click="$refs.fieldHelp.close()" aria-label="Close">✕</button>
                    </div>
                    <div class="space-y-5 px-6 py-5">
                        <section x-show="help().note">
                            <h5 class="text-xs font-semibold uppercase tracking-wider text-blue-900">What to write</h5>
                            <p class="mt-2 text-sm leading-7 text-gray-800" x-text="help().note" data-field-help-note></p>
                        </section>
                        <section>
                            <h5 class="text-xs font-semibold uppercase tracking-wider text-blue-900">Rules</h5>
                            <ul class="mt-2 space-y-2 text-sm leading-6 text-gray-700" data-field-help-rules>
                                <template x-for="rule in help().rules" :key="rule">
                                    <li class="flex gap-2"><span class="mt-2 h-1.5 w-1.5 shrink-0 rounded-full bg-blue-900" aria-hidden="true"></span><span x-text="rule"></span></li>
                                </template>
                            </ul>
                        </section>
                    </div>
                    <div class="flex justify-end border-t border-gray-200 px-6 py-4">
                        <button type="button" class="inline-flex items-center rounded-md bg-blue-950 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white hover:bg-green-800" @click="$refs.fieldHelp.close()">Got it</button>
                    </div>
                </dialog>
            </form>

            <style>
                .paper-num { display: inline-flex; min-width: 1.5rem; height: 1.5rem; align-items: center; justify-content: center; border-radius: 9999px; background: #e0e7ff; color: #1e3a8a; font-size: 11px; font-weight: 700; flex-shrink: 0; }
                .paper-help-btn { display: inline-flex; width: 1.1rem; height: 1.1rem; flex-shrink: 0; align-items: center; justify-content: center; border-radius: 9999px; color: #6b7280; font-size: 11px; font-weight: 600; background: #f3f4f6; cursor: pointer; }
                .paper-help-btn:hover { background: #e5e7eb; color: #374151; }
                .paper-help-btn:focus-visible { background: #e5e7eb; color: #374151; outline: 2px solid #16a34a; outline-offset: 1px; }
                /* The "?" of a box appears while the box is pointed at or in use (always on touch screens). */
                @media (hover: hover) {
                    #paper-form [data-field] .paper-help-btn { opacity: 0; transition: opacity .15s; }
                    #paper-form [data-field]:hover .paper-help-btn, #paper-form [data-field]:focus-within .paper-help-btn { opacity: 1; }
                }
                /* What to write and the format of a box: while it is in use, or once its value is wrong. */
                #paper-form .paper-focus-note, #paper-form .paper-format-hint { display: none; }
                #paper-form [data-field]:focus-within > .paper-focus-note,
                #paper-form [data-field]:focus-within .paper-format-hint,
                #paper-form [data-field][data-invalid] .paper-format-hint,
                #paper-form [data-field]:has(:user-invalid) .paper-format-hint { display: block; }
                .paper-group { border: 1px solid #e5e7eb; border-radius: 0.6rem; padding: 0.75rem 1rem 1rem; background: #fafafa; }
                /* The drop-downs of this form look like its other boxes: white, the same border, corners and height. */
                #paper-form .select2-container .select2-selection { background: #fff; border-color: #d1d5db; border-radius: .375rem; min-height: 2.625rem; box-shadow: 0 1px 2px rgba(0, 0, 0, .05); }
                #paper-form .select2-container .select2-selection__placeholder { color: #6b7280; }
                .paper-dialog { width: min(94vw, 34rem); max-height: 85vh; border-radius: 0.75rem; padding: 0; box-shadow: 0 20px 45px rgba(15, 23, 42, .25); }
                .paper-dialog::backdrop { background: rgba(15, 23, 42, .45); }
                /* A line and some air between the sections shown together on a step. */
                .paper-section:not([style*="display: none"]) ~ .paper-section:not([style*="display: none"]) { margin-top: 1.75rem; padding-top: 1.5rem; border-top: 1px solid #e5e7eb; }
                .paper-section > section { margin-bottom: 0; padding-bottom: 0; border-bottom: 0; }
                @media (min-width: 768px) {
                    #paper-form .paper-section { grid-column: 1 / -1; }
                    #paper-form .paper-section[data-compact] { grid-column: auto; }
                    #paper-form .paper-section[data-compact] .paper-fields { grid-template-columns: minmax(0, 1fr); }
                }
                /* A multi-select (Products of interest) as tall as the other boxes, in the same type. */
                #paper-form .select2-container .select2-selection--multiple { display: flex; align-items: center; min-height: 2.625rem; padding: .25rem .5rem; }
                #paper-form .select2-selection--multiple .select2-selection__rendered { display: flex; flex-wrap: wrap; gap: .25rem; margin: 0; padding: 0; }
                #paper-form .select2-selection--multiple .select2-selection__rendered { flex: 0 1 auto; }
                #paper-form .select2-selection--multiple .select2-selection__rendered:empty { display: none; }
                #paper-form .select2-selection--multiple .select2-search--inline { flex: 1 1 8rem; }
                #paper-form .select2-selection--multiple .select2-search--inline .select2-search__field { width: 100% !important; margin: 0; padding-left: .25rem; height: 1.75rem; font-family: inherit; font-size: 1rem; line-height: 1.75rem; text-align: left; }
                #paper-form .select2-selection--multiple .select2-search__field::placeholder { color: #6b7280; }
                /* A file box: choosing or dropping a file uploads it at once. */
                .paper-drop { position: relative; display: inline-flex; align-items: center; gap: .5rem; border: 1.5px dashed #cbd5e1; border-radius: .5rem; padding: .4rem .75rem; background: #f8fafc; color: #334155; font-size: .75rem; font-weight: 600; cursor: pointer; transition: border-color .15s, background .15s; }
                .paper-drop:hover, .paper-drop.is-over, .paper-drop:focus-within { border-color: #166534; background: #f0fdf4; color: #14532d; }
                .paper-drop.is-busy { opacity: .6; cursor: progress; }
                .paper-legend { padding: 0 0.4rem; font-size: 0.85rem; font-weight: 700; color: #14532d; text-transform: uppercase; letter-spacing: .03em; }
            </style>

            @include('account-openings.partials.input-masks')

            {{-- Dates typed and shown as dd-mm-yyyy; the form still sends yyyy-mm-dd. --}}
            @include('account-openings.partials.date-inputs')
            @include('account-openings.partials.form-helpers')
            <script>
                (() => {
                    const start = () => {
                        const form = document.getElementById('paper-form');
                        window.aofDateInputs(form);
                        const save = form.querySelector('[data-paper-save]');
                        window.aofFormHelpers(form, { mark: save, dirty: @js($errors->any()), save: () => form.querySelector('[data-paper-save-stay]').click() });
                    };
                    document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', start) : start();
                })();
            </script>

        </div>
    </div>
</x-app-layout>
