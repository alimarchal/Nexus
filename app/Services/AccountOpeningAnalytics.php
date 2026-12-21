<?php

namespace App\Services;

use App\Models\AccountOpeningRequest;
use App\Models\Branch;
use App\Models\Region;
use App\Models\User;
use App\Support\AccountOpeningTurnaround;
use App\Support\BankTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Analytics for the account opening dashboards: one for the new (digital) form and one for the old (printed) form.
 *
 * Every figure is worked out from the requests the user may see (AccountOpeningRequest::visibleTo: own branch, own
 * region's branches, or the whole bank), narrowed by the dashboard filters. The rows are read once with only the
 * columns the figures need and aggregated in PHP, so the same code gives the same answer on MySQL, PostgreSQL and
 * SQLite (no date or JSON SQL that differs between them).
 */
class AccountOpeningAnalytics
{
    /** Months on the trend chart. */
    public const MONTHS = 12;

    /** Statuses in workflow order, with their dashboard labels. */
    public const STATUSES = [
        'draft' => 'Draft (with maker)',
        'submitted' => 'With branch checker',
        'under_review' => 'Under review (desk, Compliance, branch answers)',
        'approved' => 'Approved',
        'rejected' => 'Returned to inputter',
        'declined' => 'Declined',
    ];

    /** Turnaround buckets (days from submission to approval). */
    public const TURNAROUND_BUCKETS = ['Same day' => 0, '1 day' => 1, '2-3 days' => 3, '4-7 days' => 7, '8-14 days' => 14, '15+ days' => PHP_INT_MAX];

    /** SBP turnaround of decided requests, in working days past the due date (#325). */
    public const TAT_DECIDED_BUCKETS = ['Within TAT' => 0, '1-2 days late' => 2, '3+ days late' => PHP_INT_MAX];

    /** SBP turnaround of requests still waiting: working days left (negative) or overdue (#325). */
    public const TAT_WAITING_LABELS = ['due' => 'Due later', 'due_today' => 'Due today', 'overdue_short' => 'Overdue 1-2 days', 'overdue_long' => 'Overdue 3+ days'];

    /** Age buckets for requests still waiting (days since submission). */
    public const AGEING_BUCKETS = ['0-1 day' => 1, '2-3 days' => 3, '4-7 days' => 7, '8-14 days' => 14, '15+ days' => PHP_INT_MAX];

    /** @var array<int, string> */
    public const WEEKDAYS = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];

    /** Filters the dashboards accept (query string filter[...]). */
    public const FILTERS = ['from', 'to', 'region_id', 'branch_id', 'aof_form_type', 'status', 'product_id', 'category_id', 'maker_id', 'returned'];

    /**
     * The requests behind the dashboard: visible to the user, of one edition, narrowed by the filters.
     *
     * @param  array<string, mixed>  $filters
     */
    public function query(User $user, string $edition, array $filters): Builder
    {
        return AccountOpeningRequest::query()
            ->visibleTo($user)
            ->where('form_edition', $edition)
            ->when($filters['from'] ?? null, fn (Builder $q, $v) => $q->whereDate('request_date', '>=', $v))
            ->when($filters['to'] ?? null, fn (Builder $q, $v) => $q->whereDate('request_date', '<=', $v))
            ->when($filters['region_id'] ?? null, fn (Builder $q, $v) => $q->whereIn('branch_id', Branch::query()->where('region_id', $v)->select('id')))
            ->when($filters['branch_id'] ?? null, fn (Builder $q, $v) => $q->where('branch_id', $v))
            ->when($filters['aof_form_type'] ?? null, fn (Builder $q, $v) => $q->where('aof_form_type', $v))
            ->when($filters['status'] ?? null, fn (Builder $q, $v) => $q->where('status', $v))
            ->when($filters['maker_id'] ?? null, fn (Builder $q, $v) => $q->where('created_by', $v))
            ->when(($filters['returned'] ?? null) === '1', fn (Builder $q) => $q->where('return_count', '>', 0))
            ->when($edition === AccountOpeningRequest::EDITION_NEW && ($filters['product_id'] ?? null), fn (Builder $q) => $q->whereHas('account', fn (Builder $a) => $a->where('account_product_id', $filters['product_id'])))
            ->when($edition === AccountOpeningRequest::EDITION_NEW && ($filters['category_id'] ?? null), fn (Builder $q) => $q->whereHas('customer', fn (Builder $c) => $c->where('customer_category_id', $filters['category_id'])));
    }

    /**
     * Every figure and chart series for one dashboard.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function build(User $user, string $edition, array $filters): array
    {
        $isNew = $edition === AccountOpeningRequest::EDITION_NEW;
        $with = ['branch:id,code,name,region_id', 'branch.region:id,name', 'creator:id,name'];
        $with = $isNew
            ? [...$with, 'account:id,account_product_id,currency_id', 'account.product:id,name', 'account.currency:id,code', 'account.holders:id,account_id',
                'customer:id,customer_category_id', 'customer.customerCategory:id,name', 'customer.individual:id,customer_id,gender_id', 'customer.individual.gender:id,name']
            : [...$with, 'paperForm:id,account_opening_request_id,data'];

        $rows = $this->query($user, $edition, $filters)
            ->select(['id', 'branch_id', 'customer_id', 'account_id', 'created_by', 'status', 'aof_form_type', 'request_date', 'created_at',
                'submitted_at', 'due_on', 'verified_at', 'approved_at', 'rejected_at', 'return_count', 'returned_stage', 'print_count', 'cbs_status', 'locked_at'])
            ->with($with)
            ->get();

        $now = now();
        $today = BankTime::date($now);
        $approved = $rows->where('status', 'approved');
        $turnaround = $approved->map(fn (AccountOpeningRequest $r) => $this->days($r->submitted_at ?? $r->created_at, $r->approved_at))->filter(fn ($d) => $d !== null)->values();
        $checkerHours = $rows->map(fn (AccountOpeningRequest $r) => $this->hours($r->submitted_at, $r->verified_at))->filter(fn ($h) => $h !== null);
        $regionHours = $rows->map(fn (AccountOpeningRequest $r) => $this->hours($r->verified_at, $r->approved_at))->filter(fn ($h) => $h !== null);
        $makerHours = $rows->map(fn (AccountOpeningRequest $r) => $this->hours($r->created_at, $r->submitted_at))->filter(fn ($h) => $h !== null);
        $decided = $approved->count() + $rows->where('return_count', '>', 0)->count();
        $thisMonth = $rows->filter(fn ($r) => $r->request_date?->isSameMonth($today))->count();
        $lastMonth = $rows->filter(fn ($r) => $r->request_date?->isSameMonth($today->copy()->subMonthNoOverflow()))->count();
        $waiting = $rows->whereIn('status', ['submitted', 'under_review']);

        $tat = $this->turnaround($rows);

        $groupByRegion = $rows->pluck('branch.region_id')->filter()->unique()->count() > 1;

        return [
            'edition' => $edition,
            'count' => $rows->count(),
            'kpis' => [
                'total' => $rows->count(),
                'this_month' => $thisMonth,
                'month_change' => $lastMonth > 0 ? (int) round(($thisMonth - $lastMonth) / $lastMonth * 100) : null,
                'approved' => $approved->count(),
                'approval_rate' => $decided > 0 ? (int) round($approved->count() / $decided * 100) : null,
                'drafts' => $rows->where('status', 'draft')->count(),
                'awaiting_checker' => $rows->where('status', 'submitted')->count(),
                'awaiting_desk' => $rows->where('status', 'under_review')->count(),
                'returned_now' => $rows->where('status', 'rejected')->count(),
                'returned_ever' => $rows->where('return_count', '>', 0)->count(),
                'return_rate' => $rows->whereNotIn('status', ['draft'])->count() > 0
                    ? (int) round($rows->where('return_count', '>', 0)->count() / $rows->whereNotIn('status', ['draft'])->count() * 100) : null,
                'median_tat_days' => $this->percentile($turnaround, 50),
                'p90_tat_days' => $this->percentile($turnaround, 90),
                'avg_maker_hours' => $makerHours->isNotEmpty() ? round($makerHours->avg(), 1) : null,
                'avg_checker_hours' => $checkerHours->isNotEmpty() ? round($checkerHours->avg(), 1) : null,
                'avg_region_hours' => $regionHours->isNotEmpty() ? round($regionHours->avg(), 1) : null,
                'prints' => (int) $rows->sum('print_count'),
                'oldest_waiting_days' => $waiting->map(fn ($r) => $this->days($r->submitted_at ?? $r->created_at, $now))->max(),
                'within_tat_rate' => $tat['within_rate'],
                'tat_decided' => $tat['decided'],
                'overdue_now' => $tat['overdue_now'],
                'due_today' => $tat['due_today'],
                'cbs_pending' => $approved->whereIn('cbs_status', ['pending', 'failed', null])->count(),
                'cbs_failed' => $rows->where('cbs_status', 'failed')->count(),
            ],
            'status' => collect(self::STATUSES)->map(fn ($label, $key) => ['key' => $key, 'label' => $label, 'value' => $rows->where('status', $key)->count()])->values()->all(),
            'funnel' => [
                ['label' => 'Started', 'value' => $rows->count()],
                ['label' => 'Submitted by maker', 'value' => $rows->filter(fn ($r) => $r->submitted_at !== null || $r->status !== 'draft')->count()],
                ['label' => 'Verified by checker', 'value' => $rows->filter(fn ($r) => $r->verified_at !== null || $r->status === 'approved')->count()],
                ['label' => 'Approved by Operations Manager', 'value' => $approved->count()],
            ],
            'monthly' => $this->monthly($rows, $today),
            'weekday' => $this->weekdayHeatmap($rows),
            'turnaround' => $this->buckets($turnaround, self::TURNAROUND_BUCKETS),
            'tat_decided' => $tat['decided_buckets'],
            'tat_waiting' => $tat['waiting_buckets'],
            'ageing' => $this->buckets($waiting->map(fn ($r) => $this->days($r->submitted_at ?? $r->created_at, $now))->filter(fn ($d) => $d !== null)->values(), self::AGEING_BUCKETS),
            'returns' => [
                'by_stage' => [
                    'Branch checker' => $rows->whereIn('returned_stage', ['checker', 'branch_check', 'branch_observation'])->count(),
                    'Regional Officer' => $rows->whereIn('returned_stage', ['region', 'desk_review', 'compliance_review', 'manager_confirm'])->count(),
                ],
                'by_count' => $rows->where('return_count', '>', 0)->groupBy(fn ($r) => $r->return_count >= 3 ? '3+ times' : $r->return_count.($r->return_count === 1 ? ' time' : ' times'))
                    ->map->count()->sortKeys()->all(),
            ],
            'offices_by' => $groupByRegion ? 'region' : 'branch',
            'offices' => $this->offices($rows, $groupByRegion),
            'branches' => $this->branchTable($rows),
            'stage_time' => $this->stageTime($rows, $groupByRegion),
            'makers' => $rows->groupBy('created_by')->map(fn (Collection $g) => [
                'name' => $g->first()->creator?->name ?? 'Unknown',
                'total' => $g->count(),
                'approved' => $g->where('status', 'approved')->count(),
                'returned' => $g->where('return_count', '>', 0)->count(),
            ])->sortByDesc('total')->take(8)->values()->all(),
            'mix' => $isNew ? $this->newFormMix($rows) : $this->oldFormMix($rows),
            'forms' => [
                'Individual / Joint / Sole' => $rows->where('aof_form_type', AccountOpeningRequest::FORM_INDIVIDUAL)->count(),
                'Government / Company / NGO' => $rows->where('aof_form_type', AccountOpeningRequest::FORM_ENTITY)->count(),
            ],
            'cbs' => [
                'Not yet sent' => $rows->where('cbs_status', 'pending')->count(),
                'Sent' => $rows->where('cbs_status', 'sent')->count(),
                'Acknowledged' => $rows->where('cbs_status', 'acknowledged')->count(),
                'Failed' => $rows->where('cbs_status', 'failed')->count(),
            ],
        ];
    }

    /**
     * Options for the filter fields, limited to what the user may see.
     *
     * @return array{regions: Collection, branches: Collection, makers: Collection}
     */
    public function filterOptions(User $user): array
    {
        $branchIds = AccountOpeningRequest::branchIdsVisibleTo($user);
        $branches = Branch::query()->when($branchIds !== null, fn (Builder $q) => $q->whereIn('id', $branchIds))->orderBy('name')->get(['id', 'code', 'name', 'region_id']);

        return [
            'regions' => Region::query()->whereIn('id', $branches->pluck('region_id')->filter()->unique())->orderBy('name')->get(['id', 'name']),
            'branches' => $branches,
            'makers' => User::query()->whereIn('id', AccountOpeningRequest::query()->visibleTo($user)->select('created_by'))->orderBy('name')->get(['id', 'name']),
        ];
    }

    /**
     * @return array{labels: array<int, string>, requests: array<int, int>, approved: array<int, int>, returned: array<int, int>, trend: array<int, float|null>}
     */
    private function monthly(Collection $rows, Carbon $now): array
    {
        $months = collect(range(self::MONTHS - 1, 0))->map(fn (int $back) => $now->copy()->startOfMonth()->subMonthsNoOverflow($back));
        $byMonth = $rows->groupBy(fn ($r) => $r->request_date?->format('Y-m'));
        $requests = $months->map(fn (Carbon $m) => ($byMonth[$m->format('Y-m')] ?? collect())->count())->values();

        return [
            'labels' => $months->map(fn (Carbon $m) => $m->format('M y'))->all(),
            'requests' => $requests->all(),
            'approved' => $months->map(fn (Carbon $m) => ($byMonth[$m->format('Y-m')] ?? collect())->where('status', 'approved')->count())->all(),
            'returned' => $months->map(fn (Carbon $m) => ($byMonth[$m->format('Y-m')] ?? collect())->where('return_count', '>', 0)->count())->all(),
            // Three-month moving average: smooths the trend so a single busy month does not mislead.
            'trend' => $requests->map(fn ($v, $i) => $i < 2 ? null : round(($requests[$i] + $requests[$i - 1] + $requests[$i - 2]) / 3, 1))->all(),
        ];
    }

    /**
     * Requests started per weekday and hour of the day (heatmap series, one row per weekday).
     *
     * @return array<int, array{name: string, data: array<int, array{x: string, y: int}>}>
     */
    private function weekdayHeatmap(Collection $rows): array
    {
        $hours = range(8, 18);
        $grid = [];
        foreach ($rows as $row) {
            if (! $row->created_at) {
                continue;
            }
            $startedAt = BankTime::local($row->created_at);
            $hour = min(max($startedAt->hour, 8), 18);
            $grid[$startedAt->dayOfWeekIso - 1][$hour] = ($grid[$startedAt->dayOfWeekIso - 1][$hour] ?? 0) + 1;
        }

        return collect(self::WEEKDAYS)->map(fn (string $day, int $i) => [
            'name' => $day,
            'data' => collect($hours)->map(fn (int $h) => ['x' => ($h === 8 ? '≤' : ($h === 18 ? '≥' : '')).sprintf('%02d:00', $h), 'y' => $grid[$i][$h] ?? 0])->all(),
        ])->reverse()->values()->all();
    }

    /**
     * Approved / waiting / returned / draft per region (bank-wide users) or per branch.
     *
     * @return array{labels: array<int, string>, approved: array<int, int>, waiting: array<int, int>, returned: array<int, int>, draft: array<int, int>}
     */
    private function offices(Collection $rows, bool $byRegion): array
    {
        $groups = $rows->groupBy(fn ($r) => $byRegion ? ($r->branch?->region?->name ?? 'No region') : ($r->branch?->code ?: ($r->branch?->name ?? 'No branch')))
            ->sortByDesc(fn ($g) => $g->count())->take(15);

        return [
            'labels' => $groups->keys()->map(fn ($k) => (string) $k)->values()->all(),
            'approved' => $groups->map(fn ($g) => $g->where('status', 'approved')->count())->values()->all(),
            'waiting' => $groups->map(fn ($g) => $g->whereIn('status', ['submitted', 'under_review'])->count())->values()->all(),
            'returned' => $groups->map(fn ($g) => $g->where('status', 'rejected')->count())->values()->all(),
            'draft' => $groups->map(fn ($g) => $g->where('status', 'draft')->count())->values()->all(),
        ];
    }

    /**
     * One line per branch: volume, approvals, approval rate, median turnaround, return rate and backlog.
     *
     * @return array<int, array<string, mixed>>
     */
    private function branchTable(Collection $rows): array
    {
        return $rows->groupBy('branch_id')->map(function (Collection $g): array {
            $approved = $g->where('status', 'approved');
            $returned = $g->where('return_count', '>', 0)->count();
            $sent = $g->whereNotIn('status', ['draft'])->count();
            $tat = $approved->map(fn ($r) => $this->days($r->submitted_at ?? $r->created_at, $r->approved_at))->filter(fn ($d) => $d !== null)->values();

            return [
                'branch' => trim(($g->first()->branch?->code ? $g->first()->branch->code.' - ' : '').($g->first()->branch?->name ?? 'Unknown')),
                'region' => $g->first()->branch?->region?->name,
                'total' => $g->count(),
                'approved' => $approved->count(),
                'waiting' => $g->whereIn('status', ['submitted', 'under_review'])->count(),
                'approval_rate' => ($approved->count() + $returned) > 0 ? (int) round($approved->count() / ($approved->count() + $returned) * 100) : null,
                'return_rate' => $sent > 0 ? (int) round($returned / $sent * 100) : null,
                'median_tat' => $this->percentile($tat, 50),
                'within_tat_rate' => $this->turnaround($g)['within_rate'],
            ];
        })->sortByDesc('total')->values()->all();
    }

    /**
     * Average hours each stage holds a request, per region or branch: where the time goes.
     *
     * @return array{labels: array<int, string>, maker: array<int, float>, checker: array<int, float>, region: array<int, float>}
     */
    private function stageTime(Collection $rows, bool $byRegion): array
    {
        $groups = $rows->groupBy(fn ($r) => $byRegion ? ($r->branch?->region?->name ?? 'No region') : ($r->branch?->code ?: ($r->branch?->name ?? 'No branch')))
            ->sortByDesc(fn ($g) => $g->count())->take(12);
        $avg = fn (Collection $g, string $from, string $to) => round((float) $g->map(fn ($r) => $this->hours($r->{$from}, $r->{$to}))->filter(fn ($h) => $h !== null)->avg(), 1);

        return [
            'labels' => $groups->keys()->map(fn ($k) => (string) $k)->values()->all(),
            'maker' => $groups->map(fn ($g) => $avg($g, 'created_at', 'submitted_at'))->values()->all(),
            'checker' => $groups->map(fn ($g) => $avg($g, 'submitted_at', 'verified_at'))->values()->all(),
            'region' => $groups->map(fn ($g) => $avg($g, 'verified_at', 'approved_at'))->values()->all(),
        ];
    }

    /**
     * New form: product, currency, customer category, single or joint, and gender of individual customers.
     *
     * @return array<string, array<string, int>>
     */
    private function newFormMix(Collection $rows): array
    {
        $count = fn (callable $key, ?Collection $of = null) => ($of ?? $rows)->groupBy(fn ($r) => $key($r) ?? 'Not entered')->map->count()->sortDesc()->take(10)->all();
        $individuals = $rows->filter(fn ($r) => $r->customer?->individual !== null);

        return [
            'Account product' => $count(fn ($r) => $r->account?->product?->name),
            'Currency' => $count(fn ($r) => $r->account?->currency?->code),
            'Customer category' => $count(fn ($r) => $r->customer?->customerCategory?->name),
            'Single or joint' => $count(fn ($r) => $r->account ? ($r->account->holders->count() > 1 ? 'Joint ('.$r->account->holders->count().' holders)' : 'Single') : null),
            'Gender' => $count(fn ($r) => $r->customer->individual->gender?->name, $individuals),
        ];
    }

    /**
     * Old (printed) form: nature, single or joint, business kind, rupee account type and foreign currency, read from the
     * captured paper form.
     *
     * @return array<string, array<string, int>>
     */
    private function oldFormMix(Collection $rows): array
    {
        $labels = [
            'individual' => 'Individual', 'business' => 'Business', 'single' => 'Single', 'joint' => 'Joint',
            'partnership' => 'Partnership', 'joint_stock' => 'Joint stock company', 'govt_institution' => 'Govt. institution',
            'sole_proprietorship' => 'Sole proprietorship', 'foreign_mission' => 'Foreign mission', 'association' => 'Association / club / trust',
            'current' => 'Current', 'pls_saving' => 'PLS saving', 'sd' => 'SD', 'bmba' => 'BMBA', 'saving' => 'Saving', 'term' => 'Term',
            'usd' => 'USD', 'gbp' => 'GBP', 'jpy' => 'JPY', 'eur' => 'EUR', 'other' => 'Other',
        ];
        $value = fn ($r, string $field) => $r->paperForm?->data[$field] ?? null;
        $count = function (callable $key) use ($rows, $labels): array {
            $counts = [];
            foreach ($rows as $row) {
                foreach ((array) ($key($row) ?? ['Not entered']) as $item) {
                    $label = $labels[$item] ?? (string) $item;
                    $counts[$label] = ($counts[$label] ?? 0) + 1;
                }
            }
            arsort($counts);

            return array_slice($counts, 0, 10, true);
        };

        return [
            'Nature of account' => $count(fn ($r) => $value($r, 'account_nature')),
            'Single or joint' => $count(fn ($r) => $value($r, 'account_nature') === 'business' ? ['Business'] : $value($r, 'individual_kind')),
            'Business account kind' => array_diff_key($count(fn ($r) => $value($r, 'account_nature') === 'business' ? $value($r, 'business_kind') : []), []),
            'Rupee account type' => $count(fn ($r) => $value($r, 'pkr_account_types') ?: null),
            'Foreign currency' => $count(fn ($r) => $value($r, 'currency') ?: []),
        ];
    }

    /**
     * @param  Collection<int, float|int>  $values
     * @param  array<string, int>  $buckets  label => upper bound (inclusive)
     * @return array{labels: array<int, string>, values: array<int, int>}
     */
    private function buckets(Collection $values, array $buckets): array
    {
        $counts = array_fill_keys(array_keys($buckets), 0);
        foreach ($values as $value) {
            foreach ($buckets as $label => $max) {
                if ($value <= $max) {
                    $counts[$label]++;
                    break;
                }
            }
        }

        return ['labels' => array_keys($counts), 'values' => array_values($counts)];
    }

    /**
     * SBP turnaround in working days (#325): share of decided requests decided by their due date, decided requests by
     * working days late, and the requests still waiting by how close or past their due date they are.
     *
     * @return array{decided: int, within_rate: int|null, overdue_now: int, due_today: int, decided_buckets: array{labels: array<int, string>, values: array<int, int>}, waiting_buckets: array{labels: array<int, string>, values: array<int, int>}}
     */
    private function turnaround(Collection $rows): array
    {
        $turnaround = AccountOpeningTurnaround::shared();
        $states = $rows->map(fn (AccountOpeningRequest $r) => $turnaround->state($r))->filter();
        $decided = $states->whereIn('state', ['within', 'late']);
        $waiting = $states->whereIn('state', ['due', 'due_today', 'overdue']);
        $waitingCounts = array_fill_keys(array_keys(self::TAT_WAITING_LABELS), 0);

        foreach ($waiting as $state) {
            $key = $state['state'] === 'overdue' ? ($state['days'] >= 3 ? 'overdue_long' : 'overdue_short') : $state['state'];
            $waitingCounts[$key]++;
        }

        return [
            'decided' => $decided->count(),
            'within_rate' => $decided->isNotEmpty() ? (int) round($decided->where('state', 'within')->count() / $decided->count() * 100) : null,
            'overdue_now' => $waiting->where('state', 'overdue')->count(),
            'due_today' => $waiting->where('state', 'due_today')->count(),
            // A request decided on a weekend after its due date is late by 0 working days: still late, not within TAT.
            'decided_buckets' => $this->buckets($decided->map(fn (array $state): int => $state['state'] === 'late' ? max(1, $state['days']) : 0)->values(), self::TAT_DECIDED_BUCKETS),
            'waiting_buckets' => ['labels' => array_values(self::TAT_WAITING_LABELS), 'values' => array_values($waitingCounts)],
        ];
    }

    /** Whole days between two moments (null when either is missing or the order is wrong). */
    private function days(mixed $from, mixed $to): ?int
    {
        $hours = $this->hours($from, $to);

        return $hours === null ? null : (int) floor($hours / 24);
    }

    private function hours(mixed $from, mixed $to): ?float
    {
        if (! $from || ! $to) {
            return null;
        }
        $from = Carbon::parse($from);
        $to = Carbon::parse($to);

        return $to->lessThan($from) ? null : round($from->diffInMinutes($to) / 60, 2);
    }

    /**
     * @param  Collection<int, float|int>  $values
     */
    private function percentile(Collection $values, int $percent): ?float
    {
        if ($values->isEmpty()) {
            return null;
        }
        $sorted = $values->sort()->values();
        $index = ($percent / 100) * ($sorted->count() - 1);
        $low = (int) floor($index);
        $high = (int) ceil($index);

        return round($sorted[$low] + ($sorted[$high] - $sorted[$low]) * ($index - $low), 1);
    }
}
