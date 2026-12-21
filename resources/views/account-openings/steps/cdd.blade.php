@php
    $dueDiligence = $account?->dueDiligences->first();
    // One source of income only: a form saved with several before this rule shows the first of them.
    $selectedIncome = collect((array) old('income_sources', $dueDiligence?->incomeSources->pluck('id')->all() ?? []))->first();
    $selectedWealth = old('wealth_sources', $dueDiligence?->wealthSources->pluck('id')->all() ?? []);
    $selectedPurposes = old('account_purposes', $dueDiligence?->accountPurposes->pluck('id')->all() ?? []);
    $selectedCounterParties = old('counter_party_types', $dueDiligence?->counterPartyTypes->pluck('id')->all() ?? []);
    $selectedCredit = old('credit_modes', $dueDiligence?->transactionModes->where('pivot.direction', 'credit')->pluck('id')->all() ?? []);
    $selectedDebit = old('debit_modes', $dueDiligence?->transactionModes->where('pivot.direction', 'debit')->pluck('id')->all() ?? []);

    $ubos = old('ubos', $account?->ultimateBeneficialOwners->map(fn ($row) => [
        'name' => $row->name,
        'relationship_id' => $row->relationship_id,
        'identification_document_type_id' => $row->identification_document_type_id,
        'identification_number' => $row->identification_number,
        'declaration_form_received' => $row->declaration_form_received,
    ])->all() ?? []);

    while (count($ubos) < 2) {
        $ubos[] = [];
    }

    $documentsOnFile = $accountOpeningRequest->documents->keyBy('document_type_id');
@endphp

<x-aof-step :accountOpeningRequest="$accountOpeningRequest" :step="$step" :progress="$progress"
    title="Due Diligence & Documents" enctype="multipart/form-data">

    @if (! $account)
        <div class="rounded-lg border border-yellow-300 bg-yellow-50 p-4 text-sm text-yellow-800">
            Complete the <a class="font-semibold underline"
                href="{{ route('account-openings.steps.edit', [$accountOpeningRequest, 'account']) }}">Account</a>
            step first &mdash; due diligence is recorded against the account.
        </div>
    @else
        <x-aof-section title="Minimum Documentation to be Obtained"
            subtitle="Checklist generated from the customer category selected on the form."
            reference="AOF-Individual page 12 / AOF-Entity pages 12-14">
            @if ($documentRequirements->isNotEmpty())
                <div class="mb-1 hidden gap-3 px-3 text-[11px] font-semibold uppercase tracking-wide text-gray-500 md:grid md:grid-cols-5">
                    <span class="md:col-span-2">Document</span>
                    <span>Status</span>
                    <span>File</span>
                    <span>Attested</span>
                </div>
            @endif
            @forelse ($documentRequirements as $requirement)
                @php
                    $onFile = $documentsOnFile[$requirement->document_type_id] ?? null;
                    $documentKey = 'documents.'.$requirement->document_type_id;
                    // A file chosen before a save that failed validation, held so it need not be chosen again (#330).
                    $heldFile = old($documentKey.'.file_held');
                    $heldFile = \App\Support\AccountOpeningFiles::isHeld($accountOpeningRequest, $heldFile) ? $heldFile : null;
                @endphp
                <div class="mb-2 grid grid-cols-1 items-center gap-3 rounded-lg border border-gray-200 p-3 md:grid-cols-5 dark:border-gray-700">
                    <div class="md:col-span-2">
                        <p class="text-sm font-medium">
                            {{ $requirement->documentType->name }}
                            @if (\App\Support\AccountOpeningCompleteness::requiresDocument($requirement, $accountOpeningRequest))
                                <span class="ml-1 rounded bg-red-100 px-1 text-[10px] font-bold text-red-700">MANDATORY</span>
                            @endif
                        </p>
                        @if ($requirement->applies_when)
                            <p class="text-xs text-gray-400">{{ $requirement->applies_when }}</p>
                        @endif
                    </div>

                    <select name="documents[{{ $requirement->document_type_id }}][status]" aria-label="Status of {{ $requirement->documentType->name }}"
                        class="block w-full rounded-md border-gray-300 text-sm shadow-sm">
                        @foreach (['pending', 'received', 'verified', 'waived', 'rejected'] as $status)
                            <option value="{{ $status }}" @selected(old($documentKey.'.status', $onFile?->status ?? 'pending') === $status)>
                                {{ ucfirst($status) }}
                            </option>
                        @endforeach
                    </select>

                    <div>
                        <input type="file" name="documents[{{ $requirement->document_type_id }}][file]"
                            aria-label="File for {{ $requirement->documentType->name }}" class="block w-full text-xs">
                        @if ($heldFile)
                            <input type="hidden" name="documents[{{ $requirement->document_type_id }}][file_held]" value="{{ $heldFile }}" data-held-file>
                            <input type="hidden" name="documents[{{ $requirement->document_type_id }}][file_held_name]" value="{{ old($documentKey.'.file_held_name') }}">
                            <p class="mt-1 text-xs text-emerald-700" data-held-note>
                                <a class="underline" href="{{ \App\Support\AccountOpeningFiles::url($accountOpeningRequest, $heldFile) }}" target="_blank">{{ old($documentKey.'.file_held_name') ?: 'Chosen file' }}</a>
                                kept from your last try: saved when you click Save.
                            </p>
                        @elseif ($onFile?->file_path)
                            <a class="mt-1 inline-block text-xs text-blue-600 underline"
                                href="{{ \App\Support\AccountOpeningFiles::url($accountOpeningRequest, $onFile->file_path) }}" target="_blank">
                                {{ $onFile->file_name ?? 'View file' }}
                            </a>
                        @endif
                    </div>

                    <div class="flex items-center">
                        <label class="inline-flex items-center text-xs">
                            <input type="hidden" name="documents[{{ $requirement->document_type_id }}][is_attested]" value="0">
                            <input type="checkbox" name="documents[{{ $requirement->document_type_id }}][is_attested]"
                                value="1" @checked(old($documentKey.'.is_attested', $onFile?->is_attested))
                                class="rounded border-gray-300 text-indigo-600 shadow-sm focus:ring-indigo-500">
                            <span class="ml-2">Attested</span>
                        </label>
                    </div>
                </div>
            @empty
                <p class="text-sm text-gray-500">
                    No documentation checklist is configured for this customer category yet.
                </p>
            @endforelse
        </x-aof-section>

        <x-aof-section title="Type of Customer" reference="For Bank Use Only — Walk In / Marketed / Referred By">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-4">
                <div>
                    <x-label for="customer_source" value="Type of Customer" />
                    <select id="customer_source" name="customer_source"
                        class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                        <option value="">Choose…</option>
                        @foreach (['walk_in' => 'Walk In', 'marketed' => 'Marketed', 'referred' => 'Referred By'] as $value => $label)
                            <option value="{{ $value }}" @selected(old('customer_source', $dueDiligence?->customer_source) === $value)>
                                {{ $label }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <x-label for="referred_by" value="Referred By" />
                    <x-input id="referred_by" name="referred_by" type="text" class="mt-1 block w-full"
                        :value="old('referred_by', $dueDiligence?->referred_by)" />
                    <x-input-error for="referred_by" class="mt-1" />
                </div>

                <div class="flex items-end pb-2">
                    <label class="inline-flex items-center text-sm">
                        <input type="hidden" name="physical_verification_conducted" value="0">
                        <input type="checkbox" name="physical_verification_conducted" value="1"
                            @checked(old('physical_verification_conducted', $dueDiligence?->physical_verification_conducted))
                            class="rounded border-gray-300 text-indigo-600 shadow-sm focus:ring-indigo-500">
                        <span class="ml-2">Physical Verification Conducted</span>
                    </label>
                </div>

                <div class="flex items-end pb-2">
                    <label class="inline-flex items-center text-sm">
                        <input type="hidden" name="proscribed_list_cleared" value="0">
                        <input type="checkbox" name="proscribed_list_cleared" value="1"
                            @checked(old('proscribed_list_cleared', $dueDiligence?->proscribed_list_cleared))
                            class="rounded border-gray-300 text-indigo-600 shadow-sm focus:ring-indigo-500">
                        <span class="ml-2">Name Cleared From Proscribed List</span>
                    </label>
                </div>
            </div>
        </x-aof-section>

        <x-aof-section title="Source of Income / Occupation / Profession"
            reference="AOF-Individual page 14 / AOF-Entity page 17">
            <div class="grid grid-cols-2 gap-2 md:grid-cols-4">
                @foreach ($incomeSources as $source)
                    <label class="flex items-start space-x-2 text-sm">
                        <input type="radio" name="income_sources[]" value="{{ $source->id }}"
                            @checked($source->id === $selectedIncome)
                            class="mt-1 border-gray-300 text-indigo-600 shadow-sm focus:ring-indigo-500">
                        <span>{{ $source->name }}</span>
                    </label>
                @endforeach
            </div>
            <x-input-error for="income_sources" class="mt-1" />

            <div class="mt-3 md:w-1/2" data-other-for="income_sources">
                <x-label for="source_of_income_other" value="Source of Income — Others (please specify)" />
                <x-input id="source_of_income_other" name="source_of_income_other" type="text" class="mt-1 block w-full"
                    :value="old('source_of_income_other', $dueDiligence?->source_of_income_other)" />
            </div>

            @php
                // The monthly income boxes share their row with "Number of Employees" for businesses only.
                $incomeSpan = $customer->needsOrganizationProfile() ? 'md:col-span-2' : 'md:col-span-3';
            @endphp
            <div class="mt-4 grid grid-cols-1 gap-4 md:grid-cols-6">
                <p class="aof-group md:col-span-6">Employment</p>
                <div class="md:col-span-2">
                    <x-label for="employer_name" value="Employer Name" />
                    <x-input id="employer_name" name="employer_name" type="text" class="mt-1 block w-full"
                        :value="old('employer_name', $dueDiligence?->employer_name)" />
                </div>
                <div class="md:col-span-2">
                    <x-label for="employer_designation" value="Designation" />
                    <x-input id="employer_designation" name="employer_designation" type="text" class="mt-1 block w-full"
                        :value="old('employer_designation', $dueDiligence?->employer_designation)" />
                </div>
                <div class="md:col-span-2">
                    <x-label for="employer_address" value="Address of Employer" />
                    <x-input id="employer_address" name="employer_address" type="text" class="mt-1 block w-full"
                        :value="old('employer_address', $dueDiligence?->employer_address)" />
                </div>

                <p class="aof-group md:col-span-6">Fund provider</p>
                <div class="md:col-span-2">
                    <x-label for="fund_provider_employer" value="Employer of Fund Provider" />
                    <x-input id="fund_provider_employer" name="fund_provider_employer" type="text" class="mt-1 block w-full"
                        :value="old('fund_provider_employer', $dueDiligence?->fund_provider_employer)" />
                </div>
                <div class="md:col-span-2">
                    <x-label for="fund_provider_id_number" value="ID Document No. of Fund Provider" />
                    <x-input id="fund_provider_id_number" name="fund_provider_id_number" type="text" class="mt-1 block w-full"
                        :value="old('fund_provider_id_number', $dueDiligence?->fund_provider_id_number)" />
                </div>
                <div class="md:col-span-2">
                    <x-label for="fund_provider_relationship_id" value="Relationship with Fund Provider" />
                    <select id="fund_provider_relationship_id" name="fund_provider_relationship_id"
                        class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                        <option value="">Choose…</option>
                        @foreach ($relationships->where('context_fund_provider', true) as $relationship)
                            <option value="{{ $relationship->id }}"
                                @selected(old('fund_provider_relationship_id', $dueDiligence?->fund_provider_relationship_id) === $relationship->id)>
                                {{ $relationship->name }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <p class="aof-group md:col-span-6">Business</p>
                <div class="md:col-span-2">
                    <x-label for="cdd_business_name" value="Business Name" />
                    <x-input id="cdd_business_name" name="business_name" type="text" class="mt-1 block w-full"
                        :value="old('business_name', $dueDiligence?->business_name)" />
                </div>
                <div class="md:col-span-2">
                    <x-label for="business_nature_text" value="Business Nature" />
                    <x-input id="business_nature_text" name="business_nature_text" type="text" class="mt-1 block w-full"
                        :value="old('business_nature_text', $dueDiligence?->business_nature_text)" />
                </div>
                <div class="md:col-span-2">
                    <x-label for="cdd_business_address" value="Business Address" />
                    <x-input id="cdd_business_address" name="business_address" type="text" class="mt-1 block w-full"
                        :value="old('business_address', $dueDiligence?->business_address)" />
                </div>
                <div class="md:col-span-2">
                    <x-label for="type_of_channels" value="Type of Channels" />
                    <x-input id="type_of_channels" name="type_of_channels" type="text" class="mt-1 block w-full"
                        :value="old('type_of_channels', $dueDiligence?->type_of_channels)" />
                </div>
                <div class="md:col-span-2">
                    <x-label for="type_of_counterparties" value="Type of Counterparties" />
                    <x-input id="type_of_counterparties" name="type_of_counterparties" type="text" class="mt-1 block w-full"
                        :value="old('type_of_counterparties', $dueDiligence?->type_of_counterparties)" />
                </div>
                <div class="md:col-span-2">
                    <x-label for="geographies_involved" value="Geographies Involved" />
                    <x-input id="geographies_involved" name="geographies_involved" type="text" class="mt-1 block w-full"
                        :value="old('geographies_involved', $dueDiligence?->geographies_involved)" />
                </div>

                <p class="aof-group md:col-span-6">Work &amp; home remittance</p>
                <div class="md:col-span-2">
                    <x-label for="nature_of_work" value="Nature of Work" />
                    <x-input id="nature_of_work" name="nature_of_work" type="text" class="mt-1 block w-full"
                        :value="old('nature_of_work', $dueDiligence?->nature_of_work)" />
                </div>
                <div class="md:col-span-2">
                    <x-label for="home_remittance_country_id" value="Home Remittance Country" />
                    <select id="home_remittance_country_id" name="home_remittance_country_id"
                        class="select2 mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                        <option value="">Choose…</option>
                        @foreach ($countries as $country)
                            <option value="{{ $country->id }}"
                                @selected(old('home_remittance_country_id', $dueDiligence?->home_remittance_country_id) === $country->id)>
                                {{ $country->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="md:col-span-2">
                    <x-label for="home_remittance_relationship" value="Home Remittance Relationship" />
                    <x-input id="home_remittance_relationship" name="home_remittance_relationship" type="text" class="mt-1 block w-full"
                        :value="old('home_remittance_relationship', $dueDiligence?->home_remittance_relationship)" />
                </div>

                <p class="aof-group md:col-span-6">Income</p>
                <div class="{{ $incomeSpan }}">
                    <x-label for="monthly_income" value="Monthly Income" />
                    <x-input id="monthly_income" name="monthly_income" type="number" step="0.01" min="0" class="mt-1 block w-full"
                        :value="old('monthly_income', $dueDiligence?->monthly_income)" />
                    <x-input-error for="monthly_income" class="mt-1" />
                </div>
                <div class="{{ $incomeSpan }}">
                    <x-label for="monthly_net_income" value="Monthly Net Income (business)" />
                    <x-input id="monthly_net_income" name="monthly_net_income" type="number" step="0.01" min="0" class="mt-1 block w-full"
                        :value="old('monthly_net_income', $dueDiligence?->monthly_net_income)" />
                    <x-input-error for="monthly_net_income" class="mt-1" />
                </div>
                {{-- Business CDD only: "Number of employees" (AOF-Ind p.15 / AOF-Ent p.17) --}}
                @if ($customer->needsOrganizationProfile())
                    <div class="md:col-span-2">
                        <x-label for="cdd_number_of_employees" value="Number of Employees" />
                        <x-input id="cdd_number_of_employees" name="number_of_employees" type="number" min="0" class="mt-1 block w-full"
                            :value="old('number_of_employees', $dueDiligence?->number_of_employees)" />
                        <x-input-error for="number_of_employees" class="mt-1" />
                    </div>
                @endif
            </div>
        </x-aof-section>

        <x-aof-section title="Source of Wealth" reference="AOF-Individual page 14">
            <div class="grid grid-cols-2 gap-2 md:grid-cols-5">
                @foreach ($wealthSources as $source)
                    <label class="flex items-start space-x-2 text-sm">
                        <input type="checkbox" name="wealth_sources[]" value="{{ $source->id }}"
                            @checked(in_array($source->id, (array) $selectedWealth, true))
                            class="mt-1 rounded border-gray-300 text-indigo-600 shadow-sm focus:ring-indigo-500">
                        <span>{{ $source->name }}</span>
                    </label>
                @endforeach
            </div>
            <div class="mt-3 md:w-1/2" data-other-for="wealth_sources">
                <x-label for="source_of_wealth_other" value="Source of Wealth — Others (please specify)" />
                <x-input id="source_of_wealth_other" name="source_of_wealth_other" type="text" class="mt-1 block w-full"
                    :value="old('source_of_wealth_other', $dueDiligence?->source_of_wealth_other)" />
            </div>
        </x-aof-section>

        @php
            // Four check-box lists, each with its own "Others (please specify)" box.
            $checkboxLists = [
                ['title' => 'Usual Mode of Credit Transaction', 'name' => 'credit_modes', 'items' => $transactionModes, 'selected' => $selectedCredit,
                    'other' => 'credit_mode_other', 'otherValue' => old('credit_mode_other', $dueDiligence?->credit_mode_other)],
                ['title' => 'Usual Mode of Debit Transaction', 'name' => 'debit_modes', 'items' => $transactionModes, 'selected' => $selectedDebit,
                    'other' => 'debit_mode_other', 'otherValue' => old('debit_mode_other', $dueDiligence?->debit_mode_other)],
                ['title' => 'Purpose of Account', 'name' => 'account_purposes', 'items' => $accountPurposes, 'selected' => $selectedPurposes,
                    'other' => 'purpose_of_account_other', 'otherValue' => old('purpose_of_account_other', $dueDiligence?->purpose_of_account_other)],
                ['title' => 'Expected Type of Counter Parties', 'name' => 'counter_party_types', 'items' => $counterPartyTypes, 'selected' => $selectedCounterParties,
                    'other' => 'counter_party_other', 'otherValue' => old('counter_party_other', $dueDiligence?->counter_party_other)],
            ];
        @endphp
        <x-aof-section title="Usual Mode of Transaction & Purpose of Account"
            reference="AOF — Usual Mode of Credit / Debit Transaction, Purpose of Account">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                @foreach ($checkboxLists as $list)
                    <fieldset class="rounded-lg border border-gray-200 p-3 dark:border-gray-700">
                        <legend class="px-1 text-sm font-semibold">{{ $list['title'] }}</legend>
                        <div class="grid grid-cols-2 gap-2">
                            @foreach ($list['items'] as $item)
                                <label class="flex items-center space-x-2 text-sm">
                                    <input type="checkbox" name="{{ $list['name'] }}[]" value="{{ $item->id }}"
                                        @checked(in_array($item->id, (array) $list['selected'], true))
                                        class="rounded border-gray-300 text-indigo-600 shadow-sm focus:ring-indigo-500">
                                    <span>{{ $item->name }}</span>
                                </label>
                            @endforeach
                        </div>
                        <x-input-error for="{{ $list['name'] }}" class="mt-1" />
                        <div class="mt-2" data-other-for="{{ $list['name'] }}">
                            <x-label for="{{ $list['other'] }}" value="Others (please specify)" />
                            <x-input id="{{ $list['other'] }}" name="{{ $list['other'] }}" type="text" class="mt-1 block w-full"
                                :value="$list['otherValue']" />
                        </div>
                    </fieldset>
                @endforeach
            </div>
        </x-aof-section>

        <x-aof-section title="Expected Turnover & Ultimate Beneficial Owner"
            reference="For Bank Use Only — Expected Aggregate Credit / Debit, IFTT, OFTT, UBO">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-4">
                <p class="aof-group md:col-span-4">Deposit &amp; transfers</p>
                <div>
                    <x-label value="Initial Deposit" />
                    <x-aof-amount-input name="initial_deposit" :min="config('account_opening.minimum_initial_deposit')"
                        :value="old('initial_deposit', $dueDiligence?->initial_deposit ?? $account->initial_deposit)" />
                    <x-input-error for="initial_deposit" class="mt-1" />
                </div>
                <div>
                    <x-label for="currency_symbol" value="Currency symbol (FCY only)" />
                    <x-input id="currency_symbol" name="currency_symbol" type="text" class="mt-1 block w-full"
                        :value="old('currency_symbol', $dueDiligence?->currency_symbol)" />
                </div>
                <div>
                    <x-label for="expected_iftt_amount" value="Expected IFTT amount / month" />
                    <x-input id="expected_iftt_amount" name="expected_iftt_amount" type="number" step="0.01" min="0" class="mt-1 block w-full"
                        :value="old('expected_iftt_amount', $dueDiligence?->expected_iftt_amount)" />
                    <x-input-error for="expected_iftt_amount" class="mt-1" />
                </div>
                <div>
                    <x-label for="expected_oftt_amount" value="Expected OFTT amount / month" />
                    <x-input id="expected_oftt_amount" name="expected_oftt_amount" type="number" step="0.01" min="0" class="mt-1 block w-full"
                        :value="old('expected_oftt_amount', $dueDiligence?->expected_oftt_amount)" />
                    <x-input-error for="expected_oftt_amount" class="mt-1" />
                </div>

                <p class="aof-group md:col-span-4">Monthly turnover</p>
                <div>
                    <x-label for="expected_monthly_credit_amount" value="Expected Credit / month (amount)" />
                    <x-input id="expected_monthly_credit_amount" name="expected_monthly_credit_amount" type="number" step="0.01" min="0"
                        class="mt-1 block w-full" :value="old('expected_monthly_credit_amount', $dueDiligence?->expected_monthly_credit_amount)" />
                    <x-input-error for="expected_monthly_credit_amount" class="mt-1" />
                </div>
                <div>
                    <x-label for="expected_monthly_credit_count" value="No. of credit transactions" />
                    <x-input id="expected_monthly_credit_count" name="expected_monthly_credit_count" type="number" min="0" class="mt-1 block w-full"
                        :value="old('expected_monthly_credit_count', $dueDiligence?->expected_monthly_credit_count)" />
                    <x-input-error for="expected_monthly_credit_count" class="mt-1" />
                </div>
                <div>
                    <x-label for="expected_monthly_debit_amount" value="Expected Debit / month (amount)" />
                    <x-input id="expected_monthly_debit_amount" name="expected_monthly_debit_amount" type="number" step="0.01" min="0"
                        class="mt-1 block w-full" :value="old('expected_monthly_debit_amount', $dueDiligence?->expected_monthly_debit_amount)" />
                    <x-input-error for="expected_monthly_debit_amount" class="mt-1" />
                </div>
                <div>
                    <x-label for="expected_monthly_debit_count" value="No. of debit transactions" />
                    <x-input id="expected_monthly_debit_count" name="expected_monthly_debit_count" type="number" min="0" class="mt-1 block w-full"
                        :value="old('expected_monthly_debit_count', $dueDiligence?->expected_monthly_debit_count)" />
                    <x-input-error for="expected_monthly_debit_count" class="mt-1" />
                </div>
            </div>

            <p class="aof-group mb-3 mt-6">Ultimate Beneficial Owner (if different from customer)</p>
            @foreach ($ubos as $index => $row)
                <div class="mb-3 grid grid-cols-1 gap-3 rounded-lg border border-gray-200 p-3 md:grid-cols-4 dark:border-gray-700">
                    <div>
                        <x-label for="ubo_{{ $index }}_name" value="UBO {{ $loop->iteration }} — Name" />
                        <x-input id="ubo_{{ $index }}_name" name="ubos[{{ $index }}][name]" type="text" class="mt-1 block w-full"
                            :value="$row['name'] ?? null" />
                    </div>
                    <div>
                        <x-label for="ubo_{{ $index }}_relationship" value="Relationship with customer" />
                        <select id="ubo_{{ $index }}_relationship" name="ubos[{{ $index }}][relationship_id]"
                            class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                            <option value="">Choose…</option>
                            @foreach ($relationships->where('context_ubo', true) as $relationship)
                                <option value="{{ $relationship->id }}" @selected(($row['relationship_id'] ?? null) === $relationship->id)>
                                    {{ $relationship->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <x-label for="ubo_{{ $index }}_document_type" value="ID document type" />
                        <select id="ubo_{{ $index }}_document_type" name="ubos[{{ $index }}][identification_document_type_id]"
                            class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                            <option value="">Choose…</option>
                            @foreach ($identificationDocumentTypes as $type)
                                <option value="{{ $type->id }}" data-mask="{{ \App\Support\PaperForm\PaperFieldFormats::forDocumentCode($type->code) }}" @selected(($row['identification_document_type_id'] ?? null) === $type->id)>
                                    {{ $type->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <x-label for="ubo_{{ $index }}_number" value="ID number" />
                        <x-input id="ubo_{{ $index }}_number" name="ubos[{{ $index }}][identification_number]" type="text" maxlength="20" autocomplete="off"
                            data-mask-from="ubos[{{ $index }}][identification_document_type_id]" class="mt-1 block w-full"
                            :value="$row['identification_number'] ?? null" />
                    </div>
                </div>
            @endforeach
        </x-aof-section>

        <x-aof-section title="Recommendation" reference="AOF last page — Sales Staff / Relationship Manager">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-4">
                @foreach ([1, 2] as $staff)
                    <div>
                        <x-label for="sales_staff_name_{{ $staff }}" value="Sales staff / RM ({{ $staff }})" />
                        <x-input id="sales_staff_name_{{ $staff }}" name="sales_staff_name_{{ $staff }}" type="text" class="mt-1 block w-full"
                            :value="old('sales_staff_name_'.$staff, $accountOpeningRequest->{'sales_staff_name_'.$staff})" />
                    </div>
                    <div>
                        <x-label for="sales_staff_employee_no_{{ $staff }}" value="Employee No. ({{ $staff }})" />
                        <x-input id="sales_staff_employee_no_{{ $staff }}" name="sales_staff_employee_no_{{ $staff }}" type="text" class="mt-1 block w-full"
                            :value="old('sales_staff_employee_no_'.$staff, $accountOpeningRequest->{'sales_staff_employee_no_'.$staff})" />
                    </div>
                @endforeach
            </div>
        </x-aof-section>
    @endif
</x-aof-step>
