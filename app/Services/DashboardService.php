<?php

namespace App\Services;

use App\Models\AccountOpeningRequest;
use App\Models\Aksic;
use App\Models\AksicBudget;
use App\Models\AppSetting;
use App\Models\Branch;
use App\Models\Division;
use App\Models\FileManagementSystem;
use App\Models\FileManagementTransfer;
use App\Models\HeadOffice;
use App\Models\Region;
use App\Models\User;
use App\Support\Database\Sql;
use App\Support\OfficeAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Figures for the home dashboard, always limited to what the user may see:
 *
 *   AKSIC            -> OfficeAccess (own branch / own region / every branch with "view all aksic cases")
 *   File management  -> FileManagementSystem::visibleTo (the user's own office unit)
 *   Account opening  -> AccountOpeningRequest::visibleTo (own branch / region; head office all)
 *
 * Each section needs its module view permission AND its dashboard permission
 * (SECTION_PERMISSIONS), so a role can use a module without seeing it here.
 *
 * Everything is aggregated in SQL (no row loading) and cached for a minute per
 * visibility scope; AKSIC figures refresh at once when a case changes.
 */
class DashboardService
{
    public const MONTHS = 12;

    /** @var array<string, array{0: string, 1: string}> section => [module permission, dashboard permission] */
    public const SECTION_PERMISSIONS = [
        'aksic' => ['view aksics', 'view aksic dashboard'],
        'files' => ['view file management systems', 'view file management dashboard'],
        'account_openings' => ['view account openings', 'view account opening dashboard'],
    ];

    public const ORDER_SETTING_KEY = 'dashboard.section_order';

    /** Tab order when nobody changed it on Settings > Dashboard order. */
    public const DEFAULT_ORDER = ['aksic', 'account_openings', 'files'];

    /** @var array<string, array{0: string, 1: string}> section => [URL slug, page title] of its own dashboard page */
    public const SECTION_PAGES = [
        'aksic' => ['aksic', 'AKSIC dashboard'],
        'files' => ['file-management', 'File management dashboard'],
        'account_openings' => ['account-opening', 'Account opening dashboard'],
    ];

    /** Account opening statuses in display order. */
    public const AOF_STATUSES = [
        'draft' => 'Draft',
        'submitted' => 'With branch checker',
        'under_review' => 'Under review',
        'approved' => 'Approved',
        'rejected' => 'Returned',
        'declined' => 'Declined',
    ];

    /** Days a request needs from submission to approval, as chart buckets. */
    public const TURNAROUND_BUCKETS = [
        'same_day' => 'Same day',
        'one_to_two' => '1-2 days',
        'three_to_seven' => '3-7 days',
        'over_week' => 'Over a week',
    ];

    /** Core banking posting states of approved requests, in display order. */
    public const CBS_STATES = [
        'not_sent' => 'Not yet sent',
        'sent' => 'Sent',
        'acknowledged' => 'Acknowledged',
        'failed' => 'Failed',
    ];

    public function __construct(private readonly AksicBudgetService $budgets, private readonly AksicProgrammeService $programme) {}

    /**
     * @param  array<string, mixed>  $filters  region_id / district_id picked on the page
     * @return array<string, mixed>|null null when the user may not view AKSIC cases
     */
    public function aksic(User $user, array $filters = []): ?array
    {
        if (! $this->shows($user, 'aksic')) {
            return null;
        }

        $workflow = $this->aksicWorkflow($user);
        $filters = $this->programme->filters($filters);

        return $workflow + [
            'programme' => $this->programme->dashboard($user, $filters),
            'filter_options' => $this->programme->options($user),
        ];
    }

    /**
     * Applications / approval figures (pending cases, budget, quota mix).
     *
     * @return array<string, mixed>
     */
    private function aksicWorkflow(User $user): array
    {
        $office = OfficeAccess::for($user);
        $canBudget = $office['level'] === OfficeAccess::ALL && $user->can('view aksic budget');
        $key = 'dashboard:aksic:v1:'.Cache::get(Aksic::STATS_VERSION_KEY, 0).':'.md5(json_encode([$office['branch_ids'], $canBudget]));

        return Cache::remember($key, 60, function () use ($user, $office, $canBudget): array {
            $scoped = fn (): Builder => OfficeAccess::scope(Aksic::query(), $user);

            $totals = $scoped()->toBase()->selectRaw("
                    count(*) as cases,
                    sum(case when status = 'Pending' then 1 else 0 end) as pending,
                    sum(case when status = 'Approved' then 1 else 0 end) as approved,
                    sum(case when status = 'Approved' then principal_amount else 0 end) as principal,
                    sum(case when status = 'Approved' then total_interest else 0 end) as markup,
                    sum(case when quota = 'Female' then 1 else 0 end) as female
                ")->first();

            $breakdownBy = match ($office['level']) {
                OfficeAccess::ALL => 'district',
                OfficeAccess::REGION => 'branch',
                default => 'category',
            };

            return [
                'office' => $office,
                'totals' => [
                    'cases' => (int) $totals->cases,
                    'pending' => (int) $totals->pending,
                    'approved' => (int) $totals->approved,
                    'principal' => round((float) $totals->principal, 2),
                    'markup' => round((float) $totals->markup, 2),
                    'female_share' => $totals->cases ? round($totals->female / $totals->cases * 100, 1) : 0.0,
                ],
                'monthly' => $this->monthly($scoped(), 'created_at', 'Approved'),
                'quota' => $this->quotaMix($scoped()),
                'breakdown_by' => $breakdownBy,
                'breakdown' => $this->aksicBreakdown($scoped(), $breakdownBy),
                // Plain arrays: the cache store does not unserialize model objects.
                'recent_pending' => $scoped()->with('branch:id,code')->where('status', 'Pending')
                    ->latest()->orderByDesc('id')->limit(6)
                    ->get(['id', 'application_no', 'name', 'branch_id', 'principal_amount', 'quota', 'created_at'])
                    ->map(fn (Aksic $case) => [
                        'url' => route('aksic.show', $case).'?nav=pending',
                        'name' => $case->name,
                        'application_no' => $case->application_no,
                        'branch' => $case->branch?->code,
                        'quota' => $case->quota,
                        'amount' => (float) $case->principal_amount,
                        'date' => $case->created_at?->format('d.m.Y'),
                    ])->all(),
                'budget' => $canBudget ? $this->budgetSummary() : null,
            ];
        });
    }

    /**
     * @return array<string, mixed>|null null when the user may not view files
     */
    public function files(User $user): ?array
    {
        if (! $this->shows($user, 'files')) {
            return null;
        }

        $unit = $this->orgUnit($user);
        $key = 'dashboard:files:v1:'.md5(json_encode($unit));

        return Cache::remember($key, 60, function () use ($user, $unit): array {
            $scoped = fn (): Builder => FileManagementSystem::query()->visibleTo($user);

            $totals = $scoped()->toBase()->selectRaw('
                    count(*) as files,
                    sum(case when '.Sql::isTrue('is_archived').' then 1 else 0 end) as archived
                ')->first();
            $monthStart = now()->startOfMonth();

            $incoming = FileManagementTransfer::query()->where('status', 'pending')
                ->when($unit !== 'all', fn ($q) => $unit === null
                    ? $q->whereRaw('1 = 0')
                    : $q->where('destination_fileable_type', $unit[0])->where('destination_fileable_id', $unit[1]));
            $outgoing = FileManagementTransfer::query()->where('status', 'pending')
                ->whereIn('file_management_system_id', $scoped()->select('id'));

            return [
                'unit_label' => $this->unitLabel($user, $unit),
                'totals' => [
                    'files' => (int) $totals->files,
                    'archived' => (int) $totals->archived,
                    'active' => (int) $totals->files - (int) $totals->archived,
                    'this_month' => $scoped()->where('created_at', '>=', $monthStart)->count(),
                    'pages' => (int) DB::table('media')
                        ->where('model_type', (new FileManagementSystem)->getMorphClass())
                        ->whereIn('model_id', $scoped()->select('id'))->count(),
                    'incoming' => $incoming->count(),
                    'outgoing' => $outgoing->count(),
                ],
                'monthly' => $this->monthly($scoped(), 'created_at', null),
                'categories' => $scoped()->toBase()
                    ->leftJoin('file_categories', 'file_categories.id', '=', 'file_management_systems.file_category_id')
                    ->selectRaw("coalesce(file_categories.category_name, 'Uncategorised') as label, count(*) as total")
                    ->groupBy('label')->orderByDesc('total')->limit(8)
                    ->pluck('total', 'label')->map(fn ($v) => (int) $v)->all(),
                'recent' => $scoped()->with('fileCategory:id,category_name')->latest()->orderByDesc('id')->limit(6)
                    ->get(['id', 'digital_id', 'file_no', 'title', 'file_category_id', 'is_archived', 'document_date', 'created_at'])
                    ->map(fn (FileManagementSystem $file) => [
                        'url' => route('file-management-systems.show', $file),
                        'title' => $file->title ?: $file->file_no,
                        'digital_id' => $file->digital_id,
                        'category' => $file->fileCategory?->category_name ?? 'Uncategorised',
                        'archived' => (bool) $file->is_archived,
                        'date' => $file->document_date?->format('d.m.Y'),
                    ])->all(),
            ];
        });
    }

    /**
     * @return array<string, mixed>|null null when the section is not allowed
     */
    public function accountOpenings(User $user): ?array
    {
        if (! $this->shows($user, 'account_openings')) {
            return null;
        }

        [$level, $label] = $this->aofScope($user);
        // Keyed on exactly what visibleTo() shows: the branch list, plus the user for the requests referred to them
        // and for their own unsubmitted drafts.
        $branchIds = AccountOpeningRequest::branchIdsVisibleTo($user);
        $key = 'dashboard:aof:v5:'.md5(json_encode([$level, $branchIds ?? 'all', $user->id]));

        return Cache::remember($key, 60, function () use ($user, $level, $label): array {
            $scoped = fn (): Builder => AccountOpeningRequest::query()->visibleTo($user);

            $byStatus = $scoped()->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
            $status = collect(self::AOF_STATUSES)->map(fn ($l, $key) => (int) ($byStatus[$key] ?? 0))->all();
            $forms = $scoped()->toBase()->selectRaw('aof_form_type, count(*) as total')->groupBy('aof_form_type')->pluck('total', 'aof_form_type');

            // Correlated sub-selects instead of joins: visibleTo() filters on an
            // unqualified branch_id, which a join would make ambiguous.
            $breakdownBy = $level === 'branch' ? 'category' : 'branch';
            $labelSql = $breakdownBy === 'branch'
                ? '(select branches.code from branches where branches.id = account_opening_requests.branch_id)'
                : '(select customer_categories.name from customers join customer_categories on customer_categories.id = customers.customer_category_id where customers.id = account_opening_requests.customer_id)';

            $pipeline = $this->aofPipeline($scoped());
            $opened = $this->openedAccounts($scoped());

            return [
                'label' => $label,
                'totals' => [
                    'requests' => array_sum($status),
                    'in_progress' => $status['draft'],
                    'awaiting' => $status['submitted'] + $status['under_review'],
                    'approved' => $status['approved'],
                    'rejected' => $status['rejected'],
                    'this_month' => $scoped()->where('request_date', '>=', now()->startOfMonth()->toDateString())->count(),
                    'individual' => (int) ($forms[AccountOpeningRequest::FORM_INDIVIDUAL] ?? 0),
                    'entity' => (int) ($forms[AccountOpeningRequest::FORM_ENTITY] ?? 0),
                    'avg_turnaround_days' => $pipeline['avg_turnaround_days'],
                    'first_time_right' => $pipeline['first_time_right'],
                    'cbs_acknowledged' => $pipeline['cbs']['acknowledged'],
                    'initial_deposits' => $opened['deposits'],
                ],
                'status' => $status,
                'monthly' => $this->monthly($scoped(), 'request_date', 'approved'),
                'daily' => $this->daily($scoped(), 'request_date', 30),
                'funnel' => $pipeline['funnel'],
                'turnaround' => $pipeline['turnaround'],
                'cbs' => $pipeline['cbs'],
                'editions' => [
                    'Digital form' => (int) $scoped()->where('form_edition', AccountOpeningRequest::EDITION_NEW)->count(),
                    'Paper form' => (int) $scoped()->where('form_edition', AccountOpeningRequest::EDITION_OLD)->count(),
                ],
                'risk' => $scoped()->toBase()->whereNotNull('risk_category_id')
                    ->selectRaw("coalesce((select risk_categories.name from risk_categories where risk_categories.id = account_opening_requests.risk_category_id), 'Not set') as label,
                        coalesce((select risk_categories.level from risk_categories where risk_categories.id = account_opening_requests.risk_category_id), 0) as risk_level,
                        count(*) as total")
                    ->groupBy('label', 'risk_level')->orderBy('risk_level')->orderBy('label')->limit(8)
                    ->pluck('total', 'label')->map(fn ($v) => (int) $v)->all(),
                'account_classes' => $opened['classes'],
                'services' => $opened['services'],
                'opened_accounts' => $opened['accounts'],
                'breakdown_by' => $breakdownBy,
                'breakdown' => $scoped()->toBase()
                    ->selectRaw("coalesce({$labelSql}, 'Not set') as label,
                        sum(case when status = 'approved' then 1 else 0 end) as approved,
                        sum(case when status <> 'approved' then 1 else 0 end) as open_count,
                        count(*) as total")
                    ->groupBy('label')->orderByDesc('total')->limit(10)->get()
                    ->map(fn ($r) => ['label' => (string) $r->label, 'approved' => (int) $r->approved, 'pending' => (int) $r->open_count])
                    ->all(),
                'products' => $scoped()->toBase()->where('status', 'approved')->whereNotNull('account_id')
                    ->selectRaw("coalesce((select account_products.name from accounts join account_products on account_products.id = accounts.account_product_id where accounts.id = account_opening_requests.account_id), 'Other') as label, count(*) as total")
                    ->groupBy('label')->orderByDesc('total')->limit(8)
                    ->pluck('total', 'label')->map(fn ($v) => (int) $v)->all(),
                // Plain arrays: the cache store does not unserialize model objects.
                'awaiting' => $scoped()->whereIn('status', ['submitted', 'under_review'])
                    ->with(['branch:id,code', 'customer.individual:id,customer_id,full_name', 'customer.organization:id,customer_id,business_name'])
                    ->latest('request_date')->orderByDesc('id')->limit(6)
                    ->get(['id', 'request_number', 'aof_form_type', 'branch_id', 'customer_id', 'request_date', 'status'])
                    ->map(fn (AccountOpeningRequest $r) => [
                        'url' => route('account-openings.show', $r),
                        'number' => $r->request_number,
                        'name' => $r->customer?->individual?->full_name ?? $r->customer?->organization?->business_name ?? 'Customer not entered',
                        'branch' => $r->branch?->code,
                        'form' => $r->aof_form_type === AccountOpeningRequest::FORM_ENTITY ? 'Entity' : 'Individual',
                        'status' => self::AOF_STATUSES[$r->status] ?? $r->status,
                        'date' => $r->request_date?->format('d.m.Y'),
                    ])->all(),
            ];
        });
    }

    /**
     * Whether a dashboard section is shown:
     *   - module view permission AND the section's dashboard permission
     *     (migration 2026_09_23_000004_seed_access_permissions), and
     *   - the user has something to see in it: an office (branch / region /
     *     ...) or bank-wide access. A user with the permission but no office
     *     posting gets no section rather than a section of zeros.
     */
    public function shows(User $user, string $section): bool
    {
        [$module, $dashboard] = self::SECTION_PERMISSIONS[$section];

        if (! $user->can($module) || ! $this->hasDashboardPermission($user, $dashboard)) {
            return false;
        }

        return match ($section) {
            'aksic' => OfficeAccess::for($user)['level'] !== OfficeAccess::NONE,
            'files' => self::isSuperAdmin($user) || FileManagementSystem::officeUnitOf($user) !== null,
            'account_openings' => $this->aofScope($user)[0] !== 'none',
            default => false,
        };
    }

    /**
     * The section's dashboard permission. Until migration 2026_09_23_000004_seed_access_permissions has
     * created it, it does not exist yet and the module permission alone
     * decides, so nobody loses the dashboard just because a migration is pending.
     */
    private function hasDashboardPermission(User $user, string $permission): bool
    {
        if (self::isSuperAdmin($user)) {
            return true;
        }

        return rescue(fn () => $user->hasPermissionTo($permission), fn () => true, false);
    }

    /**
     * Sections this user sees, in page order.
     *
     * @return array<int, string>
     */
    public function sectionsFor(User $user): array
    {
        $allowed = array_filter(
            array_keys(self::SECTION_PERMISSIONS),
            fn (string $section) => $this->shows($user, $section)
        );

        return array_values(array_filter(self::sectionOrder(), fn (string $section) => in_array($section, $allowed, true)));
    }

    /**
     * The saved tab order (every section exactly once; unknown or missing keys are fixed up).
     *
     * @return array<int, string>
     */
    public static function sectionOrder(): array
    {
        $saved = array_filter(explode(',', (string) AppSetting::value(self::ORDER_SETTING_KEY, '')));
        $valid = array_values(array_unique(array_filter($saved, fn (string $key) => isset(self::SECTION_PERMISSIONS[$key]))));

        return array_values(array_merge($valid, array_diff(self::DEFAULT_ORDER, $valid)));
    }

    /**
     * @param  array<int, string>  $order
     */
    public static function saveSectionOrder(array $order, ?User $user = null): void
    {
        $valid = array_values(array_unique(array_filter($order, fn (string $key) => isset(self::SECTION_PERMISSIONS[$key]))));

        AppSetting::put(self::ORDER_SETTING_KEY, implode(',', array_merge($valid, array_diff(self::DEFAULT_ORDER, $valid))), user: $user);
    }

    /**
     * Each dashboard the user may open (section => label and URL), for the tab strip.
     *
     * @return array<string, array{label: string, url: string}>
     */
    public function tabsFor(User $user): array
    {
        $tabs = [];
        foreach ($this->sectionsFor($user) as $section) {
            [$slug, $title] = self::SECTION_PAGES[$section];
            $tabs[$section] = ['label' => str_replace(' dashboard', '', $title), 'url' => route('dashboard.section', $slug)];
        }

        return $tabs;
    }

    /**
     * The section key behind a dashboard page's URL slug, or null.
     */
    public static function sectionForSlug(string $slug): ?string
    {
        foreach (self::SECTION_PAGES as $section => [$pageSlug]) {
            if ($pageSlug === $slug) {
                return $section;
            }
        }

        return null;
    }

    /**
     * The dashboard is shown only to users who have at least one module on it
     * (and the "view dashboard" permission); super admin always sees it.
     */
    public function isVisibleTo(?User $user): bool
    {
        if (! $user) {
            return false;
        }
        if (self::isSuperAdmin($user)) {
            return true;
        }

        return $user->can('view dashboard') && $this->sectionsFor($user) !== [];
    }

    /**
     * Where to send someone who cannot see the dashboard (e.g. after login):
     * the first module they can open, otherwise their profile.
     */
    public function landingUrl(User $user): string
    {
        foreach ([
            'view aksics' => 'aksic.index',
            'view account openings' => 'account-openings.index',
            'view file management systems' => 'file-management-systems.index',
        ] as $permission => $route) {
            if ($user->can($permission)) {
                return route($route);
            }
        }

        return route('profile.show');
    }

    public static function isSuperAdmin(User $user): bool
    {
        return $user->is_super_admin === 'Yes' || $user->hasRole('super-admin');
    }

    /**
     * Same rule as AccountOpeningRequest::visibleTo, for the label and cache key.
     *
     * @return array{0: string, 1: string}
     */
    private function aofScope(User $user): array
    {
        if (AccountOpeningRequest::seesAllBranches($user)) {
            return ['all', 'All branches'];
        }
        // The region wins over the branch, as in AccountOpeningRequest::branchIdsVisibleTo().
        if ($user->hasRole('region') && $user->region_id) {
            return ['region', 'Region: '.($user->region?->name ?? '#'.$user->region_id)];
        }
        if ($user->hasRole('branch') && $user->branch_id) {
            return ['branch', 'Branch: '.trim(($user->branch?->code ?? '').' - '.($user->branch?->name ?? ''), ' -')];
        }
        // A Regional Officer: the region on their profile or the region desks they work at.
        $regionIds = $user->branch_id ? [] : AccountOpeningRequest::regionIdsOf($user);
        if ($regionIds !== []) {
            return ['region', 'Region: '.Region::query()->whereIn('id', $regionIds)->orderBy('name')->pluck('name')->implode(', ')];
        }

        return ['none', 'No office set'];
    }

    /**
     * Last 12 months (oldest first), counts per month; with $approvedStatus also
     * the count in that status, so both series share one axis.
     *
     * @return array{labels: array<int, string>, total: array<int, int>, approved?: array<int, int>}
     */
    private function monthly(Builder $query, string $column, ?string $approvedStatus): array
    {
        $approved = $approvedStatus !== null;
        $from = now()->startOfMonth()->subMonths(self::MONTHS - 1);
        $month = Sql::yearMonth($column);

        $rows = $query->toBase()->where($column, '>=', $from)
            ->selectRaw("{$month} as ym, count(*) as total".($approved ? ', sum(case when status = ? then 1 else 0 end) as approved' : ''), $approved ? [$approvedStatus] : [])
            ->groupBy('ym')->get()->keyBy('ym');

        $out = ['labels' => [], 'total' => []] + ($approved ? ['approved' => []] : []);
        for ($i = 0; $i < self::MONTHS; $i++) {
            $m = $from->copy()->addMonths($i);
            $row = $rows->get($m->format('Y-m'));
            $out['labels'][] = $m->format('M y');
            $out['total'][] = (int) ($row->total ?? 0);
            if ($approved) {
                $out['approved'][] = (int) ($row->approved ?? 0);
            }
        }

        return $out;
    }

    /**
     * Requests per day for the last $days days (oldest first).
     *
     * @return array{labels: array<int, string>, total: array<int, int>}
     */
    private function daily(Builder $query, string $column, int $days): array
    {
        $from = now()->startOfDay()->subDays($days - 1);
        $day = Sql::date($column);

        $rows = $query->toBase()->where($column, '>=', $from->toDateString())
            ->selectRaw("{$day} as d, count(*) as total")
            ->groupBy('d')->pluck('total', 'd');

        $out = ['labels' => [], 'total' => []];
        for ($i = 0; $i < $days; $i++) {
            $date = $from->copy()->addDays($i);
            $out['labels'][] = $date->format('d M');
            $out['total'][] = (int) ($rows[$date->format('Y-m-d')] ?? 0);
        }

        return $out;
    }

    /**
     * How requests move through the workflow: the stage funnel, the days from
     * submission to approval, how many went through without being returned,
     * and where approved requests stand with core banking.
     *
     * @return array{
     *     funnel: array<string, int>,
     *     turnaround: array<string, int>,
     *     avg_turnaround_days: float|null,
     *     first_time_right: float|null,
     *     cbs: array<string, int>
     * }
     */
    private function aofPipeline(Builder $query): array
    {
        $days = Sql::daysBetween('submitted_at', 'approved_at');
        $timed = "status = 'approved' and submitted_at is not null and approved_at is not null";

        $row = $query->toBase()->selectRaw("
                count(*) as started,
                sum(case when submitted_at is not null then 1 else 0 end) as submitted,
                sum(case when verified_at is not null or status = 'approved' then 1 else 0 end) as verified,
                sum(case when status = 'approved' then 1 else 0 end) as approved,
                sum(case when status = 'approved' and cbs_status = 'acknowledged' then 1 else 0 end) as posted,
                sum(case when submitted_at is not null and coalesce(return_count, 0) = 0 then 1 else 0 end) as clean,
                sum(case when {$timed} then {$days} else 0 end) as total_days,
                sum(case when {$timed} then 1 else 0 end) as timed,
                sum(case when {$timed} and {$days} < 1 then 1 else 0 end) as same_day,
                sum(case when {$timed} and {$days} >= 1 and {$days} < 3 then 1 else 0 end) as one_to_two,
                sum(case when {$timed} and {$days} >= 3 and {$days} < 8 then 1 else 0 end) as three_to_seven,
                sum(case when {$timed} and {$days} >= 8 then 1 else 0 end) as over_week,
                sum(case when status = 'approved' and (cbs_status is null or cbs_status = 'pending') then 1 else 0 end) as cbs_not_sent,
                sum(case when status = 'approved' and cbs_status = 'sent' then 1 else 0 end) as cbs_sent,
                sum(case when status = 'approved' and cbs_status = 'acknowledged' then 1 else 0 end) as cbs_acknowledged,
                sum(case when status = 'approved' and cbs_status = 'failed' then 1 else 0 end) as cbs_failed
            ")->first();

        $submitted = (int) $row->submitted;
        $timed = (int) $row->timed;

        return [
            'funnel' => [
                'Started' => (int) $row->started,
                'Submitted' => $submitted,
                'Verified' => (int) $row->verified,
                'Approved' => (int) $row->approved,
                'Posted to core banking' => (int) $row->posted,
            ],
            'turnaround' => collect(self::TURNAROUND_BUCKETS)->mapWithKeys(fn ($label, $key) => [$label => (int) $row->{$key}])->all(),
            'avg_turnaround_days' => $timed > 0 ? round((float) $row->total_days / $timed, 1) : null,
            'first_time_right' => $submitted > 0 ? round((int) $row->clean / $submitted * 100, 1) : null,
            'cbs' => collect(self::CBS_STATES)->mapWithKeys(fn ($label, $key) => [$key => (int) $row->{'cbs_'.$key}])->all(),
        ];
    }

    /**
     * The accounts behind approved requests: how many, by class (current,
     * saving, term), the initial deposits and how many took each service.
     *
     * @return array{accounts: int, deposits: float, classes: array<string, int>, services: array<string, int>}
     */
    private function openedAccounts(Builder $query): array
    {
        $accountIds = $query->where('status', 'approved')->whereNotNull('account_id')->select('account_id');
        $accounts = fn () => DB::table('accounts')->whereNull('deleted_at')->whereIn('id', (clone $accountIds));

        $row = $accounts()->selectRaw('
                count(*) as accounts,
                coalesce(sum(initial_deposit), 0) as deposits,
                sum(case when account_class = \'current\' then 1 else 0 end) as current_count,
                sum(case when account_class = \'saving\' then 1 else 0 end) as saving_count,
                sum(case when account_class = \'term\' then 1 else 0 end) as term_count,
                sum(case when '.Sql::isTrue('sms_alerts_subscribed').' then 1 else 0 end) as sms,
                sum(case when '.Sql::isTrue('digital_channels_opted').' then 1 else 0 end) as digital
            ')->first();

        $withCard = DB::table('account_debit_cards')->whereIn('account_id', $accounts()->select('id'))->distinct()->count('account_id');
        $withCheques = DB::table('account_cheque_books')->whereIn('account_id', $accounts()->select('id'))
            ->whereRaw(Sql::isTrue('is_required'))->distinct()->count('account_id');

        return [
            'accounts' => (int) $row->accounts,
            'deposits' => round((float) $row->deposits, 2),
            'classes' => array_filter([
                'Current' => (int) $row->current_count,
                'Saving' => (int) $row->saving_count,
                'Term deposit' => (int) $row->term_count,
            ]),
            'services' => [
                'SMS alerts' => (int) $row->sms,
                'Digital banking' => (int) $row->digital,
                'Debit card' => (int) $withCard,
                'Cheque book' => (int) $withCheques,
            ],
        ];
    }

    /**
     * Quota counts in a fixed order, so each quota keeps its chart colour for
     * every user (Special Person is counted with Disabled).
     *
     * @return array<string, int>
     */
    private function quotaMix(Builder $query): array
    {
        $counts = $query->toBase()->selectRaw('quota, count(*) as total')->groupBy('quota')->pluck('total', 'quota');
        $mix = ['Male' => 0, 'Female' => 0, 'Disabled' => 0, 'Transgender' => 0];

        foreach ($counts as $quota => $total) {
            $key = match ($quota) {
                'Special Person' => 'Disabled',
                'Male', 'Female', 'Disabled', 'Transgender' => $quota,
                default => 'Not set',
            };
            $mix[$key] = ($mix[$key] ?? 0) + (int) $total;
        }

        return $mix;
    }

    /**
     * Top 10 by district (bank-wide), by branch (region) or by business category (branch).
     *
     * @return array<int, array{label: string, approved: int, pending: int}>
     */
    private function aksicBreakdown(Builder $query, string $by): array
    {
        $base = $query->toBase();
        [$label, $group] = match ($by) {
            'district' => ["coalesce(districts.name, 'Not set')", 'districts.name'],
            'branch' => ["coalesce(branches.code, 'Not set')", 'branches.code'],
            default => ["coalesce(aksic_business_categories.name, 'Not set')", 'aksic_business_categories.name'],
        };

        if ($by === 'district') {
            $base->leftJoin('districts', 'districts.id', '=', 'aksics.district_id');
        }
        if ($by === 'branch') {
            $base->leftJoin('branches', 'branches.id', '=', 'aksics.branch_id');
        }
        if ($by === 'category') {
            $base->leftJoin('aksic_business_categories', 'aksic_business_categories.id', '=', 'aksics.business_category_id');
        }

        return $base->selectRaw("{$label} as label,
                sum(case when aksics.status = 'Approved' then 1 else 0 end) as approved,
                sum(case when aksics.status = 'Pending' then 1 else 0 end) as pending,
                count(*) as total")
            ->groupBy($group)->orderByDesc('total')->limit(10)->get()
            ->map(fn ($r) => ['label' => (string) $r->label, 'approved' => (int) $r->approved, 'pending' => (int) $r->pending])
            ->all();
    }

    /**
     * @return array{title: string, budget: float, used: float, remaining: float, percent: float, url: string}|null
     */
    private function budgetSummary(): ?array
    {
        $budget = AksicBudget::active();
        if (! $budget) {
            return null;
        }
        $t = $this->budgets->position($budget)['totals'];

        return [
            'title' => $budget->title,
            'budget' => (float) $t['allocated'],
            'used' => (float) $t['used'],
            'remaining' => (float) $t['remaining'],
            'percent' => $t['allocated'] > 0 ? round($t['used'] / $t['allocated'] * 100, 1) : 0.0,
            'url' => route('aksic-budgets.show', $budget),
        ];
    }

    /**
     * Same unit rule as FileManagementSystem::visibleTo: 'all' for super admin,
     * [morph type, id] for an office user, null when no unit is set.
     *
     * @return 'all'|array{0: string, 1: int}|null
     */
    private function orgUnit(User $user): string|array|null
    {
        if ($user->is_super_admin === 'Yes' || $user->hasRole('super-admin')) {
            return 'all';
        }

        return match (true) {
            $user->hasRole('branch') && $user->branch_id => [(new Branch)->getMorphClass(), (int) $user->branch_id],
            $user->hasRole('region') && $user->region_id => [(new Region)->getMorphClass(), (int) $user->region_id],
            $user->hasRole('division') && $user->division_id => [(new Division)->getMorphClass(), (int) $user->division_id],
            $user->hasRole('head-office') && $user->head_office_id => [(new HeadOffice)->getMorphClass(), (int) $user->head_office_id],
            default => null,
        };
    }

    private function unitLabel(User $user, string|array|null $unit): string
    {
        if ($unit === 'all') {
            return 'All offices';
        }
        if ($unit === null) {
            return 'No office set';
        }

        $model = match ($unit[0]) {
            (new Branch)->getMorphClass() => $user->branch,
            (new Region)->getMorphClass() => $user->region,
            (new Division)->getMorphClass() => $user->division,
            default => $user->headOffice,
        };

        return ucfirst(str_replace('-', ' ', $unit[0])).': '.trim(($model->code ?? '').' '.($model->name ?? ''));
    }

    /** Greeting for the page header (app time zone). */
    public static function greeting(): string
    {
        $hour = (int) Carbon::now()->format('G');

        return $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
    }
}
