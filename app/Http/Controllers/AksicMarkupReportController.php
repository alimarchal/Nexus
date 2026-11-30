<?php

namespace App\Http\Controllers;

use App\Services\AksicMarkupReportService;
use App\Support\AksicDate;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Reader\Html as HtmlReader;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Reports -> AKSIC -> Mark-up Quota & Utilisation pack (issue #236):
 * the six reports on screen, printable, and as PDF / Excel.
 */
class AksicMarkupReportController extends Controller implements HasMiddleware
{
    /**
     * Report number => title.
     *
     * @var array<int, string>
     */
    public const REPORTS = [
        1 => 'Quota Utilisation by Region & District',
        2 => 'District-wise Quota vs Utilisation by Category',
        3 => 'Fresh (75%) vs Existing (25%) Business as per MOU',
        4 => 'Disabled (2%) & Transgender (2%)',
        5 => 'Grand Total, All Categories',
        6 => 'Undisbursed Summary, Utilisation and Average Rate of Return',
    ];

    public function __construct(private readonly AksicMarkupReportService $reports) {}

    /**
     * @return array<int, Middleware>
     */
    public static function middleware(): array
    {
        return [
            new Middleware('role_or_permission:view reports'),
        ];
    }

    public function index(Request $request): View
    {
        return view('reports.aksic-markup.index', $this->viewData($request));
    }

    public function export(Request $request, string $format): Response|StreamedResponse
    {
        $data = $this->viewData($request);
        $filename = 'aksic-markup-quota-utilisation-'.$data['asOn']->format('Y-m-d');

        if ($format === 'pdf') {
            return Pdf::loadView('reports.aksic-markup.pdf', $data)
                ->setPaper('A4', 'landscape')
                ->download($filename.'.pdf');
        }

        $spreadsheet = new Spreadsheet;
        $reader = new HtmlReader;
        foreach (array_values($data['selected']) as $index => $number) {
            $html = view('reports.aksic-markup.excel', $data + ['number' => $number])->render();
            if ($index > 0) {
                $spreadsheet->createSheet();
            }
            $reader->setSheetIndex($index);
            $spreadsheet = $reader->loadFromString($html, $spreadsheet);
            $spreadsheet->getSheet($index)->setTitle('Report '.$number);
            foreach (range('A', 'L') as $column) {
                $spreadsheet->getSheet($index)->getColumnDimension($column)->setAutoSize(true);
            }
        }
        $spreadsheet->setActiveSheetIndex(0);

        return response()->streamDownload(function () use ($spreadsheet): void {
            (new Xlsx($spreadsheet))->save('php://output');
        }, $filename.'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /**
     * @return array<string, mixed>
     */
    private function viewData(Request $request): array
    {
        $validated = $request->validate([
            'as_on' => ['nullable', 'string'],
            'report' => ['nullable', 'integer', 'between:1,6'],
        ]);

        $asOnInput = AksicDate::toDatabase($validated['as_on'] ?? null);
        $asOn = is_string($asOnInput) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $asOnInput)
            ? CarbonImmutable::parse($asOnInput)
            : CarbonImmutable::today();

        $selected = isset($validated['report']) ? [(int) $validated['report']] : array_keys(self::REPORTS);

        return [
            'report' => $this->reports->build($request->user(), $asOn),
            'asOn' => $asOn,
            'selected' => $selected,
            'reportTitles' => self::REPORTS,
            'categories' => AksicMarkupReportService::CATEGORIES,
            'money' => fn (float|int $value): string => number_format(round((float) $value)),
            'pct' => fn (float|int $value): string => number_format((float) $value, 2).'%',
            'rate' => fn (float|int $used, float|int $quota, int $decimals = 2): string => $quota > 0 ? number_format($used / $quota * 100, $decimals).'%' : '—',
            'share' => fn (float|int $value): string => rtrim(rtrim(number_format((float) $value, 2), '0'), '.').'%',
        ];
    }
}
