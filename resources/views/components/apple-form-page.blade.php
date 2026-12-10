{{--
    Add / edit page for the small User module records (division managers, designations) in the same
    Apple style as the user form: breadcrumb header, one numbered card with the fields, a frosted
    sticky action bar and a review dialog before saving. Fields that should appear in the review
    carry data-review="Label".

    <x-apple-form-page title="Add Manager" :crumbs="['User module' => route('user.module'), 'Division managers' => route('managers.index'), 'Add' => null]"
        :back="route('managers.index')" backLabel="Back to Managers" :action="route('managers.store')"
        cardTitle="Division manager" confirmTitle="Assign this manager?" confirmButton="Assign">
        ...uf-field inputs...
    </x-apple-form-page>
--}}
@props([
    'title',
    'crumbs' => [],
    'subtitle' => null,
    'back',
    'backLabel' => 'Back',
    'action',
    'method' => 'POST',
    'cardTitle' => 'Details',
    'cardSubtitle' => null,
    'confirmTitle' => 'Save changes?',
    'confirmButton' => 'Save',
    'confirmNote' => null,
])

@php($formId = 'apple-form-'.\Illuminate\Support\Str::random(6))

<x-app-layout>
    <x-slot name="header">
        <div class="ak-head">
            <div>
                @if ($crumbs)
                    <nav class="ak-crumbs" aria-label="Breadcrumb">
                        @foreach ($crumbs as $label => $url)
                            @if ($url)<a href="{{ $url }}">{{ $label }}</a>@else<span>{{ $label }}</span>@endif
                            @unless ($loop->last)<span aria-hidden="true">›</span>@endunless
                        @endforeach
                    </nav>
                @endif
                <h1 class="ak-title">{{ $title }}</h1>
                @if ($subtitle)<p class="ak-sub">{{ $subtitle }}</p>@endif
            </div>
            <div class="ak-head-actions">
                {{ $actions ?? '' }}
                <a href="{{ $back }}" class="ak-btn ak-btn-outline"><span aria-hidden="true">←</span> {{ $backLabel }}</a>
            </div>
        </div>
    </x-slot>

    @include('settings.partials.ui-style')
    @include('settings.partials.apple-ui')

    <div class="ak-page apple-ui">
        <x-status-message />
        @if ($errors->any())
            <div class="ak-alert ak-alert-error" role="alert">
                <b>Please correct the following before saving:</b>
                <ul>
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="POST" action="{{ $action }}" id="{{ $formId }}" novalidate x-data="appleForm('{{ $formId }}')" @submit.prevent="openReview()">
            @csrf
            @if (strtoupper($method) !== 'POST')
                @method($method)
            @endif

            <section class="uf-card">
                <header class="uf-card-head">
                    <div>
                        <h2 class="uf-card-title"><span class="uf-step">1</span> {{ $cardTitle }}</h2>
                        @if ($cardSubtitle)<p class="uf-card-sub">{{ $cardSubtitle }}</p>@endif
                    </div>
                </header>
                <div class="uf-body">
                    <div class="uf-fields">
                        {{ $slot }}
                    </div>
                </div>
            </section>

            <div class="uf-actions" style="margin-top:20px">
                <p>Fields marked <span class="uf-req">*</span> are required. You will review the details before they are saved.</p>
                <div>
                    <a href="{{ $back }}" class="ak-btn ak-btn-outline">Cancel</a>
                    <button type="submit" class="ak-btn ak-btn-primary">Review &amp; save</button>
                </div>
            </div>

            <div class="uf-modal" x-show="review" x-cloak style="display:none" @keydown.escape.window="review = false" role="dialog" aria-modal="true" aria-labelledby="{{ $formId }}-title">
                <div class="uf-modal-bg" x-show="review" x-transition.opacity @click="review = false"></div>
                <div class="uf-modal-box" x-show="review" x-transition>
                    <div class="uf-modal-body">
                        <span class="uf-modal-icon {{ $confirmNote ? 'ak-tone-amber' : 'ak-tone-green' }}" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" /></svg>
                        </span>
                        <div style="flex:1; min-width:0">
                            <h3 id="{{ $formId }}-title">{{ $confirmTitle }}</h3>
                            <div class="uf-review">
                                <dl>
                                    <template x-for="row in rows" :key="row.label">
                                        <div class="uf-wide"><dt x-text="row.label"></dt><dd x-text="row.value || '—'"></dd></div>
                                    </template>
                                </dl>
                            </div>
                            @if ($confirmNote)
                                <ul class="uf-warn"><li>⚠ {{ $confirmNote }}</li></ul>
                            @endif
                        </div>
                    </div>
                    <div class="uf-modal-foot">
                        <button type="button" class="ak-btn ak-btn-outline" @click="review = false">Back to form</button>
                        <button type="button" class="ak-btn ak-btn-success" @click="confirmSave()" :disabled="saving">
                            <span x-show="!saving">{{ $confirmButton }}</span><span x-show="saving" x-cloak>Saving…</span>
                        </button>
                    </div>
                </div>
            </div>
        </form>
    </div>

    @once
        @push('modals')
            <script>
                function appleForm(formId) {
                    return {
                        review: false,
                        saving: false,
                        rows: [],
                        collect() {
                            this.rows = [...document.getElementById(formId).querySelectorAll('[data-review]')].map((el) => {
                                let value = '';
                                if (el.tagName === 'SELECT') {
                                    value = el.value ? el.options[el.selectedIndex].text.trim() : '';
                                } else if (el.type === 'checkbox') {
                                    value = el.checked ? 'Yes' : 'No';
                                } else {
                                    value = (el.value || '').trim();
                                }
                                return { label: el.dataset.review, value };
                            });
                        },
                        openReview() {
                            if (!document.getElementById(formId).reportValidity()) return;
                            this.collect();
                            this.saving = false;
                            this.review = true;
                        },
                        confirmSave() {
                            if (this.saving) return;
                            this.saving = true;
                            document.getElementById(formId).submit();
                        },
                    };
                }
            </script>
        @endpush
    @endonce
</x-app-layout>
