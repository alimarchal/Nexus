<?php

namespace App\Http\Controllers;

use App\Models\Aksic;
use App\Models\AksicClaim;
use App\Models\AksicRepayment;
use App\Models\Branch;
use App\Models\District;
use App\Models\Region;
use App\Services\AksicLedgerService;
use App\Services\AksicRepaymentExcelService;
use App\Services\AksicScheduleReportService;
use App\Support\AksicDate;
use App\Support\AksicReports;
use App\Support\OfficeAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * AKSIC ledger for claimed cases (issue #238): per-case ledger (screen, print,
 * CSV), customer repayment entry (single and Excel bulk upload), and the
 * upcoming / overdue / claim reconciliation reports.
 */
class AksicLedgerController extends Controller implements HasMiddleware
{
    public const REPORTS = [
        'upcoming' => 'Upcoming schedule',
        'overdue' => 'Overdue',
        'reconciliation' => 'Claim reconciliation',
    ];

    public function __construct(
        private readonly AksicLedgerService $ledger,
        private readonly AksicScheduleReportService $reports,
        private readonly AksicRepaymentExcelService $repaymentExcel,
    ) {}

    /**
     * @return array<int, Middleware>
     */
    public static function middleware(): array
    {
        return [
            // report() is guarded on its routes (reports/aksic/...) by one permission per report.
            new Middleware('role_or_permission:view aksics', only: ['show', 'print', 'export']),
            new Middleware('role_or_permission:record aksic repayments', only: ['storeRepayment', 'destroyRepayment', 'repaymentTemplate', 'importRepayments']),
        ];
    }

    public function show(Aksic $aksic): View
    {
        $this->ensureVisible($aksic);
        $aksic->load(['branch:id,code,name', 'district:id,name']);
        $ledger = $this->ledger->forCase($aksic);
        $latestRepayment = $aksic->repayments()->orderByDesc('payment_date')->orderByDesc('id')->first();

        return view('aksic-ledger.show', [
            'aksic' => $aksic,
            'rows' => $ledger['rows'],
            'totals' => $ledger['totals'],
            'latestRepaymentId' => $latestRepayment?->getKey(),
            'modes' => AksicRepayment::MODES,
        ]);
    }

    /**
     * Standalone printable statement (browser print / save as PDF).
     */
    public function print(Aksic $aksic): View
    {
        $this->ensureVisible($aksic);
        $aksic->load(['branch:id,code,name', 'district:id,name']);
        $ledger = $this->ledger->forCase($aksic);

        return view('aksic-ledger.print', ['aksic' => $aksic] + $ledger);
    }

    /**
     * Ledger as CSV that opens in Excel.
     */
    public function export(Aksic $aksic): StreamedResponse
    {
        $this->ensureVisible($aksic);
        $ledger = $this->ledger->forCase($aksic);
        $filename = 'aksic-ledger-'.$aksic->application_no.'-'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($ledger): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Date', 'Particulars', 'Instalment #', 'Principal Due', 'Principal Paid (Customer)', 'Mark-up Due',
                'Claim No', 'Claim Status', 'Mark-up Claimed', 'Mark-up Received', 'Customer Share Paid', 'Principal Balance', 'Mark-up Receivable']);

            foreach ($ledger['rows'] as $row) {
                fputcsv($out, [
                    AksicDate::display($row->date, ''), $row->description, $row->installment_no,
                    round($row->principal_due, 2), round($row->principal_paid, 2), round($row->markup_due, 2),
                    $row->claim_no, $row->claim_status, round($row->markup_claimed, 2), round($row->markup_received, 2),
                    round($row->customer_paid, 2), $row->principal_balance, $row->markup_receivable,
                ]);
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function storeRepayment(Request $request, Aksic $aksic): RedirectResponse
    {
        $this->ensureVisible($aksic);
        abort_unless($aksic->status === 'Approved', 422, 'Repayments can only be recorded on an approved case.');

        $request->merge(['payment_date' => AksicDate::toDatabase($request->input('payment_date'))]);

        $validated = $request->validate([
            'payment_date' => ['required', 'date_format:Y-m-d'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999999'],
            'mode' => ['required', Rule::in(AksicRepayment::MODES)],
            'reference' => ['nullable', 'string', 'max:100'],
            'remarks' => ['nullable', 'string', 'max:2000'],
        ]);

        $repayment = $this->ledger->recordRepayment($aksic, $validated);

        return redirect()->route('aksic-ledger.show', $aksic)->with('success', sprintf(
            'Repayment of Rs %s recorded: principal %s, customer share %s.',
            number_format((float) $repayment->amount, 2),
            number_format((float) $repayment->principal_amount, 2),
            number_format((float) $repayment->customer_share_amount, 2),
        ));
    }

    public function destroyRepayment(Aksic $aksic, AksicRepayment $repayment): RedirectResponse
    {
        $this->ensureVisible($aksic);
        abort_unless($repayment->aksic_id === $aksic->getKey(), 404);
        abort_unless($this->ledger->isLatestRepayment($repayment), 422, 'Only the latest repayment of a case can be deleted.');

        $repayment->delete();

        return redirect()->route('aksic-ledger.show', $aksic)->with('success', 'Repayment deleted.');
    }

    public function repaymentTemplate(): BinaryFileResponse
    {
        abort_unless(config('aksic.excel_import'), 404);

        $template = $this->repaymentExcel->createTemplate();

        return response()->download($template['path'], $template['filename'])->deleteFileAfterSend();
    }

    public function importRepayments(Request $request): RedirectResponse
    {
        abort_unless(config('aksic.excel_import'), 404);

        $validated = $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx'],
        ]);

        $result = $this->repaymentExcel->import($validated['file'], OfficeAccess::branchIds($request->user()));

        return redirect()->route(AksicReports::route('overdue'))
            ->with('success', "{$result['imported']} repayments imported. {$result['skipped']} rows skipped.")
            ->with('import_errors', $result['errors']);
    }

    public function report(Request $request, string $report): View
    {
        abort_unless(array_key_exists($report, self::REPORTS), 404);

        $user = $request->user();
        $filters = [
            'district_id' => $request->integer('district_id') ?: null,
            'region_id' => $request->integer('region_id') ?: null,
            'branch_id' => $request->integer('branch_id') ?: null,
            'gender' => in_array($request->query('gender'), AksicClaim::GENDERS, true) ? $request->query('gender') : null,
        ];

        $data = match ($report) {
            'upcoming' => $this->reports->upcoming($filters += [
                'date_from' => $this->dateParam($request, 'date_from', now()->toDateString()),
                'date_to' => $this->dateParam($request, 'date_to', now()->addMonthNoOverflow()->endOfMonth()->toDateString()),
            ], $user),
            'overdue' => $this->reports->overdue($filters += [
                'as_of' => $this->dateParam($request, 'as_of', now()->toDateString()),
            ], $user),
            'reconciliation' => $this->reports->reconciliation($filters += [
                'date_from' => $this->dateParam($request, 'date_from', null),
                'date_to' => $this->dateParam($request, 'date_to', null),
                'status' => in_array($request->query('status'), AksicClaim::STATUSES, true) ? $request->query('status') : null,
            ], $user),
        };

        return view('aksic-ledger.report', [
            'report' => $report,
            'reports' => self::REPORTS,
            'filters' => $filters,
            'districts' => District::query()->orderBy('name')->get(['id', 'name']),
            'regions' => Region::query()->orderBy('name')->get(['id', 'name']),
            'branches' => OfficeAccess::scope(Branch::query(), $user, 'id')->orderBy('code')->get(['id', 'code', 'name']),
            'genders' => AksicClaim::GENDERS,
            'statuses' => AksicClaim::STATUSES,
        ] + $data);
    }

    private function dateParam(Request $request, string $key, ?string $default): ?string
    {
        $value = AksicDate::toDatabase($request->query($key));

        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : $default;
    }

    /**
     * A case outside the user's branch / region is treated as not found.
     */
    private function ensureVisible(Aksic $aksic): void
    {
        abort_unless(OfficeAccess::allowsBranch(request()->user(), $aksic->branch_id), 404);
    }
}
