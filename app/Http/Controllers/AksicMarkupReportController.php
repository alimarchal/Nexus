<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\District;
use App\Models\Region;
use App\Services\AksicMarkupReportService;
use App\Support\AksicDate;
use App\Support\AksicReports;
use App\Support\OfficeAccess;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Reader\Html as HtmlReader;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * AKSIC reports hub (reports/aksic) and the six Mark-up Quota & Utilisation
 * reports (issue #236), each on its own route with its own permission
 * (see App\Support\AksicReports; the routes carry the permission middleware).
 */
class AksicMarkupReportController extends Controller
{
    /**
     * Business nature filter: key => label.
     *
     * @var array<string, string>
     */
    public const NATURES = ['new' => 'Fresh (new business)', 'existing' => 'Existing business'];

    public function __construct(private readonly AksicMarkupReportService $reports) {}

    /**
     * Cards for every AKSIC report the user may open, grouped.
     */
    public function hub(Request $request): View
    {
        $visible = AksicReports::visibleTo($request->user());
        abort_if($visible === [], 403);

        $groups = collect(AksicReports::GROUPS)
            ->map(fn (array $group, string $key): array => $group + [
                'reports' => array_filter($visible, fn (array $report): bool => $report['group'] === $key),
            ])
            ->filter(fn (array $group): bool => $group['reports'] !== []);

        return view('reports.aksic.hub', ['groups' => $groups]);
    }

    public function show(Request $request, string $report): View
    {
        return view('reports.aksic-markup.index', $this->viewData($request, $report));
    }

    public function export(Request $request, string $format, string $report): Response|StreamedResponse
    {
        $data = $this->viewData($request, $report);
        $filename = 'aksic-'.$report.'-'.$data['asOn']->format('Y-m-d');

        if ($format === 'pdf') {
            return Pdf::loadView('reports.aksic-markup.pdf', $data)
                ->setPaper('A4', 'landscape')
                ->download($filename.'.pdf');
        }

        $html = view('reports.aksic-markup.excel', $data + ['number' => $data['number']])->render();
        $spreadsheet = (new HtmlReader)->loadFromString($html);
        $sheet = $spreadsheet->getActiveSheet()->setTitle('Report '.$data['number']);
        foreach (range('A', 'L') as $column) {
            $sheet->getColumnDimension($column)->setAutoSize(true);
        }

        return response()->streamDownload(function () use ($spreadsheet): void {
            (new Xlsx($spreadsheet))->save('php://output');
        }, $filename.'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /**
     * @return array<string, mixed>
     */
    private function viewData(Request $request, string $key): array
    {
        $definition = AksicReports::find($key);
        abort_unless($definition !== null && isset($definition['number']), 404);

        $user = $request->user();
        $allowed = $definition['filters'] ?? [];
        $branches = OfficeAccess::scope(Branch::query(), $user, 'id')->orderBy('code')->get(['id', 'code', 'name']);

        $validated = $request->validate([
            'filter' => ['nullable', 'array'],
            'filter.as_on' => ['nullable', 'string'],
            'filter.region_id' => ['nullable', 'integer', Rule::exists('regions', 'id')],
            'filter.district_id' => ['nullable', 'integer', Rule::exists('districts', 'id')],
            'filter.branch_id' => ['nullable', 'integer', Rule::in($branches->pluck('id')->all())],
            'filter.category' => ['nullable', Rule::in(array_keys(AksicMarkupReportService::CATEGORIES))],
            'filter.nature' => ['nullable', Rule::in(array_keys(self::NATURES))],
        ]);
        $input = $validated['filter'] ?? [];

        $asOnInput = AksicDate::toDatabase($input['as_on'] ?? null);
        $asOn = is_string($asOnInput) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $asOnInput)
            ? CarbonImmutable::parse($asOnInput)
            : CarbonImmutable::today();

        // Only the filters that apply to this report are used.
        $filters = array_filter([
            'region_id' => in_array('region', $allowed, true) ? ($input['region_id'] ?? null) : null,
            'district_id' => in_array('district', $allowed, true) ? ($input['district_id'] ?? null) : null,
            'branch_id' => in_array('branch', $allowed, true) ? ($input['branch_id'] ?? null) : null,
            'category' => in_array('category', $allowed, true) ? ($input['category'] ?? null) : null,
            'nature' => in_array('nature', $allowed, true) ? ($input['nature'] ?? null) : null,
        ], fn ($value): bool => $value !== null && $value !== '');

        $regions = Region::query()->orderBy('name')->get(['id', 'name']);
        $districts = District::query()->orderBy('name')->get(['id', 'name']);
        $categories = AksicMarkupReportService::CATEGORIES;

        return [
            'key' => $key,
            'definition' => $definition,
            'number' => $definition['number'],
            'report' => $this->reports->build($user, $asOn, $filters),
            'asOn' => $asOn,
            'filters' => $filters,
            'allowedFilters' => $allowed,
            'filterSummary' => $this->filterSummary($filters, $regions, $districts, $branches, $categories),
            'regions' => $regions,
            'districts' => $districts,
            'branches' => $branches,
            'natures' => self::NATURES,
            // With a category filter only that category's rows are shown.
            'categories' => isset($filters['category']) ? array_intersect_key($categories, [$filters['category'] => true]) : $categories,
            'money' => fn (float|int $value): string => number_format(round((float) $value)),
            'pct' => fn (float|int $value): string => number_format((float) $value, 2).'%',
            'rate' => fn (float|int $used, float|int $quota, int $decimals = 2): string => $quota > 0 ? number_format($used / $quota * 100, $decimals).'%' : '—',
            'share' => fn (float|int $value): string => rtrim(rtrim(number_format((float) $value, 2), '0'), '.').'%',
        ];
    }

    /**
     * "Region: Mirpur · Category: Female" for the report heading and exports.
     *
     * @param  array<string, mixed>  $filters
     * @param  iterable<int, Region>  $regions
     * @param  iterable<int, District>  $districts
     * @param  iterable<int, Branch>  $branches
     * @param  array<string, array{0: string, 1: string}>  $categories
     */
    private function filterSummary(array $filters, $regions, $districts, $branches, array $categories): ?string
    {
        $parts = array_filter([
            isset($filters['region_id']) ? 'Region: '.collect($regions)->firstWhere('id', (int) $filters['region_id'])?->name : null,
            isset($filters['district_id']) ? 'District: '.collect($districts)->firstWhere('id', (int) $filters['district_id'])?->name : null,
            isset($filters['branch_id']) ? 'Branch: '.(($b = collect($branches)->firstWhere('id', (int) $filters['branch_id'])) ? $b->code.' '.$b->name : '') : null,
            isset($filters['category']) ? 'Category: '.$categories[$filters['category']][0] : null,
            isset($filters['nature']) ? 'Business: '.self::NATURES[$filters['nature']] : null,
        ]);

        return $parts === [] ? null : implode(' · ', $parts);
    }
}
