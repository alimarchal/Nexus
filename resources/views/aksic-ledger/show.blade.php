@php
    /**
     * AKSIC case ledger (issue #238): disbursement, schedule instalments with
     * the claim covering each, and customer repayments, with running principal
     * balance and mark-up receivable. Built by App\Services\AksicLedgerService.
     */
    $money = fn ($value) => (float) $value === 0.0 ? '' : number_format((float) $value, 2);
    $date = fn ($value) => \App\Support\AksicDate::display($value);
    $control = 'mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-100';
    $lbl = 'block text-sm font-medium text-gray-700 dark:text-gray-300';
    $claimBadge = [
        'Lodged' => 'bg-amber-100 text-amber-800',
        'Settled' => 'bg-green-100 text-green-800',
    ];
    $cards = [
        ['Disbursed', $totals['disbursed']],
        ['Principal repaid', $totals['principal_paid']],
        ['Principal balance', $totals['principal_balance']],
        ['Principal overdue', $totals['principal_overdue']],
        ['Mark-up scheduled', $totals['markup_scheduled']],
        ['Mark-up claimed', $totals['markup_claimed']],
        ['Mark-up received', $totals['markup_received']],
        ['Mark-up receivable', $totals['markup_receivable']],
    ];
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="ak-head">
            <div class="ak-head-text">
                <nav class="ak-crumbs" aria-label="Breadcrumb">
                    <a href="{{ route('workspace.index') }}">Workspace</a><span aria-hidden="true">›</span>
                    <a href="{{ route('aksic.index') }}">AKSIC</a><span aria-hidden="true">›</span>
                    <a href="{{ route('aksic.show', $aksic) }}">Case {{ $aksic->application_no }}</a><span aria-hidden="true">›</span>
                    <span>Ledger</span>
                </nav>
                <h1 class="ak-title">Ledger &mdash; {{ $aksic->name }}</h1>
                <p class="ak-sub">
                    Case {{ $aksic->application_no }}
                    @if ($aksic->account_no) &middot; A/C {{ $aksic->account_no }} @endif
                    @if ($aksic->branch) &middot; {{ $aksic->branch->code }} - {{ $aksic->branch->name }} @endif
                </p>
            </div>
            <div class="ak-head-actions">
                <a href="{{ route('aksic.show', $aksic) }}" class="ak-btn ak-btn-outline"><span aria-hidden="true">←</span> Case</a>
                <a href="{{ route('aksic-ledger.export', $aksic) }}" class="ak-btn ak-btn-outline">Excel (CSV)</a>
                <a href="{{ route('aksic-ledger.print', $aksic) }}" target="_blank" rel="noopener" class="ak-btn ak-btn-outline">Print / PDF</a>
            </div>
        </div>
    </x-slot>

    @include('aksics._ui-style')
    @include('aksics._grid-style')

    <div class="py-6">
        <div class="mx-auto max-w-7xl space-y-4 sm:px-6 lg:px-8">
            <x-status-message />
            <x-validation-errors />

            <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
                @foreach ($cards as [$label, $value])
                    <div class="rounded-lg bg-white p-4 shadow dark:bg-gray-800">
                        <p class="text-xs uppercase text-gray-500 dark:text-gray-400">{{ $label }}</p>
                        <p class="text-lg font-bold tabular-nums text-gray-900 dark:text-gray-100">{{ number_format($value, 2) }}</p>
                    </div>
                @endforeach
            </div>

            @if ($totals['markup_unclaimed_due'] > 0)
                <div class="rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="status">
                    Mark-up of Rs {{ number_format($totals['markup_unclaimed_due'], 2) }} is past due and not yet in a lodged or settled claim.
                </div>
            @endif

            @can('record aksic repayments')
                @if ($aksic->status === 'Approved')
                    <form method="POST" action="{{ route('aksic-ledger.repayments.store', $aksic) }}"
                        class="grid grid-cols-1 items-end gap-4 bg-white p-6 shadow-xl dark:bg-gray-800 sm:rounded-lg md:grid-cols-6">
                        @csrf
                        <div class="md:col-span-6">
                            <h3 class="text-sm font-bold uppercase tracking-wide text-green-800 dark:text-green-400">Record customer repayment</h3>
                            <p class="text-xs text-gray-500 dark:text-gray-400">Applied to principal first; any amount beyond the principal balance is recorded as customer share.</p>
                        </div>
                        <div>
                            <label class="{{ $lbl }}" for="payment_date">Date (D.M.Y)</label>
                            <input id="payment_date" type="text" name="payment_date" required value="{{ old('payment_date', now()->format(\App\Support\AksicDate::DISPLAY)) }}" class="{{ $control }}">
                        </div>
                        <div>
                            <label class="{{ $lbl }}" for="amount">Amount (Rs)</label>
                            <input id="amount" type="number" step="0.01" min="0.01" name="amount" required value="{{ old('amount') }}" class="{{ $control }}">
                        </div>
                        <div>
                            <label class="{{ $lbl }}" for="mode">Mode</label>
                            <select id="mode" name="mode" required class="{{ $control }}">
                                @foreach ($modes as $mode)
                                    <option value="{{ $mode }}" @selected(old('mode') === $mode)>{{ $mode }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="{{ $lbl }}" for="reference">Reference</label>
                            <input id="reference" type="text" name="reference" maxlength="100" value="{{ old('reference') }}" class="{{ $control }}">
                        </div>
                        <div>
                            <label class="{{ $lbl }}" for="remarks">Remarks</label>
                            <input id="remarks" type="text" name="remarks" value="{{ old('remarks') }}" class="{{ $control }}">
                        </div>
                        <div><x-button class="bg-blue-950 hover:bg-green-800">Record payment</x-button></div>
                    </form>
                @endif
            @endcan

            <div class="overflow-x-auto bg-white shadow-xl dark:bg-gray-800 sm:rounded-lg">
                <table class="aksic-grid">
                    <thead class="bg-gray-50 text-xs uppercase text-gray-600 dark:bg-gray-700 dark:text-gray-300">
                        <tr>
                            <th class="px-3 py-2 text-left">Date</th>
                            <th class="px-3 py-2 text-left">Particulars</th>
                            <th class="px-3 py-2 text-right">Principal due</th>
                            <th class="px-3 py-2 text-right">Principal paid (customer)</th>
                            <th class="px-3 py-2 text-right">Mark-up due</th>
                            <th class="px-3 py-2 text-left">Claim no</th>
                            <th class="px-3 py-2 text-right">Mark-up claimed</th>
                            <th class="px-3 py-2 text-right">Mark-up received</th>
                            <th class="px-3 py-2 text-right">Customer share paid</th>
                            <th class="px-3 py-2 text-right">Principal balance</th>
                            <th class="px-3 py-2 text-right">Mark-up receivable</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                        @foreach ($rows as $row)
                            <tr @class(['bg-green-50 dark:bg-green-900/20' => $row->type === 'repayment', 'font-semibold' => $row->type === 'opening'])>
                                <td class="px-3 py-1.5 whitespace-nowrap">{{ $date($row->date) }}</td>
                                <td class="px-3 py-1.5">
                                    {{ $row->description }}
                                    @if ($row->type === 'repayment' && $row->repayment->getKey() === $latestRepaymentId)
                                        @can('record aksic repayments')
                                            <form method="POST" action="{{ route('aksic-ledger.repayments.destroy', [$aksic, $row->repayment]) }}" class="inline"
                                                onsubmit="return confirm('Delete this repayment?')">
                                                @csrf
                                                @method('DELETE')
                                                <button class="ml-1 text-xs text-red-700 hover:underline">Delete</button>
                                            </form>
                                        @endcan
                                    @endif
                                </td>
                                <td class="px-3 py-1.5 text-right tabular-nums">{{ $money($row->principal_due) }}</td>
                                <td class="px-3 py-1.5 text-right tabular-nums">{{ $money($row->principal_paid) }}</td>
                                <td class="px-3 py-1.5 text-right tabular-nums">{{ $money($row->markup_due) }}</td>
                                <td class="px-3 py-1.5 whitespace-nowrap">
                                    @if ($row->claim_no)
                                        <span class="rounded px-1.5 py-0.5 text-xs {{ $claimBadge[$row->claim_status] ?? '' }}">{{ $row->claim_no }}</span>
                                    @endif
                                    @foreach ($row->rejected_claims as $rejected)
                                        <span class="text-xs text-red-700 line-through" title="Rejected claim">{{ $rejected }}</span>
                                    @endforeach
                                </td>
                                <td class="px-3 py-1.5 text-right tabular-nums">{{ $money($row->markup_claimed) }}</td>
                                <td class="px-3 py-1.5 text-right tabular-nums">{{ $money($row->markup_received) }}</td>
                                <td class="px-3 py-1.5 text-right tabular-nums">{{ $money($row->customer_paid) }}</td>
                                <td class="px-3 py-1.5 text-right tabular-nums">{{ number_format($row->principal_balance, 2) }}</td>
                                <td class="px-3 py-1.5 text-right tabular-nums">{{ number_format($row->markup_receivable, 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot class="bg-gray-50 text-sm font-bold dark:bg-gray-700">
                        <tr>
                            <td class="px-3 py-2" colspan="2">Total</td>
                            <td class="px-3 py-2 text-right tabular-nums">{{ number_format($totals['principal_scheduled'], 2) }}</td>
                            <td class="px-3 py-2 text-right tabular-nums">{{ number_format($totals['principal_paid'], 2) }}</td>
                            <td class="px-3 py-2 text-right tabular-nums">{{ number_format($totals['markup_scheduled'], 2) }}</td>
                            <td></td>
                            <td class="px-3 py-2 text-right tabular-nums">{{ number_format($totals['markup_claimed'], 2) }}</td>
                            <td class="px-3 py-2 text-right tabular-nums">{{ number_format($totals['markup_received'], 2) }}</td>
                            <td class="px-3 py-2 text-right tabular-nums">{{ number_format($totals['customer_paid'], 2) }}</td>
                            <td class="px-3 py-2 text-right tabular-nums">{{ number_format($totals['principal_balance'], 2) }}</td>
                            <td class="px-3 py-2 text-right tabular-nums">{{ number_format($totals['markup_receivable'], 2) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>
</x-app-layout>
