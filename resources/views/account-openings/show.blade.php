@php
    $customer = $accountOpeningRequest->customer;
    $account = $accountOpeningRequest->account;
    $dueDiligence = $account?->dueDiligences->first();
    $steps = \App\Http\Controllers\AccountOpeningController::STEPS;
    $allComplete = collect($progress)->every(fn (array $row): bool => $row['complete']);
    $stepsLeft = collect($progress)->reject(fn (array $row): bool => $row['complete'])->count();
    $submitBlocked = $allComplete ? null : [
        'text' => 'Finish '.$stepsLeft.' more '.\Illuminate\Support\Str::plural('step', $stepsLeft).' to submit',
        'url' => route('account-openings.steps.edit', [$accountOpeningRequest, $nextStep]),
    ];
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="ak-head">
            <div>
                <nav class="ak-crumbs" aria-label="Breadcrumb">
                    <a href="{{ route('workspace.index') }}">Workspace</a><span aria-hidden="true">›</span>
                    <a href="{{ route('account-openings.index') }}">Account opening</a><span aria-hidden="true">›</span>
                    <span>{{ $accountOpeningRequest->request_number }}</span>
                </nav>
                <h1 class="ak-title">{{ $customer?->displayName() ?: 'New customer' }} <span class="ak-muted" style="font-size:16px; font-weight:600">{{ $accountOpeningRequest->request_number }}</span></h1>
                <p class="ak-sub">
                    {{ $accountOpeningRequest->aof_version }} &middot; <strong data-form-edition>{{ $accountOpeningRequest->editionLabel() }} form</strong> &middot; {{ $accountOpeningRequest->branch?->code }} {{ $accountOpeningRequest->branch?->name }}
                </p>
            </div>
            <div class="ak-head-actions">
                <x-help.button :topic="match($accountOpeningRequest->status) { 'draft' => 'steps', 'submitted', 'under_review' => 'verify', 'rejected' => 'returned', default => 'locked' }" />
                <a href="{{ route('account-openings.index') }}" class="ak-btn ak-btn-outline"><span aria-hidden="true">←</span> Back to list</a>
                <x-aof-print-button :request="$accountOpeningRequest" />
                {{-- A returned form is edited from the "Edit form" button next to the reason (issue #298): one way only. --}}
                @if (($canEdit ?? false) && ! ($accountOpeningRequest->rejection_reason || collect($observations ?? [])->whereIn('status', ['open', 'answered'])->isNotEmpty()))
                        <a href="{{ route('account-openings.steps.edit', [$accountOpeningRequest, $nextStep]) }}" class="ak-btn ak-btn-primary">
                            {{ $allComplete ? 'Review the form' : 'Continue: '.$steps[$nextStep] }}
                        </a>
                @endif
            </div>
        </div>
    </x-slot>

    <x-help.window :guide="'account-opening-new'" :topic="match($accountOpeningRequest->status) { 'draft' => 'steps', 'submitted', 'under_review' => 'verify', 'rejected' => 'returned', default => 'locked' }" />

    @include('settings.partials.ui-style')
    <style>
        /* One column: the form first, then the timeline across the full width below it. */
        .aof-grid { display: grid; gap: 20px; grid-template-columns: minmax(0, 1fr); }
        .aof-side { display: flex; flex-direction: column; gap: 16px; }
        .aof-steps { margin: 0; padding: 0; list-style: none; display: flex; flex-direction: column; }
        .aof-steps li { display: flex; gap: 12px; align-items: flex-start; padding: 10px 0; border-bottom: 1px solid #f1f5f9; }
        .aof-steps li:last-child { border-bottom: 0; }
        .aof-dot { flex: none; width: 28px; height: 28px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; font-size: 12px; font-weight: 700; border: 2px solid var(--ak-border); color: var(--ak-muted); background: #fff; }
        .aof-dot.is-done { background: var(--ak-green); border-color: var(--ak-green); color: #fff; }
        .aof-dot.is-current { border-color: var(--ak-navy); color: var(--ak-navy); box-shadow: 0 0 0 3px var(--ak-navy-tint); }
        .aof-dot.is-locked { background: var(--ak-slate-bg); }
        .aof-steps a, .aof-steps .aof-off { font-weight: 600; color: var(--ak-text); text-decoration: none; }
        .aof-steps a:hover { text-decoration: underline; }
        .aof-steps .aof-off { color: var(--ak-muted); cursor: not-allowed; }
        .aof-steps small { display: block; font-weight: 400; color: var(--ak-muted); font-size: 12px; }
        @media print { .aof-grid { display: block; } .aof-side { position: static; } }
    </style>

    <div class="ak-page">
        <x-status-message />

        @php
            $stepsDone = collect($progress)->filter(fn (array $row): bool => $row['complete'])->count();
            $lockedSteps = \App\Support\AccountOpeningSteps::locked($progress);
            $strictSteps = \App\Support\AccountOpeningSteps::strict();
            // An empty field is shown as a visible "Not given" badge, so a reviewer sees the gap instead of a dash.
            $orNotGiven = fn ($value) => filled($value) ? $value : new \Illuminate\Support\HtmlString('<span class="rounded bg-amber-50 px-1.5 py-0.5 text-xs font-semibold text-amber-800 ring-1 ring-amber-200" data-empty>Not given</span>');
        @endphp

        {{-- KPI cards --}}
        {{-- On a phone the summary cards are left out: the header already names the customer and the action bar comes first. --}}
        <section class="ak-kpis max-sm:!hidden" aria-label="Request summary">
            <div class="ak-kpi">
                <span class="ak-kpi-icon {{ $accountOpeningRequest->status === 'approved' ? 'ak-tone-green' : ($accountOpeningRequest->status === 'rejected' ? 'ak-tone-amber' : 'ak-tone-navy') }}" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" /></svg></span>
                <span class="ak-kpi-body">
                    <span class="ak-kpi-label">Submitted</span>
                    <span class="ak-kpi-value ak-kpi-value-sm" data-kpi-submitted>{{ $accountOpeningRequest->submitted_at?->format('d-m-Y') ?? 'Not yet' }}</span>
                    <span class="ak-kpi-hint">{{ $accountOpeningRequest->return_count > 0 ? 'Returned '.$accountOpeningRequest->return_count.' '.\Illuminate\Support\Str::plural('time', $accountOpeningRequest->return_count) : ($accountOpeningRequest->submitted_at ? 'at '.$accountOpeningRequest->submitted_at->format('H:i') : 'Draft with the inputter') }}</span>
                </span>
            </div>
            <div class="ak-kpi">
                <span class="ak-kpi-icon ak-tone-navy" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 12h16.5m-16.5 3.75h16.5M3.75 19.5h16.5M5.625 4.5h12.75a1.875 1.875 0 0 1 0 3.75H5.625a1.875 1.875 0 0 1 0-3.75Z" /></svg></span>
                <span class="ak-kpi-body">
                    <span class="ak-kpi-label">Steps complete</span>
                    <span class="ak-kpi-value">{{ $stepsDone }} / {{ count($progress) }}</span>
                    <span class="ak-kpi-hint">{{ ! $accountOpeningRequest->isEditable() ? 'Form locked' : ($allComplete ? 'Ready to submit' : 'Next: '.$steps[$nextStep]) }}</span>
                </span>
            </div>
            <div class="ak-kpi">
                <span class="ak-kpi-icon ak-tone-slate" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.5 20.12a7.5 7.5 0 0 1 15 0A17.93 17.93 0 0 1 12 21.75c-2.68 0-5.22-.58-7.5-1.63Z" /></svg></span>
                <span class="ak-kpi-body">
                    <span class="ak-kpi-label">Customer</span>
                    <span class="ak-kpi-value ak-kpi-value-sm">{{ $customer?->displayName() ?: 'Not captured yet' }}</span>
                    <span class="ak-kpi-hint">CIF {{ $customer?->cif_number ?? '—' }}</span>
                </span>
            </div>
            <div class="ak-kpi">
                <span class="ak-kpi-icon ak-tone-green" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 8.25h19.5M2.25 9h19.5m-16.5 5.25h6m-6 2.25h3m-3.75 3h15a2.25 2.25 0 0 0 2.25-2.25V6.75A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25v10.5A2.25 2.25 0 0 0 4.5 19.5Z" /></svg></span>
                <span class="ak-kpi-body">
                    <span class="ak-kpi-label">Account</span>
                    <span class="ak-kpi-value ak-kpi-value-sm">{{ $account?->account_number ?? 'Not created yet' }}</span>
                    <span class="ak-kpi-hint">{{ $account?->product?->name ?? 'Created in step 4' }}</span>
                </span>
            </div>
        </section>

        <div class="aof-grid">
            <div class="space-y-4">
                @include('account-openings.partials.workflow')

                {{-- Step-wise progress: open while the inputter fills the form, folded once it is submitted. --}}
                <details class="uf-card" aria-label="Steps" id="steps" data-no-comment @if ($accountOpeningRequest->isEditable()) open @endif>
                    <summary class="uf-card-head cursor-pointer">
                        <h2 class="uf-card-title">Step-wise progress <span class="ak-sub" style="margin:0 0 0 6px">{{ $stepsDone }} / {{ count($progress) }} complete</span></h2>
                        <span class="ak-sub" style="margin:0">{{ $strictSteps ? 'Each step opens after the one before it is complete.' : 'Steps can be filled in any order.' }}</span>
                    </summary>
                    <div style="padding: 6px 20px 12px">
                        <ol class="aof-steps">
                            @foreach ($steps as $key => $label)
                                @php
                                    $done = $progress[$key]['complete'];
                                    $isLockedStep = isset($lockedSteps[$key]);
                                    $isNext = $key === $nextStep && ! $allComplete;
                                    $canOpen = $accountOpeningRequest->isEditable() && ! $isLockedStep;
                                @endphp
                                <li data-step="{{ $key }}" data-state="{{ $done ? 'complete' : ($isLockedStep ? 'locked' : 'open') }}">
                                    <span class="aof-dot {{ $done ? 'is-done' : ($isNext ? 'is-current' : ($isLockedStep ? 'is-locked' : '')) }}" aria-hidden="true">{{ $done ? '✓' : ($isLockedStep ? '🔒' : $loop->iteration) }}</span>
                                    <div>
                                        @if ($canOpen)
                                            <a href="{{ route('account-openings.steps.edit', [$accountOpeningRequest, $key]) }}">{{ $loop->iteration }}. {{ $label }}</a>
                                        @else
                                            <span class="aof-off" @if ($isLockedStep) title="Complete “{{ $steps[$lockedSteps[$key]] }}” first" @endif>{{ $loop->iteration }}. {{ $label }}</span>
                                        @endif
                                        <small>
                                            @if ($done) Complete
                                            @elseif ($isLockedStep) Locked until “{{ $steps[$lockedSteps[$key]] }}” is complete
                                            @elseif ($isNext) Next step to fill in
                                            @else Not started @endif
                                        </small>
                                    </div>
                                </li>
                            @endforeach
                        </ol>
                    </div>
                </details>

            @include('account-openings.partials.observations')
            @include('account-openings.partials.core-banking')
            @include('account-openings.partials.review')

            {{-- Customer --}}
            <div class="overflow-hidden bg-white p-6 shadow-xl dark:bg-gray-800 sm:rounded-lg">
                <h3 class="mb-4 text-base font-bold text-green-800">Customer information (CIF)</h3>
                <dl class="grid grid-cols-1 gap-4 text-sm md:grid-cols-4">
                    <div><dt class="text-gray-500">CIF Number</dt><dd class="font-semibold">{{ $customer->cif_number }}</dd></div>
                    <div><dt class="text-gray-500">Name</dt><dd class="font-semibold">{{ $orNotGiven($customer->displayName()) }}</dd></div>
                    <div><dt class="text-gray-500">Category</dt><dd>{{ $orNotGiven($customer->customerCategory?->name) }}</dd></div>
                    <div><dt class="text-gray-500">Customer Type</dt><dd>{{ \Illuminate\Support\Str::headline($customer->customer_type) }}</dd></div>
                    <div><dt class="text-gray-500">Branch</dt><dd>{{ $accountOpeningRequest->branch?->code }} - {{ $accountOpeningRequest->branch?->name }}</dd></div>
                    <div><dt class="text-gray-500">CIF Date</dt><dd>{{ $orNotGiven($customer->cif_date?->format('d-m-Y')) }}</dd></div>
                    <div><dt class="text-gray-500">Zakat Exempt</dt><dd>{{ $customer->is_zakat_exempt ? 'Yes - '.($customer->zakatExemptionReason?->name ?? '') : 'No' }}</dd></div>
                    <div><dt class="text-gray-500">PEP</dt><dd>{{ $customer->is_pep ? 'Yes' : 'No' }}</dd></div>
                </dl>

                @if ($customer->individual)
                    <h4 class="mb-2 mt-6 text-sm font-bold text-gray-600">Individual details</h4>
                    <dl class="grid grid-cols-1 gap-4 text-sm md:grid-cols-4">
                        <div><dt class="text-gray-500">Father / Husband</dt><dd>{{ $orNotGiven($customer->individual->parent_or_spouse_name) }}</dd></div>
                        <div><dt class="text-gray-500">Mother's Maiden Name</dt><dd>{{ $orNotGiven($customer->individual->mother_maiden_name) }}</dd></div>
                        <div><dt class="text-gray-500">Date of Birth</dt><dd>{{ $orNotGiven($customer->individual->date_of_birth?->format('d-m-Y')) }}</dd></div>
                        <div><dt class="text-gray-500">Profession</dt><dd>{{ $orNotGiven($customer->individual->profession?->name) }}</dd></div>
                        <div><dt class="text-gray-500">Nationalities</dt><dd>{{ $orNotGiven($customer->nationalities->map(fn ($n) => $n->country?->name)->filter()->implode(', ')) }}</dd></div>
                        <div><dt class="text-gray-500">Minor</dt><dd>{{ $customer->individual->is_minor ? 'Yes - guardian: '.$customer->individual->guardian_name : 'No' }}</dd></div>
                    </dl>
                @endif

                @if ($customer->organization)
                    <h4 class="mb-2 mt-6 text-sm font-bold text-gray-600">Business details</h4>
                    <dl class="grid grid-cols-1 gap-4 text-sm md:grid-cols-4">
                        <div><dt class="text-gray-500">Business Name</dt><dd>{{ $orNotGiven($customer->organization->business_name) }}</dd></div>
                        <div><dt class="text-gray-500">Nature of Business</dt><dd>{{ $orNotGiven($customer->organization->businessNature?->name) }}</dd></div>
                        <div><dt class="text-gray-500">Registration No.</dt><dd>{{ $orNotGiven($customer->organization->business_registration_number) }}</dd></div>
                        <div><dt class="text-gray-500">NTN</dt><dd>{{ $orNotGiven($customer->organization->ntn) }}</dd></div>
                    </dl>
                @endif

                <h4 class="mb-2 mt-6 text-sm font-bold text-gray-600">Identification &amp; contact</h4>
                <div class="grid grid-cols-1 gap-4 text-sm md:grid-cols-2">
                    <ul class="space-y-1">
                        @forelse ($customer->identifications as $identification)
                            <li>
                                {{ $identification->documentType?->name }}: <span class="font-semibold">{{ $identification->document_number }}</span>
                                @if ($identification->expiry_date)
                                    <span class="text-xs text-gray-500">(expires {{ $identification->expiry_date->format('d-m-Y') }})</span>
                                @endif
                            </li>
                        @empty
                            <li class="text-gray-400">No identification captured.</li>
                        @endforelse
                    </ul>
                    <ul class="space-y-1">
                        @forelse ($customer->contacts as $contact)
                            <li>{{ \Illuminate\Support\Str::headline($contact->contact_type) }}: <span class="font-semibold">{{ $contact->country_code }} {{ $contact->value }}</span></li>
                        @empty
                            <li class="text-gray-400">No contact details captured.</li>
                        @endforelse
                    </ul>
                </div>
            </div>

            {{-- Account --}}
            @if ($account)
                <div class="overflow-hidden bg-white p-6 shadow-xl dark:bg-gray-800 sm:rounded-lg">
                    <h3 class="mb-4 text-base font-bold text-green-800">Account</h3>
                    <dl class="grid grid-cols-1 gap-4 text-sm md:grid-cols-4">
                        <div><dt class="text-gray-500">Account Number</dt><dd class="font-semibold">{{ $account->account_number }}</dd></div>
                        <div class="min-w-0"><dt class="text-gray-500">IBAN</dt><dd class="break-all font-mono">{{ $account->iban }}</dd></div>
                        <div><dt class="text-gray-500">Title of Account</dt><dd>{{ $orNotGiven($account->title_of_account) }}</dd></div>
                        <div><dt class="text-gray-500">Product</dt><dd>{{ $orNotGiven($account->product?->name) }}</dd></div>
                        <div><dt class="text-gray-500">Currency</dt><dd>{{ $orNotGiven($account->currency?->code) }}</dd></div>
                        <div><dt class="text-gray-500">Operating Instruction</dt><dd>{{ $orNotGiven($account->operatingInstruction?->name) }}</dd></div>
                        <div><dt class="text-gray-500">Initial Deposit</dt><dd>{{ $orNotGiven($account->initial_deposit !== null ? number_format((float) $account->initial_deposit, 2) : null) }}</dd></div>
                        <div><dt class="text-gray-500">Status</dt><dd>{{ \Illuminate\Support\Str::headline($account->status) }}</dd></div>
                    </dl>

                    <h4 class="mb-2 mt-6 text-sm font-bold text-gray-600">Applicants</h4>
                    <table class="w-full text-sm">
                        <thead class="bg-green-800 text-xs uppercase text-white">
                            <tr>
                                <th class="px-2 py-1 text-left">#</th>
                                <th class="px-2 py-1 text-left">Name</th>
                                <th class="px-2 py-1 text-left">Role</th>
                                <th class="px-2 py-1 text-center">Signatory</th>
                                <th class="px-2 py-1 text-center">Specimen</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($account->holders as $holder)
                                <tr class="border-b border-gray-200 dark:border-gray-700">
                                    <td class="px-2 py-1">{{ $holder->applicant_number }}</td>
                                    <td class="px-2 py-1">{{ $holder->customer?->displayName() ?? $holder->customer?->cif_number }}</td>
                                    <td class="px-2 py-1">{{ \Illuminate\Support\Str::headline($holder->holder_role) }}</td>
                                    <td class="px-2 py-1 text-center">{{ $holder->is_signatory ? 'Yes' : 'No' }}</td>
                                    <td class="px-2 py-1 text-center">{{ $holder->specimenSignatures->where('is_active', true)->count() }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="px-2 py-3 text-center text-gray-400">No applicants recorded.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            @endif

            {{-- CDD --}}
            @if ($dueDiligence)
                <div class="overflow-hidden bg-white p-6 shadow-xl dark:bg-gray-800 sm:rounded-lg">
                    <h3 class="mb-4 text-base font-bold text-green-800">Customer due diligence</h3>
                    <dl class="grid grid-cols-1 gap-4 text-sm md:grid-cols-4">
                        <div><dt class="text-gray-500">CDD Type</dt><dd>{{ \Illuminate\Support\Str::headline($dueDiligence->cdd_type) }}</dd></div>
                        <div><dt class="text-gray-500">Customer Source</dt><dd>{{ $orNotGiven($dueDiligence->customer_source ? \Illuminate\Support\Str::headline($dueDiligence->customer_source) : null) }}</dd></div>
                        <div><dt class="text-gray-500">Physical Verification</dt><dd>{{ $dueDiligence->physical_verification_conducted ? 'Conducted' : 'Not conducted' }}</dd></div>
                        <div><dt class="text-gray-500">Proscribed List</dt><dd>{{ $dueDiligence->proscribed_list_cleared ? 'Cleared' : 'Not cleared' }}</dd></div>
                        <div class="md:col-span-2"><dt class="text-gray-500">Source of Income</dt><dd>{{ $orNotGiven($dueDiligence->incomeSources->pluck('name')->implode(', ')) }}</dd></div>
                        <div class="md:col-span-2"><dt class="text-gray-500">Purpose of Account</dt><dd>{{ $orNotGiven($dueDiligence->accountPurposes->pluck('name')->implode(', ')) }}</dd></div>
                        <div><dt class="text-gray-500">Expected Credit / month</dt><dd>{{ $orNotGiven($dueDiligence->expected_monthly_credit_amount !== null ? number_format((float) $dueDiligence->expected_monthly_credit_amount, 2) : null) }}</dd></div>
                        <div><dt class="text-gray-500">Expected Debit / month</dt><dd>{{ $orNotGiven($dueDiligence->expected_monthly_debit_amount !== null ? number_format((float) $dueDiligence->expected_monthly_debit_amount, 2) : null) }}</dd></div>
                        <div><dt class="text-gray-500">Monthly Income</dt><dd>{{ $orNotGiven($dueDiligence->monthly_income !== null ? number_format((float) $dueDiligence->monthly_income, 2) : null) }}</dd></div>
                        <div><dt class="text-gray-500">UBOs recorded</dt><dd>{{ $account->ultimateBeneficialOwners->count() }}</dd></div>
                    </dl>
                </div>
            @endif

            {{-- Documents --}}
            <div class="overflow-hidden bg-white p-6 shadow-xl dark:bg-gray-800 sm:rounded-lg">
                <h3 class="mb-4 text-base font-bold text-green-800">Documentation</h3>
                <table class="w-full text-sm">
                    <thead class="bg-green-800 text-xs uppercase text-white">
                        <tr>
                            <th class="px-2 py-1 text-left">Document</th>
                            <th class="px-2 py-1 text-center">Status</th>
                            <th class="px-2 py-1 text-center">Attested</th>
                            <th class="px-2 py-1 text-center">File</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($accountOpeningRequest->documents as $document)
                            <tr class="border-b border-gray-200 dark:border-gray-700">
                                <td class="px-2 py-1">{{ $document->documentType?->name }}</td>
                                <td class="px-2 py-1 text-center">{{ ucfirst($document->status) }}</td>
                                <td class="px-2 py-1 text-center">{{ $document->is_attested ? 'Yes' : 'No' }}</td>
                                <td class="px-2 py-1 text-center">
                                    @if ($document->file_path)
                                        <a class="text-blue-600 underline"
                                            href="{{ \App\Support\AccountOpeningFiles::url($accountOpeningRequest, $document->file_path) }}" target="_blank">
                                            View
                                        </a>
                                    @else
                                        -
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-2 py-3 text-center text-gray-400">No documents recorded yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            </div>

            <aside class="aof-side" aria-label="History">
            @include('account-openings.partials.history', ['steps' => $steps])
            </aside>
        </div>
    </div>
</x-app-layout>
