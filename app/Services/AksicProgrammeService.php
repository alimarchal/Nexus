<?php

namespace App\Services;

use App\Models\Aksic;
use App\Models\Branch;
use App\Models\District;
use App\Models\Region;
use App\Models\User;
use App\Support\Database\Sql;
use App\Support\OfficeAccess;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Programme figures of the PM Youth Loan scheme: the AKSIC dashboard and the
 * Programme Status report (the reference workbook's "Dashboard" and
 * "Programme Status" sheets).
 *
 * One definition of every figure:
 *   - a case is every case that has not been rejected / returned;
 *   - DISBURSED means the case has a disbursement date, anything else is
 *     "sanctioned - not disbursed" (no date = not disbursed, never guessed);
 *   - amounts are the sanctioned principal (aksics.principal_amount);
 *   - a case belongs to its borrower's district (which decides the quota) and is counted in the region of its
 *     branch, unless the Bank fixed another region for it (aksics.counted_region_id).
 *
 * Everything is aggregated in SQL and limited to the user's branches
 * (OfficeAccess), so a branch or region user never sees another office's numbers.
 */
class AksicProgrammeService
{
    public const MONTHS = 12;

    public const STATUS_DISBURSED = 'Disbursed';

    public const STATUS_PENDING = 'Sanctioned - not disbursed';

    /** Cases whose consent is not entered as Yes yet and that are not disbursed. */
    private const AWAITING = "aksics.disbursement_date is null and coalesce(aksics.consent_entry, '') != 'Yes'";

    /**
     * Region / district the user asked for, cleaned to ids that exist.
     *
     * @param  array<string, mixed>  $input
     * @return array{region_id: ?int, district_id: ?int}
     */
    public function filters(array $input): array
    {
        $region = (int) ($input['region_id'] ?? 0);
        $district = (int) ($input['district_id'] ?? 0);

        return [
            'region_id' => $region > 0 && Region::query()->whereKey($region)->exists() ? $region : null,
            'district_id' => $district > 0 && District::query()->whereKey($district)->exists() ? $district : null,
        ];
    }

    /**
     * Regions and districts the user may pick from.
     *
     * @return array{regions: array<int, array{id: int, name: string}>, districts: array<int, array{id: int, name: string, region_id: int}>}
     */
    public function options(User $user): array
    {
        $regionIds = OfficeAccess::branchIds($user) === null
            ? null
            : Branch::query()->whereIn('id', OfficeAccess::branchIds($user))->pluck('region_id')->unique()->filter()->values()->all();

        $regions = Region::query()->when($regionIds !== null, fn ($q) => $q->whereIn('id', $regionIds))->orderBy('id')->get(['id', 'name']);
        $districts = District::query()->whereIn('region_id', $regions->pluck('id'))->orderBy('name')->get(['id', 'name', 'region_id']);

        return [
            'regions' => $regions->map(fn (Region $r) => ['id' => (int) $r->id, 'name' => (string) $r->name])->all(),
            'districts' => $districts->map(fn (District $d) => ['id' => (int) $d->id, 'name' => (string) $d->name, 'region_id' => (int) $d->region_id])->all(),
        ];
    }

    /**
     * The dashboard: KPI cards, charts and the region table.
     *
     * @param  array{region_id: ?int, district_id: ?int}  $filters
     * @return array<string, mixed>
     */
    public function dashboard(User $user, array $filters): array
    {
        $quarter = $this->quarter();
        $office = OfficeAccess::for($user);
        $key = 'aksic-programme:dashboard:v2:'.Cache::get(Aksic::STATS_VERSION_KEY, 0).':'
            .md5(json_encode([$office['branch_ids'], $filters, $quarter['from']]));

        return Cache::remember($key, 60, function () use ($user, $filters, $quarter, $office): array {
            $t = $this->totals($this->base($user, $filters));
            $outstanding = $this->outstanding($this->base($user, $filters), $quarter['to']);

            $quarterByRegion = $this->quarterClaim($user, $filters, $quarter, 'region');
            $quarterTotal = (float) $quarterByRegion->sum('amount');

            $districts = $this->grouped($this->base($user, $filters), 'aksics.district_id')
                ->map(fn (array $row, $id) => ['id' => (int) $id] + $row);
            $districtNames = District::query()->pluck('name', 'id');

            $gender = $this->base($user, $filters)->whereNotNull('aksics.disbursement_date')
                ->selectRaw("coalesce(nullif(aksics.gender, ''), 'Not set') as label, count(*) as cases")
                ->groupBy('label')->orderByDesc('cases')->pluck('cases', 'label')
                ->map(fn ($v) => (int) $v)->all();

            $target = (int) config('aksic.programme_target');

            return [
                'office' => $office,
                'filters' => $filters,
                'quarter' => $quarter,
                'kpis' => [
                    'cases' => $t['cases'],
                    'target' => $target,
                    'target_percent' => $target > 0 && ! $filters['region_id'] && ! $filters['district_id'] ? round($t['cases'] / $target * 100, 1) : null,
                    'disbursed_cases' => $t['disbursed'],
                    'disbursed_amount' => $t['disbursed_amount'],
                    'disbursed_percent' => $this->percent($t['disbursed'], $t['cases']),
                    'pending_cases' => $t['pending'],
                    'pending_amount' => $t['pending_amount'],
                    'awaiting_consent' => $t['awaiting'],
                    'sanctioned_amount' => $t['amount'],
                    'amount_percent' => $this->percent($t['disbursed_amount'], $t['amount']),
                    'outstanding' => $outstanding,
                    'quarter_claim' => $quarterTotal,
                    'claimed_to_date' => $this->claimedToDate($user, $filters),
                ],
                'monthly' => $this->monthly($user, $filters),
                'districts' => $districts
                    ->map(fn (array $d) => ['name' => (string) ($districtNames[$d['id']] ?? 'Not set'), 'disbursed' => $d['disbursed'], 'pending' => $d['pending']])
                    ->sortByDesc(fn (array $d) => $d['disbursed'] + $d['pending'])->values()->all(),
                'status' => ['Disbursed' => $t['disbursed'], 'Not disbursed' => $t['pending']],
                'gender' => $gender,
                'quarter_regions' => $quarterByRegion->map(fn (array $r) => ['name' => $r['name'], 'amount' => $r['amount']])->values()->all(),
                'top_branches' => $this->quarterClaim($user, $filters, $quarter, 'branch')
                    ->sortByDesc('amount')->take(10)->filter(fn (array $r) => $r['amount'] > 0.5)->values()->all(),
                'regions' => $this->regionRows($user),
            ];
        });
    }

    /**
     * The Programme Status report: overall, region, district and branch tables.
     *
     * @return array<string, mixed>
     */
    public function status(User $user): array
    {
        $office = OfficeAccess::for($user);
        $key = 'aksic-programme:status:v2:'.Cache::get(Aksic::STATS_VERSION_KEY, 0).':'.md5(json_encode($office['branch_ids']));

        return Cache::remember($key, 60, function () use ($user, $office): array {
            $overall = $this->totals($this->base($user, []));

            $districtStats = $this->grouped($this->base($user, []), 'aksics.district_id');
            $districts = District::query()->whereIn('id', $districtStats->keys()->all())->orderBy('region_id')->orderBy('id')->get(['id', 'name', 'region_id']);
            $regionNames = Region::query()->pluck('name', 'id');

            $branchStats = $this->grouped($this->base($user, []), 'aksics.branch_id');
            $branches = Branch::query()
                ->when(OfficeAccess::branchIds($user) !== null, fn ($q) => $q->whereIn('id', OfficeAccess::branchIds($user)))
                ->orderBy('region_id')->orderBy('name')->get(['id', 'name', 'code', 'region_id']);

            $row = fn (array $stats, string $name, ?string $region = null, ?string $code = null): array => $stats + ['name' => $name, 'region' => $region, 'code' => $code];
            $empty = ['cases' => 0, 'disbursed' => 0, 'pending' => 0, 'amount' => 0.0, 'disbursed_amount' => 0.0, 'pending_amount' => 0.0];

            return [
                'office' => $office,
                'overall' => $overall,
                'regions' => $this->regionRows($user),
                'districts' => $districts->map(fn (District $d) => $row($districtStats->get($d->id, $empty), (string) $d->name, (string) ($regionNames[$d->region_id] ?? '')))->all(),
                'branches' => $branches->map(fn (Branch $b) => $row($branchStats->get($b->id, $empty), (string) $b->name, (string) ($regionNames[$b->region_id] ?? ''), (string) $b->code))->all(),
            ];
        });
    }

    /**
     * Region table shared by the dashboard and the status report.
     *
     * @return array<int, array<string, mixed>>
     */
    private function regionRows(User $user): array
    {
        $stats = $this->grouped($this->base($user, [])->leftJoin('branches as b', 'b.id', '=', 'aksics.branch_id'), Aksic::COUNTED_REGION_SQL);

        return Region::query()->orderBy('id')->get(['id', 'name'])
            ->map(fn (Region $r) => ($stats->get($r->id) ?? ['cases' => 0, 'disbursed' => 0, 'pending' => 0, 'amount' => 0.0, 'disbursed_amount' => 0.0, 'pending_amount' => 0.0]) + ['name' => (string) $r->name])
            ->filter(fn (array $r) => OfficeAccess::seesAll($user) || $r['cases'] > 0)
            ->values()->all();
    }

    /**
     * Cases the programme counts, limited to the user's branches and the filters.
     */
    private function base(User $user, array $filters): Builder
    {
        $query = OfficeAccess::scope(Aksic::query(), $user, 'aksics.branch_id')->toBase()
            ->whereRaw("coalesce(aksics.status, '') != 'Rejected'");

        if (! empty($filters['district_id'])) {
            $query->where('aksics.district_id', $filters['district_id']);
        }
        if (! empty($filters['region_id'])) {
            Aksic::whereCountedRegion($query, (int) $filters['region_id']);
        }

        return $query;
    }

    /**
     * @return array{cases: int, disbursed: int, pending: int, awaiting: int, amount: float, disbursed_amount: float, pending_amount: float}
     */
    private function totals(Builder $query): array
    {
        $r = $query->selectRaw($this->aggregates().', sum(case when '.self::AWAITING.' then 1 else 0 end) as awaiting')->first();

        return $this->shape($r) + ['awaiting' => (int) ($r->awaiting ?? 0)];
    }

    /**
     * Stats per value of $column, keyed by it.
     *
     * @return Collection<int|string, array<string, int|float>>
     */
    private function grouped(Builder $query, string $column)
    {
        return $query->selectRaw("{$column} as group_key, ".$this->aggregates())
            ->groupBy('group_key')->get()
            ->mapWithKeys(fn ($r) => [$r->group_key => $this->shape($r)]);
    }

    private function aggregates(): string
    {
        return 'count(*) as cases,
            sum(case when aksics.disbursement_date is not null then 1 else 0 end) as disbursed,
            sum(coalesce(aksics.principal_amount, 0)) as amount,
            sum(case when aksics.disbursement_date is not null then coalesce(aksics.principal_amount, 0) else 0 end) as disbursed_amount';
    }

    /**
     * @return array{cases: int, disbursed: int, pending: int, amount: float, disbursed_amount: float, pending_amount: float}
     */
    private function shape(?object $r): array
    {
        $cases = (int) ($r->cases ?? 0);
        $disbursed = (int) ($r->disbursed ?? 0);
        $amount = (float) ($r->amount ?? 0);
        $disbursedAmount = (float) ($r->disbursed_amount ?? 0);

        return [
            'cases' => $cases,
            'disbursed' => $disbursed,
            'pending' => $cases - $disbursed,
            'amount' => $amount,
            'disbursed_amount' => $disbursedAmount,
            'pending_amount' => $amount - $disbursedAmount,
        ];
    }

    /**
     * Disbursements per month for the last 12 months (ending with the latest of
     * this month and the last disbursement month).
     *
     * @return array{labels: array<int, string>, cases: array<int, int>, amount: array<int, float>}
     */
    private function monthly(User $user, array $filters): array
    {
        $latest = $this->base($user, $filters)->whereNotNull('aksics.disbursement_date')->max('aksics.disbursement_date');
        $end = Carbon::parse($latest ?: now())->startOfMonth();
        $end = $end->greaterThan(now()->startOfMonth()) ? $end : now()->startOfMonth();
        $from = $end->copy()->subMonths(self::MONTHS - 1);
        $month = Sql::yearMonth('aksics.disbursement_date');

        $rows = $this->base($user, $filters)->where('aksics.disbursement_date', '>=', $from->toDateString())
            ->selectRaw("{$month} as ym, count(*) as cases, sum(coalesce(aksics.principal_amount, 0)) as amount")
            ->groupBy('ym')->get()->keyBy('ym');

        $out = ['labels' => [], 'cases' => [], 'amount' => []];
        for ($i = 0; $i < self::MONTHS; $i++) {
            $m = $from->copy()->addMonths($i);
            $row = $rows->get($m->format('Y-m'));
            $out['labels'][] = $m->format('M y');
            $out['cases'][] = (int) ($row->cases ?? 0);
            $out['amount'][] = round((float) ($row->amount ?? 0), 2);
        }

        return $out;
    }

    /**
     * Mark-up falling due in the quarter (from the repayment schedules), by region or branch.
     *
     * @param  array{from: string, to: string, label: string}  $quarter
     * @return Collection<int, array{name: string, amount: float}>
     */
    private function quarterClaim(User $user, array $filters, array $quarter, string $by)
    {
        $query = $this->base($user, $filters)
            ->join('aksic_amortizations as am', 'am.aksic_id', '=', 'aksics.id')
            ->whereNull('am.deleted_at')
            ->whereNotNull('aksics.disbursement_date')
            ->whereDate('am.due_date', '>=', $quarter['from'])->whereDate('am.due_date', '<=', $quarter['to']);

        if ($by === 'region') {
            $rows = $query->leftJoin('branches as b', 'b.id', '=', 'aksics.branch_id')
                ->selectRaw(Aksic::COUNTED_REGION_SQL.' as group_key, sum(am.total_interest) as amount')->groupBy('group_key')->get();
            $names = Region::query()->pluck('name', 'id');
        } else {
            $rows = $query->selectRaw('aksics.branch_id as group_key, sum(am.total_interest) as amount')->groupBy('group_key')->get();
            $names = Branch::query()->pluck('name', 'id');
        }

        return $rows->map(fn ($r) => ['name' => (string) ($names[$r->group_key] ?? 'Not set'), 'amount' => round((float) $r->amount, 2)])
            ->sortBy('name')->values();
    }

    /**
     * Mark-up already lodged in live (not rejected) claims.
     */
    private function claimedToDate(User $user, array $filters): float
    {
        $query = DB::table('aksic_claim_items as ci')
            ->join('aksic_claims as c', 'c.id', '=', 'ci.aksic_claim_id')
            ->whereNull('c.deleted_at')
            ->where('c.status', '!=', 'Rejected');
        OfficeAccess::scope($query, $user, 'ci.branch_id');

        if (! empty($filters['district_id'])) {
            $query->where('ci.district_id', $filters['district_id']);
        }
        if (! empty($filters['region_id'])) {
            $query->where('ci.region_id', $filters['region_id']);
        }

        return round((float) $query->sum('ci.markup_amount'), 2);
    }

    /**
     * Principal still owed by disbursed loans at quarter end: the balance after
     * the last instalment due by then (the full principal when none is due yet).
     */
    private function outstanding(Builder $query, string $asOn): float
    {
        $balances = DB::table('aksic_amortizations')
            ->whereNull('deleted_at')->whereDate('due_date', '<=', $asOn)
            ->selectRaw('aksic_id, min(principal_balance_after_installment) as balance')->groupBy('aksic_id');

        return round((float) $query->whereNotNull('aksics.disbursement_date')
            ->leftJoinSub($balances, 'bal', 'bal.aksic_id', '=', 'aksics.id')
            ->selectRaw('sum(coalesce(bal.balance, aksics.principal_amount, 0)) as outstanding')->value('outstanding'), 2);
    }

    /**
     * @return array{from: string, to: string, label: string}
     */
    private function quarter(): array
    {
        $from = now()->startOfQuarter();
        $to = now()->endOfQuarter();

        return ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'label' => $from->format('M Y').' - '.$to->format('M Y')];
    }

    private function percent(float|int $part, float|int $whole): float
    {
        return $whole > 0 ? round($part / $whole * 100, 1) : 0.0;
    }
}
