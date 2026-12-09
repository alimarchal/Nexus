@props([
    'accountOpeningRequest',
    'step',
    'progress' => [],
    'title' => '',
    'enctype' => null,
])

@php
    $steps = \App\Http\Controllers\AccountOpeningController::STEPS;
    $stepKeys = array_keys($steps);
    $currentIndex = array_search($step, $stepKeys, true);
    $isLastStep = $currentIndex === count($stepKeys) - 1;
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <div>
                <h2 class="inline-block text-xl font-semibold leading-tight text-gray-800 dark:text-gray-200">
                    {{ $title ?: $steps[$step] }}
                </h2>
                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                    {{ $accountOpeningRequest->request_number }} &middot;
                    {{ $accountOpeningRequest->aof_form_type === \App\Models\AccountOpeningRequest::FORM_ENTITY
                        ? 'Government / Partnership / Company / NGO form'
                        : 'Individual / Joint / Sole Proprietor form' }}
                </p>
            </div>

            <div class="flex items-center space-x-2">
                <x-help.button :topic="'steps'" />
                <a href="{{ route('account-openings.show', $accountOpeningRequest) }}"
                    class="inline-flex items-center rounded-md border border-transparent bg-blue-950 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white transition duration-150 ease-in-out hover:bg-green-800">
                    Summary
                </a>
                <a href="{{ route('account-openings.index') }}"
                    class="inline-flex items-center rounded-md border border-transparent bg-blue-950 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white transition duration-150 ease-in-out hover:bg-green-800">
                    <svg class="size-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                    </svg>
                </a>
            </div>
        </div>
    </x-slot>

    <x-help.window :guide="'account-opening-new'" :topic="'steps'" />

    <div class="py-6">
        <div class="mx-auto max-w-7xl sm:px-6 lg:px-8">
            <x-status-message />
            @if ($errors->any())
                {{-- Each message is moved under its own field by the script below; one that has
                     no field on this step (or when JavaScript is off) stays listed here. --}}
                <div class="mb-4 rounded-md border border-red-300 bg-red-50 p-4 dark:border-red-800 dark:bg-red-900/20" role="alert" data-aof-errors>
                    <p class="font-medium text-red-700 dark:text-red-300">
                        Please correct the {{ count($errors->getMessages()) === 1 ? 'field' : count($errors->getMessages()).' fields' }} highlighted below.
                    </p>
                    <ul class="mt-2 list-inside list-disc text-sm text-red-600" data-aof-error-list>
                        @foreach ($errors->getMessages() as $key => $messages)
                            <li data-error-key="{{ $key }}">{{ $messages[0] }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @php
                $lockedSteps = \App\Support\AccountOpeningSteps::locked($progress);
            @endphp
            {{-- Wizard navigation: the printed form's own section order --}}
            <ol class="mb-4 grid grid-cols-2 gap-2 md:grid-cols-3 lg:grid-cols-6">
                @foreach ($steps as $key => $label)
                    @php
                        $done = $progress[$key]['complete'] ?? false;
                        $isCurrent = $key === $step;
                    @endphp
                    <li>
                        @if (isset($lockedSteps[$key]))
                            <span class="block cursor-not-allowed rounded-lg border border-gray-200 bg-gray-100 px-3 py-2 text-xs text-gray-500" aria-disabled="true"
                                data-step-locked="{{ $key }}" title="Complete “{{ $steps[$lockedSteps[$key]] }}” first">
                                <span class="block font-bold">Step {{ $loop->iteration }} &#128274;</span>
                                <span class="block leading-tight">{{ $label }}</span>
                            </span>
                        @else
                        <a href="{{ route('account-openings.steps.edit', [$accountOpeningRequest, $key]) }}"
                            class="block rounded-lg border px-3 py-2 text-xs transition
                                {{ $isCurrent
                                    ? 'border-green-800 bg-green-800 text-white'
                                    : ($done
                                        ? 'border-green-200 bg-green-50 text-green-900 hover:border-green-400'
                                        : 'border-gray-200 bg-white text-gray-600 hover:border-gray-400 dark:bg-gray-800 dark:text-gray-300') }}">
                            <span class="block font-bold">
                                Step {{ $loop->iteration }}
                                @if ($done && ! $isCurrent)
                                    &#10003;
                                @endif
                            </span>
                            <span class="block leading-tight">{{ $label }}</span>
                        </a>
                        @endif
                    </li>
                @endforeach
            </ol>

            <form method="POST" action="{{ route('account-openings.steps.update', [$accountOpeningRequest, $step]) }}" data-aof-step-form
                @if ($enctype) enctype="{{ $enctype }}" @endif>
                @csrf
                @method('PUT')

                <div class="overflow-hidden bg-white p-6 shadow-xl dark:bg-gray-800 sm:rounded-lg">
                    {{ $slot }}
                </div>

                <div class="mt-4 flex items-center justify-between">
                    <div>
                        @if ($currentIndex > 0)
                            <a href="{{ route('account-openings.steps.edit', [$accountOpeningRequest, $stepKeys[$currentIndex - 1]]) }}"
                                class="inline-flex items-center rounded-md border border-gray-300 bg-white px-4 py-2 text-xs font-semibold uppercase tracking-widest text-gray-700 hover:bg-gray-50">
                                Previous
                            </a>
                        @endif
                    </div>

                    <div class="flex space-x-3">
                        {{-- Opened from "Edit" on a returned form (issue #298): saving goes back to the form and its observations. --}}
                        <button type="submit" name="save_and_exit" value="1" data-save-and-exit
                            class="inline-flex items-center rounded-md border border-gray-300 bg-white px-4 py-2 text-xs font-semibold uppercase tracking-widest text-gray-700 hover:bg-gray-50">
                            {!! request('return') === 'form' ? 'Save &amp; back to the form' : 'Save &amp; Exit' !!}
                        </button>
                        <button type="submit"
                            class="inline-flex items-center rounded-md border border-transparent bg-blue-950 px-6 py-2 text-xs font-semibold uppercase tracking-widest text-white transition duration-150 ease-in-out hover:bg-green-800">
                            {{ $isLastStep ? 'Save & Finish' : 'Save & Continue' }}
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    @include('account-openings.partials.input-masks')

    @if ($errors->any())
        <script>
            // Show every validation message directly under its own field and highlight the field. Runs once Alpine has
            // applied x-show and Select2 has built its boxes, so hidden sections and Select2 containers are known.
            const placeAofErrors = () => {
                const box = document.querySelector('[data-aof-errors]');
                const form = document.querySelector('form[data-aof-step-form]');
                if (!box || !form) {
                    return;
                }

                const invalidClasses = ['border-red-500', 'ring-1', 'ring-red-500', 'focus:border-red-500', 'focus:ring-red-500'];
                // "next_of_kin.0.tehsil_district" -> "next_of_kin[0][tehsil_district]"
                const fieldName = (key) => key.split('.').map((part, index) => index === 0 ? part : '[' + part + ']').join('');
                const messageId = (key) => 'aof-error-' + key.replace(/[^A-Za-z0-9_-]/g, '-');
                // A Select2 <select> is visually hidden but its container is shown; anything else inside a hidden
                // (x-show) section has no box.
                const shown = (field) => field.getClientRects().length > 0 || (field.nextElementSibling?.classList.contains('select2') && field.nextElementSibling.getClientRects().length > 0);
                const describe = (field, id) => {
                    const ids = (field.getAttribute('aria-describedby') || '').split(' ').filter(Boolean);
                    if (!ids.includes(id)) {
                        field.setAttribute('aria-describedby', [...ids, id].join(' '));
                    }
                };
                let first = null;

                box.querySelectorAll('[data-error-key]').forEach((item) => {
                    const key = item.dataset.errorKey;
                    const name = fieldName(key);
                    const fields = [...form.querySelectorAll('[name="' + CSS.escape(name) + '"], [name="' + CSS.escape(name + '[]') + '"]')]
                        .filter((field) => field.type !== 'hidden');
                    // No field, or only in a hidden section: the message stays in the list at the top.
                    if (fields.length === 0 || !fields.some(shown)) {
                        return;
                    }

                    fields.forEach((field) => {
                        field.classList.add(...invalidClasses);
                        field.setAttribute('aria-invalid', 'true');
                    });
                    const field = fields[fields.length - 1];
                    first ??= fields.find(shown);

                    // The step may already print this error under the field (the input-error component).
                    const existing = form.querySelector('[data-error-for="' + CSS.escape(key) + '"]');
                    if (existing) {
                        existing.id ||= messageId(key);
                        fields.forEach((input) => describe(input, existing.id));
                    } else {
                        // Place the message after the field's own wrapper (input groups, labels), and after the
                        // Select2 box of a Select2 field, so the select and its container stay together.
                        let anchor = field;
                        while (anchor.parentElement && anchor.parentElement.matches('label, .flex, .relative') && anchor.parentElement !== form) {
                            anchor = anchor.parentElement;
                        }
                        if (anchor === field && field.nextElementSibling?.classList.contains('select2')) {
                            anchor = field.nextElementSibling;
                        }
                        const message = document.createElement('p');
                        message.className = 'mt-1 text-sm text-red-600';
                        message.id = messageId(key);
                        message.dataset.inlineError = key;
                        message.textContent = item.textContent;
                        anchor.after(message);
                        fields.forEach((input) => {
                            describe(input, message.id);
                            input.addEventListener('input', () => {
                                fields.forEach((other) => other.classList.remove(...invalidClasses));
                                message.remove();
                            }, { once: true });
                        });
                    }

                    item.remove();
                });

                const list = box.querySelector('[data-aof-error-list]');
                if (list && list.children.length === 0) {
                    list.remove();
                }

                // select2 hides the real <select>; outline its visible box instead.
                form.querySelectorAll('select[aria-invalid="true"]').forEach((select) => {
                    const selection = select.nextElementSibling?.querySelector('.select2-selection');
                    if (selection) {
                        selection.style.borderColor = '#ef4444';
                    }
                });

                if (first) {
                    const target = first.nextElementSibling?.classList.contains('select2') && first.getClientRects().length === 0 ? first.nextElementSibling : first;
                    target.scrollIntoView({ block: 'center' });
                    first.focus({ preventScroll: true });
                }
            };
            document.readyState === 'complete' ? placeAofErrors() : window.addEventListener('load', placeAofErrors);
        </script>
    @endif
</x-app-layout>
