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
    $stepList = collect($sections)->map(fn (array $section): array => ['key' => $section['key'], 'number' => $section['number'], 'title' => $section['title'], 'show' => (object) ($section['show'] ?? [])])->values()->all();
    $help = \App\Support\PaperForm\PaperFormHelp::SECTIONS;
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
                    sections: @js($stepList),
                    current: null,
                    showAll: false,
                    storeKey: 'aof-paper-step-{{ $accountOpeningRequest->id }}',
                    holds(show) { return Object.entries(show).every(([name, expected]) => name === 'any' ? expected.some((alternative) => this.holds(alternative)) : [].concat(expected).some((value) => [].concat(this.d[name] ?? []).includes(value))); },
                    picked(name, keys) { return [].concat(keys).some((key) => [].concat(this.d[name] ?? []).includes(key)); },
                    visible() { return this.sections.filter((section) => this.holds(section.show)); },
                    position() { return Math.max(0, this.visible().findIndex((section) => section.key === this.current)); },
                    isOpen(key) { return this.showAll || this.current === key; },
                    go(key, focus = true) {
                        const list = this.visible();
                        this.current = list.some((section) => section.key === key) ? key : (list[0] || {}).key;
                        try { localStorage.setItem(this.storeKey, this.current); } catch (e) {}
                        history.replaceState(null, '', '#' + this.current);
                        if (focus) { this.$nextTick(() => { const el = document.getElementById('step-' + this.current); if (el) { el.scrollIntoView({ block: 'start', behavior: 'smooth' }); el.focus({ preventScroll: true }); } }); }
                    },
                    step(delta) { const list = this.visible(); const next = list[this.position() + delta]; if (next) { this.go(next.key); } },
                    hasError(key) { return !! this.$root.querySelector('[data-section=&quot;' + key + '&quot;] [data-invalid]'); },
                    init() {
                        const bad = this.$root.querySelector('[data-section] [data-invalid]');
                        let saved = null;
                        try { saved = localStorage.getItem(this.storeKey); } catch (e) {}
                        this.go(bad ? bad.closest('[data-section]').dataset.section : (location.hash.slice(1) || saved), false);
                        this.$watch('d', () => { if (! this.visible().some((section) => section.key === this.current)) { this.go(this.current, false); } });
                    },
                    // Browser checks (CNIC, phone …) only on boxes that apply: a stale value in a hidden box is not sent anyway.
                    check(event) {
                        const bad = [...this.$el.elements].find((el) => {
                            if (el.disabled || el.type === 'hidden' || el.checkValidity()) { return false; }
                            const field = el.closest('[data-field]');
                            const section = el.closest('[data-section]');
                            const applies = (node) => ! node || node.dataset.applies !== 'no';
                            return section && this.visible().some((s) => s.key === section.dataset.section) && applies(field) && (! field || field.style.display !== 'none');
                        });
                        if (bad) {
                            event.preventDefault();
                            this.go(bad.closest('[data-section]').dataset.section, false);
                            this.$nextTick(() => { bad.focus(); bad.reportValidity(); });
                        }
                    },
                }" @submit="check($event)" @input.capture="window.aofMask && window.aofMask($event.target)">
                @csrf
                @method('PUT')

                <div class="lg:grid lg:grid-cols-[16rem_1fr] lg:gap-6">
                    {{-- Steps: a strip on phones, a list on wide screens --}}
                    <nav aria-label="Form sections" class="mb-4 px-4 sm:px-0 lg:mb-0">
                        <div class="lg:sticky lg:top-4">
                            <div class="mb-2 flex items-center justify-between text-xs text-gray-600">
                                <span x-show="! showAll">Step <b x-text="position() + 1"></b> of <b x-text="visible().length"></b></span>
                                <button type="button" class="font-semibold text-blue-900 underline" @click="showAll = ! showAll" x-text="showAll ? 'One section at a time' : 'Show all sections'" data-paper-show-all></button>
                            </div>
                            <ol class="flex gap-2 overflow-x-auto pb-2 lg:block lg:space-y-1 lg:overflow-visible lg:rounded-lg lg:bg-white lg:p-2 lg:shadow" data-paper-steps>
                                <template x-for="(section, i) in visible()" :key="section.key">
                                    <li class="shrink-0">
                                        <button type="button" @click="showAll = false; go(section.key)"
                                            class="flex w-full items-center gap-2 whitespace-nowrap rounded-md border px-3 py-2 text-left text-xs lg:whitespace-normal lg:border-0"
                                            :class="current === section.key && ! showAll ? 'border-blue-900 bg-blue-950 text-white' : 'border-gray-300 bg-white text-gray-800 hover:bg-gray-100'"
                                            :aria-current="current === section.key ? 'step' : null" :data-paper-step="section.key">
                                            <span class="inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-[11px] font-bold"
                                                :class="hasError(section.key) ? 'bg-red-600 text-white' : (current === section.key && ! showAll ? 'bg-white text-blue-950' : 'bg-gray-200 text-gray-800')" x-text="section.number"></span>
                                            <span x-text="section.title"></span>
                                            <span x-show="hasError(section.key)" class="sr-only">(has errors)</span>
                                        </button>
                                    </li>
                                </template>
                            </ol>
                        </div>
                    </nav>

                    <div>
                        <div class="overflow-hidden bg-white p-4 shadow-xl dark:bg-gray-800 sm:rounded-lg sm:p-6">
                            @foreach ($sections as $section)
                                {{-- A wrapper carries the x-show: Blade does not compile @js inside a component tag. --}}
                                <div data-section="{{ $section['key'] }}" x-show="holds(@js($section['show'] ?? [])) && isOpen(@js($section['key']))" x-cloak
                                    id="step-{{ $section['key'] }}" tabindex="-1" class="scroll-mt-4 outline-none">
                                    @if (isset($help[$section['key']]))
                                        <div class="float-right ms-2" x-data="{ open: false }">
                                            <button type="button" class="inline-flex h-7 w-7 items-center justify-center rounded-full border border-gray-300 text-sm font-bold text-blue-900 hover:bg-blue-50"
                                                @click="open = true; $nextTick(() => $refs.dialog.showModal())" aria-label="Help: {{ $section['title'] }}" data-section-help="{{ $section['key'] }}">?</button>
                                            <dialog x-ref="dialog" class="w-[min(92vw,32rem)] rounded-lg p-0 shadow-xl backdrop:bg-black/40" @close="open = false" aria-labelledby="help-{{ $section['key'] }}">
                                                <div class="flex items-start justify-between gap-3 border-b px-4 py-3">
                                                    <h4 id="help-{{ $section['key'] }}" class="font-bold">{{ $section['number'] }}. {{ $section['title'] }}</h4>
                                                    <button type="button" class="text-gray-500 hover:text-black" @click="$refs.dialog.close()" aria-label="Close">✕</button>
                                                </div>
                                                <p class="px-4 py-4 text-base leading-8" lang="ur" dir="rtl">{{ $help[$section['key']] }}</p>
                                            </dialog>
                                        </div>
                                    @endif
                                    <x-aof-section :title="$section['number'].'. '.$section['title']" :subtitle="$section['subtitle'] ?? null">
                                        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                                            @foreach ($section['fields'] as $field)
                                                @include('account-openings.paper._field', ['field' => $field, 'values' => $values])
                                            @endforeach
                                        </div>
                                    </x-aof-section>
                                </div>
                            @endforeach
                        </div>

                        <div class="sticky bottom-0 z-10 mt-4 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-gray-200 bg-white/95 px-4 py-3 shadow backdrop-blur">
                            <p class="hidden text-xs text-gray-600 sm:block">Fields marked <span class="font-bold text-red-600">*</span> are mandatory; they must be filled before the form can be submitted for approval.</p>
                            <div class="flex w-full items-center justify-between gap-2 sm:w-auto sm:justify-end">
                                <button type="button" x-show="! showAll" :disabled="position() === 0" @click="step(-1)" data-paper-prev
                                    class="inline-flex items-center rounded-md border border-gray-300 bg-white px-4 py-2 text-xs font-semibold uppercase tracking-widest text-gray-800 hover:bg-gray-50 disabled:opacity-40">← Previous</button>
                                <button type="submit"
                                    class="inline-flex items-center rounded-md border border-transparent bg-blue-950 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white transition duration-150 ease-in-out hover:bg-green-800">Save</button>
                                <button type="button" x-show="! showAll" :disabled="position() >= visible().length - 1" @click="step(1)" data-paper-next
                                    class="inline-flex items-center rounded-md border border-blue-950 bg-white px-4 py-2 text-xs font-semibold uppercase tracking-widest text-blue-950 hover:bg-blue-50 disabled:opacity-40">Next →</button>
                            </div>
                        </div>
                    </div>
                </div>
            </form>

            <script>
                // Typing masks for the old form: CNIC 12345-1234567-1, digits, phone, codes and names.
                window.aofMask = window.aofMask || function (el) {
                    const mask = el && el.dataset ? el.dataset.mask : null;
                    if (! mask || typeof el.value !== 'string') { return; }
                    const before = el.value;
                    let value = before;
                    if (mask === 'cnic') {
                        const digits = value.replace(/\D/g, '').slice(0, 13);
                        value = digits.length > 12 ? digits.slice(0, 5) + '-' + digits.slice(5, 12) + '-' + digits.slice(12) : (digits.length > 5 ? digits.slice(0, 5) + '-' + digits.slice(5) : digits);
                    } else if (mask === 'digits' || mask === 'postcode') {
                        value = value.replace(/\D/g, '');
                    } else if (mask === 'ntn') {
                        value = value.replace(/[^\d-]/g, '');
                    } else if (mask === 'phone') {
                        value = value.replace(/[^\d+ -]/g, '').replace(/(?!^)\+/g, '');
                    } else if (mask === 'code' || mask === 'passport') {
                        value = value.replace(mask === 'passport' ? /[^A-Za-z0-9]/g : /[^A-Za-z0-9\/-]/g, '').toUpperCase();
                    } else if (mask === 'name') {
                        value = value.replace(/[^\p{L}\p{M} .'-]/gu, '');
                    }
                    if (value !== before) {
                        const end = el.selectionEnd === before.length;
                        el.value = value;
                        if (end) { el.setSelectionRange(value.length, value.length); }
                    }
                };
            </script>

            @include('account-openings.paper._upload_forms')
        </div>
    </div>
</x-app-layout>
