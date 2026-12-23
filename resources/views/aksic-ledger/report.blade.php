@php
    /**
     * AKSIC ledger reports (issue #238): upcoming schedule, overdue, claim
     * reconciliation. Data from App\Services\AksicScheduleReportService,
     * always limited to the user's office.
     */
    $n = fn ($value) => number_format((float) $value, 2);
    $d = fn ($value) => \App\Support\AksicDate::display($value);
    $input = fn ($value) => $value ? \App\Support\AksicDate::display($value, '') : '';
    $control = 'mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-100';
    $lbl = 'block text-sm font-medium text-gray-700 dark:text-gray-300';
    $th = 'px-3 py-2';
    $td = 'px-3 py-1.5';
    $card = 'overflow-x-auto bg-white shadow-lg dark:bg-gray-800 rounded';
    $h3 = 'border-b border-gray-200 px-6 py-3 text-sm font-bold uppercase tracking-wide text-green-800 dark:border-gray-700 dark:text-green-400';
    $caseLink = fn ($aksic) => $aksic ? '<a href="'.e(route('aksic-ledger.show', $aksic)).'" class="text-blue-700 hover:underline">'.e($aksic->application_no).'</a>' : '—';
@endphp

<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="$reports[$report]" :createRoute="null" createLabel="" :showSearch="false" :showRefresh="true" backRoute="reports.index">
            <x-urdu-help.button />
        </x-page-header>
    </x-slot>

    <x-aksic-help :page="\App\Support\AksicReports::keyForLedger($report)" />

    @include('aksics._ui-style')
    @include('aksics._grid-style')

    <div>
        <div class="max-w-7xl mx-auto mt-4 sm:px-6 lg:px-8 mb-4 space-y-4">
            <x-status-message />
            <x-validation-errors />

            @if (session('import_errors'))
                <div class="rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                    <ul class="list-disc pl-5">
                        @foreach (session('import_errors') as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if (config('aksic.excel_import'))
                @can('record aksic repayments')
                    <form method="POST" action="{{ route('aksic-ledger.repayments.import') }}" enctype="multipart/form-data"
                        class="flex flex-wrap items-end gap-4 bg-white p-4 shadow dark:bg-gray-800 sm:rounded-lg">
                        @csrf
                        <div>
                            <label class="{{ $lbl }}" for="file">Bulk customer repayments (.xlsx)</label>
                            <input id="file" type="file" name="file" accept=".xlsx" required class="mt-1 text-sm">
                        </div>
                        <x-button class="bg-blue-950 hover:bg-green-800">Upload repayments</x-button>
                        <a href="{{ route('aksic-ledger.repayments.template') }}" class="text-sm text-blue-700 hover:underline">Download template</a>
                    </form>
                @endcan
            @endif

            <form method="GET" action="{{ route(\App\Support\AksicReports::route(\App\Support\AksicReports::keyForLedger($report))) }}"
                class="grid grid-cols-1 items-end gap-4 bg-white p-6 shadow-lg dark:bg-gray-800 rounded md:grid-cols-4 lg:grid-cols-7">
                @if ($report === 'overdue')
                    <div>
                        <label class="{{ $lbl }}" for="as_of">As of (D.M.Y)</label>
                        <input id="as_of" type="text" name="as_of" value="{{ $input($filters['as_of']) }}" class="{{ $control }}">
                    </div>
                @else
                    <div>
                        <label class="{{ $lbl }}" for="date_from">{{ $report === 'upcoming' ? 'Due from' : 'Claim date from' }} (D.M.Y)</label>
                        <input id="date_from" type="text" name="date_from" value="{{ $input($filters['date_from']) }}" class="{{ $control }}">
                    </div>
                    <div>
                        <label class="{{ $lbl }}" for="date_to">{{ $report === 'upcoming' ? 'Due to' : 'Claim date to' }} (D.M.Y)</label>
                        <input id="date_to" type="text" name="date_to" value="{{ $input($filters['date_to']) }}" class="{{ $control }}">
                    </div>
                @endif
                @include('aksic-claims._filters', ['prefix' => '', 'values' => $filters])
                @if ($report === 'reconciliation')
                    <div>
                        <label class="{{ $lbl }}" for="status">Claim status</label>
                        <select id="status" name="status" class="{{ $control }}">
                            <option value="">All</option>
                            @foreach ($statuses as $status)
                                <option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ $status }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
                <div><x-button class="bg-blue-950 hover:bg-green-800">Show</x-button></div>
            </form>

            @if ($report === 'upcoming')
                <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
                    <div class="rounded-lg bg-white p-4 shadow dark:bg-gray-800"><p class="text-xs uppercase text-gray-500">Cases / instalments</p><p class="text-lg font-bold">{{ number_format($totals->cases) }} / {{ number_format($totals->installments) }}</p></div>
                    <div class="rounded-lg bg-white p-4 shadow dark:bg-gray-800"><p class="text-xs uppercase text-gray-500">Principal due (customers)</p><p class="text-lg font-bold tabular-nums">{{ $n($totals->principal_due) }}</p></div>
                    <div class="rounded-lg bg-white p-4 shadow dark:bg-gray-800"><p class="text-xs uppercase text-gray-500">Mark-up due</p><p class="text-lg font-bold tabular-nums">{{ $n($totals->markup_due) }}</p></div>
                    <div class="rounded-lg bg-white p-4 shadow dark:bg-gray-800"><p class="text-xs uppercase text-gray-500">Mark-up claimable (Government)</p><p class="text-lg font-bold tabular-nums text-green-800">{{ $n($totals->markup_claimable) }}</p></div>
                </div>
                <div class="{{ $card }}">
                    <table class="aksic-grid">
                        <thead class="bg-gray-50 text-xs uppercase text-gray-600 dark:bg-gray-700 dark:text-gray-300">
                            <tr>
                                <th class="{{ $th }} text-left">Due date</th>
                                <th class="{{ $th }} text-left">Case</th>
                                <th class="{{ $th }} text-left">Borrower</th>
                                <th class="{{ $th }} text-left">Branch</th>
                                <th class="{{ $th }} text-center">Inst.</th>
                                <th class="{{ $th }} text-right">Principal due</th>
                                <th class="{{ $th }} text-right">Mark-up due</th>
                                <th class="{{ $th }} text-right">Mark-up claimable</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                            @forelse ($rows as $row)
                                <tr>
                                    <td class="{{ $td }}">{{ $d($row->due_date) }}</td>
                                    <td class="{{ $td }}">{!! $caseLink($row->aksic) !!}</td>
                                    <td class="{{ $td }}">{{ $row->aksic?->name }}</td>
                                    <td class="{{ $td }}">{{ $row->aksic?->branch?->code }}</td>
                                    <td class="{{ $td }} text-center">{{ $row->installment_no }}</td>
                                    <td class="{{ $td }} text-right tabular-nums">{{ $n($row->installment_per_month) }}</td>
                                    <td class="{{ $td }} text-right tabular-nums">{{ $n($row->total_interest) }}</td>
                                    <td class="{{ $td }} text-right tabular-nums">{{ $n($row->markup_claimable) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="8" class="{{ $td }} text-center text-gray-500">No instalments due in this period.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                    <div class="p-4">{{ $rows->links() }}</div>
                </div>
            @elseif ($report === 'overdue')
                <div class="{{ $card }}">
                    <h3 class="{{ $h3 }}">Principal overdue from customers &mdash; Rs {{ $n($principal_total) }}</h3>
                    <table class="aksic-grid">
                        <thead class="bg-gray-50 text-xs uppercase text-gray-600 dark:bg-gray-700 dark:text-gray-300">
                            <tr>
                                <th class="{{ $th }} text-left">Case</th>
                                <th class="{{ $th }} text-left">Borrower</th>
                                <th class="{{ $th }} text-left">Account</th>
                                <th class="{{ $th }} text-left">Branch</th>
                                <th class="{{ $th }} text-right">Principal due to date</th>
                                <th class="{{ $th }} text-right">Principal repaid</th>
                                <th class="{{ $th }} text-right">Overdue</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                            @forelse ($principal as $case)
                                <tr>
                                    <td class="{{ $td }}">{!! $caseLink($case) !!}</td>
                                    <td class="{{ $td }}">{{ $case->name }}</td>
                                    <td class="{{ $td }}">{{ $case->account_no }}</td>
                                    <td class="{{ $td }}">{{ $case->branch?->code }}</td>
                                    <td class="{{ $td }} text-right tabular-nums">{{ $n($case->principal_due) }}</td>
                                    <td class="{{ $td }} text-right tabular-nums">{{ $n($case->principal_paid) }}</td>
                                    <td class="{{ $td }} text-right font-semibold tabular-nums text-red-700">{{ $n($case->principal_due - $case->principal_paid) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="{{ $td }} text-center text-gray-500">No principal overdue.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                    <div class="p-4">{{ $principal->links() }}</div>
                </div>

                <div class="{{ $card }}">
                    <h3 class="{{ $h3 }}">Mark-up past due, not yet claimed &mdash; {{ number_format($markup_totals->installments) }} instalments, Rs {{ $n($markup_totals->markup) }}</h3>
                    <table class="aksic-grid">
                        <thead class="bg-gray-50 text-xs uppercase text-gray-600 dark:bg-gray-700 dark:text-gray-300">
                            <tr>
                                <th class="{{ $th }} text-left">Due date</th>
                                <th class="{{ $th }} text-left">Case</th>
                                <th class="{{ $th }} text-left">Borrower</th>
                                <th class="{{ $th }} text-left">Branch</th>
                                <th class="{{ $th }} text-center">Inst.</th>
                                <th class="{{ $th }} text-right">Mark-up</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                            @forelse ($markup as $row)
                                <tr>
                                    <td class="{{ $td }}">{{ $d($row->due_date) }}</td>
                                    <td class="{{ $td }}">{!! $caseLink($row->aksic) !!}</td>
                                    <td class="{{ $td }}">{{ $row->aksic?->name }}</td>
                                    <td class="{{ $td }}">{{ $row->aksic?->branch?->code }}</td>
                                    <td class="{{ $td }} text-center">{{ $row->installment_no }}</td>
                                    <td class="{{ $td }} text-right tabular-nums">{{ $n($row->total_interest) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="{{ $td }} text-center text-gray-500">All past-due mark-up has been claimed.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                    <div class="p-4">{{ $markup->links() }}</div>
                </div>
            @else
                <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
                    <div class="rounded-lg bg-white p-4 shadow dark:bg-gray-800"><p class="text-xs uppercase text-gray-500">Claimed (lodged + settled)</p><p class="text-lg font-bold tabular-nums">{{ $n($totals->claimed) }}</p></div>
                    <div class="rounded-lg bg-white p-4 shadow dark:bg-gray-800"><p class="text-xs uppercase text-gray-500">Settled</p><p class="text-lg font-bold tabular-nums text-green-800">{{ $n($totals->settled) }}</p></div>
                    <div class="rounded-lg bg-white p-4 shadow dark:bg-gray-800"><p class="text-xs uppercase text-gray-500">Outstanding (lodged)</p><p class="text-lg font-bold tabular-nums text-amber-700">{{ $n($totals->outstanding) }}</p></div>
                    <div class="rounded-lg bg-white p-4 shadow dark:bg-gray-800"><p class="text-xs uppercase text-gray-500">Rejected</p><p class="text-lg font-bold tabular-nums text-red-700">{{ $n($totals->rejected) }}</p></div>
                </div>

                @foreach (['claims' => 'Per claim', 'cases' => 'Per case'] as $key => $title)
                    <div class="{{ $card }}">
                        <h3 class="{{ $h3 }}">{{ $title }}</h3>
                        <table class="aksic-grid">
                            <thead class="bg-gray-50 text-xs uppercase text-gray-600 dark:bg-gray-700 dark:text-gray-300">
                                <tr>
                                    @if ($key === 'claims')
                                        <th class="{{ $th }} text-left">Claim no</th>
                                        <th class="{{ $th }} text-left">Claim date</th>
                                        <th class="{{ $th }} text-left">Status</th>
                                        <th class="{{ $th }} text-right">Loans</th>
                                    @else
                                        <th class="{{ $th }} text-left">Case</th>
                                        <th class="{{ $th }} text-left">Borrower</th>
                                        <th class="{{ $th }} text-right">Claim lines</th>
                                    @endif
                                    <th class="{{ $th }} text-right">Claimed</th>
                                    <th class="{{ $th }} text-right">Settled</th>
                                    <th class="{{ $th }} text-right">Outstanding</th>
                                    <th class="{{ $th }} text-right">Rejected</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                                @forelse (${$key} as $row)
                                    <tr>
                                        @if ($key === 'claims')
                                            <td class="{{ $td }}"><a href="{{ route('aksic-claims.show', $row->id) }}" class="text-blue-700 hover:underline">{{ $row->claim_no }}</a></td>
                                            <td class="{{ $td }}">{{ $d($row->claim_date) }}</td>
                                            <td class="{{ $td }}">{{ $row->status }}</td>
                                            <td class="{{ $td }} text-right">{{ $row->loans }}</td>
                                        @else
                                            <td class="{{ $td }}"><a href="{{ route('aksic-ledger.show', $row->id) }}" class="text-blue-700 hover:underline">{{ $row->application_no }}</a></td>
                                            <td class="{{ $td }}">{{ $row->name }}</td>
                                            <td class="{{ $td }} text-right">{{ $row->claim_lines }}</td>
                                        @endif
                                        <td class="{{ $td }} text-right tabular-nums">{{ $n($row->claimed) }}</td>
                                        <td class="{{ $td }} text-right tabular-nums">{{ $n($row->settled) }}</td>
                                        <td class="{{ $td }} text-right tabular-nums">{{ $n($row->outstanding) }}</td>
                                        <td class="{{ $td }} text-right tabular-nums">{{ $n($row->rejected) }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="8" class="{{ $td }} text-center text-gray-500">No claims match.</td></tr>
                                @endforelse
                            </tbody>
                            @if (${$key}->isNotEmpty() || $unallocated)
                                <tfoot>
                                    @foreach (array_filter([\App\Services\AksicClaimService::UNALLOCATED_LABEL => $unallocated, 'Total (all pages)' => $totals]) as $label => $sum)
                                        <tr class="font-semibold">
                                            <td colspan="{{ $key === 'claims' ? 4 : 3 }}" class="{{ $td }}">{{ $label }}</td>
                                            <td class="{{ $td }} text-right tabular-nums">{{ $n($sum->claimed) }}</td>
                                            <td class="{{ $td }} text-right tabular-nums">{{ $n($sum->settled) }}</td>
                                            <td class="{{ $td }} text-right tabular-nums">{{ $n($sum->outstanding) }}</td>
                                            <td class="{{ $td }} text-right tabular-nums">{{ $n($sum->rejected) }}</td>
                                        </tr>
                                    @endforeach
                                </tfoot>
                            @endif
                        </table>
                        <div class="p-4">{{ ${$key}->links() }}</div>
                    </div>
                @endforeach
            @endif
        </div>
    </div>
</x-app-layout>
