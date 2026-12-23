@php
    /**
     * AKSIC -- record view.
     *
     * Read-only presentation of one AKSIC case. Display only: no field on this
     * page is captured or derived beyond what the aksics / aksic_amortizations
     * tables already hold. Printing is handled by the dedicated print sheet
     * (aksics.print) so this page can stay screen-optimised.
     */
    $canModifyAksic = $aksic->amortizations->isEmpty() || auth()->user()?->hasRole('super-admin');

    $schedule = $aksic->amortizations;
    $rule = $aksic->aksicRule;

    $dash = '—';
    $val = fn ($value) => filled($value) ? $value : $dash;
    $money = fn ($value) => $value === null ? $dash : number_format((float) $value, 2);
    $pct = fn ($value) => $value === null ? $dash : number_format((float) $value, 2).'%';
    $date = fn ($value) => \App\Support\AksicDate::display($value, $dash);

    $totalInterest = (float) $schedule->sum('total_interest');
    $totalPayable = (float) $schedule->sum('total_installment');
    $totalPrincipal = (float) $schedule->sum('installment_per_month');

    // Instalment 1 is the markup-only broken period; the rest are the regular instalments.
    $brokenPeriodMarkup = (float) ($schedule->first()?->total_interest ?? 0);
    $regularMarkup = $totalInterest - $brokenPeriodMarkup;
    // Markup the Bank has received from the department: instalments of claims marked settled.
    $ledgerRows = $schedule->isEmpty() ? collect() : app(\App\Services\AksicLedgerService::class)->forCase($aksic)['rows']->where('type', 'installment')->keyBy('installment_no');
    $receivedByInstalment = fn ($row) => (float) ($ledgerRows->get($row->installment_no)?->markup_received ?? 0);
    $markupReceived = (float) $ledgerRows->sum('markup_received');
    $markupTotal = $schedule->isEmpty() ? (float) $aksic->total_interest : $totalInterest;
    $markupRemaining = $markupTotal - $markupReceived;
    $isNewSchedule = $schedule->isNotEmpty() && (float) $schedule->first()->installment_per_month === 0.0;

    $canApprove = ! in_array($aksic->status, ['Reject', 'Rejected'], true) && $canModifyAksic;
    // Scheme rules still open before this case can be approved (site visit, business nature, loan fields).
    $approvalBlockers = $schedule->isEmpty() ? $aksic->approvalBlockers() : [];
    $navQuery = $pendingOnly ? ['nav' => 'pending'] : [];

    $statusStyles = [
        'Approved' => 'bg-green-100 text-green-800 ring-green-600/20 dark:bg-green-900/40 dark:text-green-200',
        'Pending' => 'bg-amber-100 text-amber-800 ring-amber-600/20 dark:bg-amber-900/40 dark:text-amber-200',
        'Reject' => 'bg-red-100 text-red-800 ring-red-600/20 dark:bg-red-900/40 dark:text-red-200',
        'Rejected' => 'bg-red-100 text-red-800 ring-red-600/20 dark:bg-red-900/40 dark:text-red-200',
    ];
    $statusClass = $statusStyles[$aksic->status] ?? 'bg-gray-100 text-gray-700 ring-gray-500/20 dark:bg-gray-700 dark:text-gray-200';

    $btn = 'inline-flex items-center gap-1.5 rounded-md border border-transparent px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white transition ease-in-out duration-150 focus:outline-none focus:ring-2 focus:ring-offset-2';
@endphp

<x-app-layout>
    <x-slot name="header">
        {{-- Header actions follow one rule: at most one filled (primary) button,
             everything else outlined; destructive action is red outline and last. --}}
        <div class="ak-head">
            <div class="ak-head-text">
                <nav class="ak-crumbs" aria-label="Breadcrumb">
                    <a href="{{ route('workspace.index') }}">Workspace</a><span aria-hidden="true">›</span>
                    <a href="{{ route('aksic.index') }}">AKSIC</a><span aria-hidden="true">›</span>
                    <span>Case {{ $aksic->application_no }}</span>
                </nav>
                <h1 class="ak-title">{{ $val($aksic->name) }}</h1>
                <p class="ak-sub">
                    Case {{ $aksic->application_no }}
                    @if ($aksic->cnic) &middot; CNIC {{ $aksic->cnic }} @endif
                    @if ($aksic->branch) &middot; {{ $aksic->branch->code }} - {{ $aksic->branch->name }} @endif
                </p>
            </div>

            <div class="ak-head-actions">
                <a href="{{ session('aksic.list_url', route('aksic.index')) }}" class="ak-btn ak-btn-outline" title="Back to the case list"><span aria-hidden="true">←</span> Back</a>
                @can('delete aksics')
                    @if ($canModifyAksic)
                        <button type="button" x-data class="ak-btn ak-btn-danger-outline"
                            x-on:click="$dispatch('open-delete-aksic-modal', { url: '{{ route('aksic.destroy', $aksic) }}' })">Delete</button>
                    @endif
                @endcan

                @can('edit aksics')
                    @if ($canModifyAksic)
                        <a href="{{ route('aksic.edit', $aksic) }}" class="ak-btn ak-btn-outline">Edit</a>
                    @endif
                @endcan

                @if ($schedule->isNotEmpty())
                    <a href="{{ route('aksic-ledger.show', $aksic) }}" class="ak-btn ak-btn-outline">Ledger</a>
                @endif

                <a href="{{ route('aksic.print', $aksic) }}" target="_blank" rel="noopener" class="ak-btn ak-btn-outline">
                    <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" style="width:16px;height:16px">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 9V4h12v5M6 18h12v4H6v-4Zm-2 0h16a2 2 0 0 0 2-2v-4a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2v4a2 2 0 0 0 2 2Z" />
                    </svg>
                    Print sheet
                </a>

                @can('approve aksics')
                    @if ($canApprove && $approvalBlockers)
                        <a href="{{ route('aksic.edit', $aksic) }}" class="ak-btn ak-btn-outline" style="border-color:#f59e0b;color:#92400e" title="{{ implode(' ', $approvalBlockers) }}">
                            Complete case to approve
                        </a>
                    @elseif ($canApprove)
                        <button type="button" x-data
                            x-on:click="$dispatch('open-approve-aksic-modal', {{ Illuminate\Support\Js::from([
                                'url' => route('aksic.approve', $aksic),
                                'categoryId' => (string) $aksic->business_category_id,
                                'subCategoryId' => (string) $aksic->business_sub_category_id,
                                'category' => $aksic->businessCategory?->name ?? '-',
                                'principal' => $aksic->principal_amount === null ? '-' : number_format((float) $aksic->principal_amount, 2),
                                'kiborRate' => $aksic->kibor_rate === null ? '-' : number_format((float) $aksic->kibor_rate, 2).'%',
                                'spreadRate' => $aksic->spread_rate === null ? '-' : number_format((float) $aksic->spread_rate, 2).'%',
                                'totalRate' => $aksic->total_rate === null ? '-' : number_format((float) $aksic->total_rate, 2).'%',
                                'returnTo' => 'show',
                                'nav' => $pendingOnly ? 'pending' : '',
                            ]) }})"
                            class="ak-btn {{ $schedule->isEmpty() ? 'ak-btn-success' : 'ak-btn-outline' }}">
                            <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true" style="width:16px;height:16px">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7" />
                            </svg>
                            {{ $schedule->isEmpty() ? 'Approve & generate schedule' : 'Regenerate schedule' }}
                        </button>
                    @endif
                @endcan
            </div>
        </div>
    </x-slot>

    @include('aksics._ui-style')

    @include('aksics._grid-style')

    <div class="py-6">
        <div class="mx-auto max-w-7xl space-y-4 sm:px-6 lg:px-8">
            <x-status-message />
            <x-validation-errors />

            @if ($approvalBlockers)
                <div class="rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="status">
                    <b>Before this case can be approved (scheme rules):</b>
                    <ul class="mt-1 list-disc pl-5">
                        @foreach ($approvalBlockers as $blocker)
                            <li>{{ $blocker }}</li>
                        @endforeach
                    </ul>
                    @can('edit aksics')
                        <a href="{{ route('aksic.edit', $aksic) }}" class="mt-2 inline-block font-semibold underline">Edit the case →</a>
                    @endcan
                </div>
            @endif

            {{-- Previous / Next through the case list (#12) -------------------- --}}
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg bg-white px-4 py-3 shadow dark:bg-gray-800">
                <div class="flex items-center gap-2">
                    @if ($navigation['previous'])
                        <a href="{{ route('aksic.show', ['aksic' => $navigation['previous']] + $navQuery) }}"
                            class="inline-flex items-center gap-1 rounded-md border border-gray-300 px-3 py-1.5 text-xs font-semibold uppercase tracking-wide text-gray-700 hover:bg-gray-100 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-700"
                            title="Case {{ $navigation['previous']->application_no }}">
                            &larr; Previous
                        </a>
                    @else
                        <span class="inline-flex cursor-not-allowed items-center gap-1 rounded-md border border-gray-200 px-3 py-1.5 text-xs font-semibold uppercase tracking-wide text-gray-300 dark:border-gray-700 dark:text-gray-600">&larr; Previous</span>
                    @endif

                    @if ($navigation['next'])
                        <a href="{{ route('aksic.show', ['aksic' => $navigation['next']] + $navQuery) }}"
                            class="inline-flex items-center gap-1 rounded-md border border-gray-300 px-3 py-1.5 text-xs font-semibold uppercase tracking-wide text-gray-700 hover:bg-gray-100 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-700"
                            title="Case {{ $navigation['next']->application_no }}">
                            Next &rarr;
                        </a>
                    @else
                        <span class="inline-flex cursor-not-allowed items-center gap-1 rounded-md border border-gray-200 px-3 py-1.5 text-xs font-semibold uppercase tracking-wide text-gray-300 dark:border-gray-700 dark:text-gray-600">Next &rarr;</span>
                    @endif

                    <span class="ml-2 text-xs text-gray-500 dark:text-gray-400">
                        Case {{ min($navigation['position'], max($navigation['total'], 1)) }} of {{ $navigation['total'] }}{{ $pendingOnly ? ' pending' : '' }}
                    </span>
                </div>

                <div class="flex items-center gap-2 text-xs">
                    <a href="{{ route('aksic.show', $aksic) }}"
                        class="rounded-md px-3 py-1.5 font-semibold {{ $pendingOnly ? 'text-gray-500 hover:text-gray-800 dark:text-gray-400' : 'bg-blue-950 text-white' }}">All cases</a>
                    <a href="{{ route('aksic.show', ['aksic' => $aksic, 'nav' => 'pending']) }}"
                        class="rounded-md px-3 py-1.5 font-semibold {{ $pendingOnly ? 'bg-blue-950 text-white' : 'text-gray-500 hover:text-gray-800 dark:text-gray-400' }}">Pending only</a>
                </div>
            </div>

            @if (! $canModifyAksic)
                <div class="rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900 dark:border-amber-700 dark:bg-amber-900/30 dark:text-amber-200">
                    This case is locked because its repayment schedule has been generated. Only a super-admin can edit or delete it.
                </div>
            @endif

            {{-- Snapshot -------------------------------------------------- --}}
            <div class="overflow-hidden bg-white shadow-xl dark:bg-gray-800 sm:rounded-lg">
                <div class="flex flex-wrap items-center justify-between gap-4 border-b border-gray-200 px-6 py-4 dark:border-gray-700">
                    <div class="flex items-center gap-3">
                        <span class="inline-flex items-center rounded-full px-3 py-1 text-xs font-bold uppercase tracking-wide ring-1 ring-inset {{ $statusClass }}">
                            {{ $aksic->status === 'Pending' && blank($aksic->disbursement_date) ? 'Yet to be Disbursed' : $val($aksic->status) }}
                        </span>
                        @if ($aksic->bank_status)
                            <span class="text-xs text-gray-500 dark:text-gray-400">Bank status: {{ $aksic->bank_status }}</span>
                        @endif
                        @if ($aksic->status === 'Rejected')
                            <span class="text-xs text-red-700 dark:text-red-300">
                                Rejected {{ $aksic->rejected_at?->format('d.m.Y H:i') }}{{ $aksic->rejectedBy ? ' by '.$aksic->rejectedBy->name : '' }}{{ $aksic->rejection_reason ? ': '.$aksic->rejection_reason : '' }}
                            </span>
                        @endif
                    </div>
                    <p class="text-xs text-gray-500 dark:text-gray-400">
                        Created {{ $aksic->created_at?->format('d.m.Y H:i') }}
                        @if ($aksic->creator) by {{ $aksic->creator->name }} @endif
                    </p>
                </div>

                <dl class="grid grid-cols-2 divide-gray-200 dark:divide-gray-700 md:grid-cols-5 md:divide-x">
                    <div class="px-6 py-4">
                        <dt class="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">Principal</dt>
                        <dd class="mt-1 text-lg font-bold text-gray-900 dark:text-gray-100">{{ $money($aksic->principal_amount) }}</dd>
                    </div>
                    <div class="px-6 py-4">
                        <dt class="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">Tenure</dt>
                        <dd class="mt-1 text-lg font-bold text-gray-900 dark:text-gray-100">{{ $aksic->tenure ? $aksic->tenure.' Months' : $dash }}</dd>
                    </div>
                    <div class="px-6 py-4">
                        <dt class="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">Markup Rate</dt>
                        <dd class="mt-1 text-lg font-bold text-gray-900 dark:text-gray-100">{{ $pct($aksic->total_rate) }}</dd>
                        <dd class="text-xs text-gray-500 dark:text-gray-400">KIBOR {{ $pct($aksic->kibor_rate) }} + Spread {{ $pct($aksic->spread_rate) }}</dd>
                    </div>
                    <div class="px-6 py-4">
                        <dt class="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">Total Markup</dt>
                        <dd class="mt-1 text-lg font-bold text-gray-900 dark:text-gray-100">{{ $money($aksic->total_interest) }}</dd>
                        <dd class="mt-1 text-xs text-gray-500 dark:text-gray-400">Received: <b class="text-green-800 dark:text-green-300">{{ number_format($markupReceived, 2) }}</b></dd>
                        <dd class="text-xs text-gray-500 dark:text-gray-400">Remaining: <b class="text-gray-900 dark:text-gray-100">{{ number_format($markupRemaining, 2) }}</b></dd>
                    </div>
                    <div class="px-6 py-4">
                        <dt class="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">Total Payable</dt>
                        <dd class="mt-1 text-lg font-bold text-green-800 dark:text-green-300">
                            {{ $schedule->isEmpty() ? $dash : number_format($totalPayable, 2) }}
                        </dd>
                        <dd class="text-xs text-gray-500 dark:text-gray-400">{{ $schedule->count() }} installments</dd>
                    </div>
                </dl>
            </div>

            {{-- Applicant + Business ------------------------------------- --}}
            <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
                <div class="overflow-hidden bg-white p-6 shadow-xl dark:bg-gray-800 sm:rounded-lg">
                    <h3 class="mb-4 text-base font-bold uppercase tracking-wide text-green-800 dark:text-green-400">Applicant</h3>
                    <dl class="grid grid-cols-1 gap-4 text-sm sm:grid-cols-2">
                        @if (filled($aksic->name))
                        <div><dt class="text-gray-500 dark:text-gray-400">Applicant Name</dt><dd class="font-semibold text-gray-900 dark:text-gray-100">{{ $val($aksic->name) }}</dd></div>
                        @endif
                        @if (filled($aksic->father_name))
                        <div><dt class="text-gray-500 dark:text-gray-400">Father Name</dt><dd class="text-gray-900 dark:text-gray-100">{{ $val($aksic->father_name) }}</dd></div>
                        @endif
                        @if (filled($aksic->cnic))
                        <div><dt class="text-gray-500 dark:text-gray-400">CNIC</dt><dd class="text-gray-900 dark:text-gray-100">{{ $val($aksic->cnic) }}</dd></div>
                        @endif
                        @if (filled($aksic->cnic_issue_date))
                        <div><dt class="text-gray-500 dark:text-gray-400">CNIC Issue Date</dt><dd class="text-gray-900 dark:text-gray-100">{{ $date($aksic->cnic_issue_date) }}</dd></div>
                        @endif
                        @if (filled($aksic->dob))
                        <div><dt class="text-gray-500 dark:text-gray-400">Date of Birth</dt><dd class="text-gray-900 dark:text-gray-100">{{ $date($aksic->dob) }}</dd></div>
                        @endif
                        @if (filled($aksic->phone))
                        <div><dt class="text-gray-500 dark:text-gray-400">Phone</dt><dd class="text-gray-900 dark:text-gray-100">{{ $val($aksic->phone) }}</dd></div>
                        @endif
                        @if (filled($aksic->quota))
                        <div><dt class="text-gray-500 dark:text-gray-400">Quota</dt><dd class="text-gray-900 dark:text-gray-100">{{ $val($aksic->quota) }}</dd></div>
                        @endif
                        @if (filled($aksic->gender))
                        <div><dt class="text-gray-500 dark:text-gray-400">Gender</dt><dd class="text-gray-900 dark:text-gray-100">{{ $val($aksic->gender) }}</dd></div>
                        @endif
                        @if (filled($aksic->permanent_address))
                        <div class="sm:col-span-2"><dt class="text-gray-500 dark:text-gray-400">Permanent Address</dt><dd class="whitespace-pre-line text-gray-900 dark:text-gray-100">{{ $val($aksic->permanent_address) }}</dd></div>
                        @endif
                    </dl>
                </div>

                <div class="overflow-hidden bg-white p-6 shadow-xl dark:bg-gray-800 sm:rounded-lg">
                    <h3 class="mb-4 text-base font-bold uppercase tracking-wide text-green-800 dark:text-green-400">Business</h3>
                    <dl class="grid grid-cols-1 gap-4 text-sm sm:grid-cols-2">
                        @if (filled($aksic->business_name))
                        <div><dt class="text-gray-500 dark:text-gray-400">Business Name</dt><dd class="font-semibold text-gray-900 dark:text-gray-100">{{ $val($aksic->business_name) }}</dd></div>
                        @endif
                        @if (filled($aksic->business_type) || $aksic->is_startup_business)
                        <div>
                            <dt class="text-gray-500 dark:text-gray-400">Business Nature</dt>
                            <dd class="text-gray-900 dark:text-gray-100">
                                {{ $val($aksic->business_type) }}
                                @if ($aksic->is_startup_business)
                                    <span class="ml-1 rounded bg-blue-100 px-1.5 py-0.5 text-[10px] font-bold uppercase text-blue-800 dark:bg-blue-900/50 dark:text-blue-200">Start-up</span>
                                @endif
                                @if ($aksic->approved_as_fresh)
                                    <span class="ml-1 rounded bg-blue-100 px-1.5 py-0.5 text-[10px] font-bold uppercase text-blue-800 dark:bg-blue-900/50 dark:text-blue-200">Approved as Fresh</span>
                                @endif
                            </dd>
                        </div>
                        @endif
                        @if (filled($aksic->businessCategory?->name))
                        <div><dt class="text-gray-500 dark:text-gray-400">Business Category</dt><dd class="text-gray-900 dark:text-gray-100">{{ $val($aksic->businessCategory?->name) }}</dd></div>
                        @endif
                        @if (filled($aksic->businessSubCategory?->name))
                        <div><dt class="text-gray-500 dark:text-gray-400">Business Sub Category</dt><dd class="text-gray-900 dark:text-gray-100">{{ $val($aksic->businessSubCategory?->name) }}</dd></div>
                        @endif
                        @if (filled($aksic->tier))
                        <div><dt class="text-gray-500 dark:text-gray-400">Tier</dt><dd class="text-gray-900 dark:text-gray-100">{{ $val($aksic->tier) }}</dd></div>
                        @endif
                        @if (filled($aksic->amount))
                        <div><dt class="text-gray-500 dark:text-gray-400">Applied Amount</dt><dd class="text-gray-900 dark:text-gray-100">{{ $money($aksic->amount) }}</dd></div>
                        @endif
                        @if (filled($aksic->business_address))
                        <div class="sm:col-span-2"><dt class="text-gray-500 dark:text-gray-400">Business Address</dt><dd class="whitespace-pre-line text-gray-900 dark:text-gray-100">{{ $val($aksic->business_address) }}</dd></div>
                        @endif
                    </dl>
                </div>
            </div>

            {{-- Location & branch + Financing ---------------------------- --}}
            <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
                <div class="overflow-hidden bg-white p-6 shadow-xl dark:bg-gray-800 sm:rounded-lg">
                    <h3 class="mb-4 text-base font-bold uppercase tracking-wide text-green-800 dark:text-green-400">Location, Branch &amp; Fee</h3>
                    <dl class="grid grid-cols-1 gap-4 text-sm sm:grid-cols-2">
                        @if (filled($aksic->district?->name ?? $aksic->district_name))
                        <div><dt class="text-gray-500 dark:text-gray-400">District</dt><dd class="font-semibold text-gray-900 dark:text-gray-100">{{ $val($aksic->district?->name ?? $aksic->district_name) }}</dd></div>
                        @endif
                        @if (filled($aksic->tehsil_name))
                        <div><dt class="text-gray-500 dark:text-gray-400">Tehsil</dt><dd class="text-gray-900 dark:text-gray-100">{{ $val($aksic->tehsil_name) }}</dd></div>
                        @endif
                        <div><dt class="text-gray-500 dark:text-gray-400">Financing Branch</dt><dd class="text-gray-900 dark:text-gray-100">{{ $aksic->branch ? $aksic->branch->code.' - '.$aksic->branch->name : $dash }}</dd></div>
                        @if (filled($aksic->applicant_choosed_branch_code))
                        <div><dt class="text-gray-500 dark:text-gray-400">Branch Chosen by Applicant</dt><dd class="text-gray-900 dark:text-gray-100">{{ $val($aksic->applicant_choosed_branch_code) }}</dd></div>
                        @endif
                        @if (filled($aksic->challan_branch_code))
                        <div><dt class="text-gray-500 dark:text-gray-400">Challan Branch Code</dt><dd class="text-gray-900 dark:text-gray-100">{{ $val($aksic->challan_branch_code) }}</dd></div>
                        @endif
                        @if (filled($aksic->fee_branch_code))
                        <div><dt class="text-gray-500 dark:text-gray-400">Fee Collecting Branch</dt><dd class="text-gray-900 dark:text-gray-100">{{ $val($aksic->fee_branch_code) }}</dd></div>
                        @endif
                        @if (filled($aksic->challan_fee))
                        <div><dt class="text-gray-500 dark:text-gray-400">Challan Fee</dt><dd class="text-gray-900 dark:text-gray-100">{{ $money($aksic->challan_fee) }}</dd></div>
                        @endif
                        @if ($rule)
                            <div><dt class="text-gray-500 dark:text-gray-400">Scheme Rule</dt>
                                <dd class="text-gray-900 dark:text-gray-100">
                                    {{ $val($rule->district_name) }}
                                    <span class="text-xs text-gray-500 dark:text-gray-400">
                                        ({{ number_format((int) $rule->proposed_beneficiaries) }} beneficiaries, {{ $pct($rule->population_percentage) }} population)
                                    </span>
                                </dd>
                            </div>
                        @endif
                    </dl>
                </div>

                <div class="overflow-hidden bg-white p-6 shadow-xl dark:bg-gray-800 sm:rounded-lg">
                    <h3 class="mb-4 text-base font-bold uppercase tracking-wide text-green-800 dark:text-green-400">Financing &amp; Security</h3>
                    <dl class="grid grid-cols-1 gap-4 text-sm sm:grid-cols-2">
                        @if (filled($aksic->account_no))
                        <div><dt class="text-gray-500 dark:text-gray-400">Account No</dt><dd class="font-semibold text-gray-900 dark:text-gray-100">{{ $val($aksic->account_no) }}</dd></div>
                        @endif
                        <div><dt class="text-gray-500 dark:text-gray-400">Date of Disbursement</dt><dd class="font-semibold text-gray-900 dark:text-gray-100">{{ \App\Support\AksicDate::display($aksic->disbursement_date, 'Not disbursed') }}</dd></div>
                        @if (filled($aksic->principal_amount))
                        <div><dt class="text-gray-500 dark:text-gray-400">Principal Amount</dt><dd class="font-semibold text-gray-900 dark:text-gray-100">{{ $money($aksic->principal_amount) }}</dd></div>
                        @endif
                        <div><dt class="text-gray-500 dark:text-gray-400">Tenure</dt><dd class="text-gray-900 dark:text-gray-100">{{ $aksic->tenure ? $aksic->tenure.' Months' : $dash }}</dd></div>
                        <div>
                            <dt class="text-gray-500 dark:text-gray-400">Site Visit</dt>
                            <dd class="text-gray-900 dark:text-gray-100">
                                {{ $aksic->site_visit_completed ? 'Completed' : 'Not completed' }}
                                @if ($aksic->site_visit_date)
                                    <span class="text-xs text-gray-500 dark:text-gray-400">({{ $date($aksic->site_visit_date) }})</span>
                                @endif
                            </dd>
                        </div>
                        @if (filled($aksic->consent_entry) || $aksic->consent_date)
                        <div>
                            <dt class="text-gray-500 dark:text-gray-400">Consent</dt>
                            <dd class="text-gray-900 dark:text-gray-100">
                                {{ $val($aksic->consent_entry) }}
                                @if ($aksic->consent_date)
                                    <span class="text-xs text-gray-500 dark:text-gray-400">({{ $date($aksic->consent_date) }})</span>
                                @endif
                            </dd>
                        </div>
                        @endif
                        @if (filled($aksic->liquid_security))
                        <div class="sm:col-span-2"><dt class="text-gray-500 dark:text-gray-400">Liquid Security</dt><dd class="whitespace-pre-line text-gray-900 dark:text-gray-100">{{ $val($aksic->liquid_security) }}</dd></div>
                        @endif
                        @if (filled($aksic->personal_guarantees))
                        <div class="sm:col-span-2"><dt class="text-gray-500 dark:text-gray-400">Personal Guarantees</dt><dd class="whitespace-pre-line text-gray-900 dark:text-gray-100">{{ $val($aksic->personal_guarantees) }}</dd></div>
                        @endif
                        @if (filled($aksic->mortgage))
                        <div class="sm:col-span-2"><dt class="text-gray-500 dark:text-gray-400">Mortgage</dt><dd class="whitespace-pre-line text-gray-900 dark:text-gray-100">{{ $val($aksic->mortgage) }}</dd></div>
                        @endif
                        <div><dt class="text-gray-500 dark:text-gray-400">Last Updated</dt><dd class="text-gray-900 dark:text-gray-100">{{ $aksic->updated_at?->format('d.m.Y H:i') ?? $dash }}</dd></div>
                        @if (filled($aksic->updater?->name))
                        <div><dt class="text-gray-500 dark:text-gray-400">Updated By</dt><dd class="text-gray-900 dark:text-gray-100">{{ $val($aksic->updater?->name) }}</dd></div>
                        @endif
                    </dl>
                </div>
            </div>

            {{-- Repayment schedule --------------------------------------- --}}
            <div class="overflow-hidden bg-white shadow-xl dark:bg-gray-800 sm:rounded-lg">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 px-6 py-4 dark:border-gray-700">
                    <div>
                        <h3 class="text-base font-bold uppercase tracking-wide text-green-800 dark:text-green-400">Repayment Schedule</h3>
                        <p class="mt-1 text-sm text-gray-700 dark:text-gray-300">
                            Date of Disbursement:
                            <span class="font-bold text-gray-900 dark:text-gray-100">{{ \App\Support\AksicDate::display($aksic->disbursement_date, 'Not disbursed') }}</span>
                        </p>
                    </div>
                    <p class="text-xs text-gray-500 dark:text-gray-400">
                        {{ $schedule->count() }} installments
                        @if ($schedule->isNotEmpty())
                            &middot; first {{ $date($schedule->first()->due_date) }}
                            &middot; last {{ $date($schedule->last()->due_date) }}
                        @endif
                    </p>
                </div>

                @if ($schedule->isNotEmpty())
                    <dl class="grid grid-cols-1 gap-px border-b border-gray-200 bg-gray-200 text-sm dark:border-gray-700 dark:bg-gray-700 sm:grid-cols-3">
                        <div class="bg-white px-6 py-3 dark:bg-gray-800">
                            <dt class="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">Broken-period markup (instalment 1)</dt>
                            <dd class="mt-1 font-semibold tabular-nums text-gray-900 dark:text-gray-100">{{ $isNewSchedule ? number_format($brokenPeriodMarkup, 2) : $dash }}</dd>
                        </div>
                        <div class="bg-white px-6 py-3 dark:bg-gray-800">
                            <dt class="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">Regular markup ({{ $aksic->tenure }} instalments)</dt>
                            <dd class="mt-1 font-semibold tabular-nums text-gray-900 dark:text-gray-100">{{ $isNewSchedule ? number_format($regularMarkup, 2) : $dash }}</dd>
                        </div>
                        <div class="bg-white px-6 py-3 dark:bg-gray-800">
                            <dt class="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">Total markup</dt>
                            <dd class="mt-1 font-semibold tabular-nums text-green-800 dark:text-green-300">{{ number_format($totalInterest, 2) }}</dd>
                        </div>
                    </dl>
                    @unless ($isNewSchedule)
                        <p class="border-b border-amber-200 bg-amber-50 px-6 py-2 text-xs text-amber-900 dark:border-amber-800 dark:bg-amber-900/30 dark:text-amber-200">
                            This schedule was generated with the old method (principal repaid from instalment 1). Use "Regenerate Schedule" to apply the new first-instalment rule.
                        </p>
                    @endunless
                @endif

                @if ($schedule->isEmpty())
                    <p class="px-6 py-10 text-center text-sm text-gray-500 dark:text-gray-400">
                        No repayment schedule yet. The schedule is generated when the case is approved.
                    </p>
                @else
                    {{-- Bordered schedule, same style as the print sheet / claims tables --}}
                    <div class="p-4">
                    <div class="aksic-scroll">
                        <table class="aksic-grid aksic-schedule">
                            <thead>
                                <tr>
                                    <th class="ctr">#</th>
                                    <th>Due Date</th>
                                    <th class="num">Principal Outstanding</th>
                                    <th class="num">Principal Instalment</th>
                                    <th class="num">Markup per Year</th>
                                    <th class="num">Markup per Month</th>
                                    <th class="num">Markup</th>
                                    <th class="num">Markup Received</th>
                                    <th class="ctr">Days</th>
                                    <th class="num">Total Instalment</th>
                                    <th class="num">Outstanding Balance</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($schedule as $row)
                                    <tr>
                                        <td class="ctr">
                                            {{ $row->installment_no }}
                                            @if ($loop->first && $isNewSchedule)
                                                <span style="display:block;font-size:9px;font-weight:700;text-transform:uppercase;color:#b45309" title="Broken period: markup only, principal unchanged">markup only</span>
                                            @endif
                                        </td>
                                        <td>{{ $date($row->due_date) }}</td>
                                        <td class="num">{{ number_format((float) $row->principal_amount_os, 2) }}</td>
                                        <td class="num">{{ number_format((float) $row->installment_per_month, 2) }}</td>
                                        <td class="num">{{ number_format((float) $row->product, 2) }}</td>
                                        <td class="num">{{ number_format((float) $row->interest_rate_per_month, 2) }}</td>
                                        <td class="num">{{ number_format((float) $row->total_interest, 2) }}</td>
                                        <td class="num">{{ $receivedByInstalment($row) > 0 ? number_format($receivedByInstalment($row), 2) : $dash }}</td>
                                        <td class="ctr">{{ $row->days }}</td>
                                        <td class="num"><b>{{ number_format((float) $row->total_installment, 2) }}</b></td>
                                        <td class="num">{{ number_format((float) $row->principal_balance_after_installment, 2) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot>
                                <tr>
                                    <td colspan="3" class="num">Totals</td>
                                    <td class="num">{{ number_format($totalPrincipal, 2) }}</td>
                                    <td colspan="2"></td>
                                    <td class="num">{{ number_format($totalInterest, 2) }}</td>
                                    <td class="num">{{ number_format($markupReceived, 2) }}</td>
                                    <td class="ctr">{{ $schedule->sum('days') }}</td>
                                    <td class="num">{{ number_format($totalPayable, 2) }}</td>
                                    <td class="num">0.00</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                    </div>
                @endif
            </div>
        </div>
    </div>

    @push('modals')
        @include('aksics._approve-modal')
    @endpush
    @if ($canModifyAksic && auth()->user()?->can('delete aksics'))
        <x-alpine-confirmation-modal eventName="open-delete-aksic-modal" title="Delete AKSIC case" confirmButtonText="Delete"
            confirmButtonClass="bg-red-600 hover:bg-red-700" csrfMethod="DELETE">
            <p class="text-sm text-black">Delete case <b>{{ $aksic->application_no }}</b> of {{ $aksic->name }}? This cannot be undone.</p>
        </x-alpine-confirmation-modal>
    @endif
</x-app-layout>
