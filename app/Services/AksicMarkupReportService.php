<?php

namespace App\Services;

use App\Models\Aksic;
use App\Models\AksicBudget;
use App\Models\AksicBudgetAllocation;
use App\Models\AksicRule;
use App\Models\Branch;
use App\Models\User;
use App\Support\OfficeAccess;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * AKSIC Mark-up Quota & Utilisation report pack (issue #236), built live from
 * the active markup budget and the cases.
 *
 *   District quota  = the district's allocation in the active budget
 *                     (budget x population share, as kept on the budget page).
 *   Category quota  = district quota x the district rule's category share
 *                     (Male / Female / Disabled / Transgender).
 *   Fresh/Existing  = category quota x the budget's New / Existing business share.
 *   Utilised        = mark-up of disbursed + pipeline cases as on the report date:
 *                     disbursed = disbursement date on or before the date;
 *                     pipeline  = consent received (consent entry "Yes") by the
 *                                 date but not yet disbursed;
 *                     consent-awaited (no consent yet, not rejected) cases are
 *                     added too when AKSIC_COUNT_CONSENT_AWAITED=true.
 *   Disbursed mark-up   = the case's ledger (amortisation schedule) total when it
 *                         is approved; otherwise the same schedule is projected.
 *   Undisbursed mark-up = principal x the case's rate (KIBOR + spread; latest
 *                         recorded KIBOR + 2% when the case has none) x the
 *                         ledger factor = disbursed ledger mark-up / sum of
 *                         disbursed principal x rate (as in the reference pack).
 */
class AksicMarkupReportService
{
    /**
     * Report categories: key => [label, rule column].
     *
     * @var array<string, array{0: string, 1: string}>
     */
    public const CATEGORIES = [
        'male' => ['Male', 'male_percentage'],
        'female' => ['Female', 'female_percentage'],
        'special' => ['Disabled', 'special_person_percentage'],
        'transgender' => ['Transgender', 'transgender_percentage'],
    ];

    /** Spread used when a case carries no rate of its own (issue #236: latest KIBOR + 2%). */
    public const FALLBACK_SPREAD = 2.0;

    /** Ledger factor of the last build (null = no disbursed ledger to derive it from). */
    private ?float $ledgerFactor = null;

    public function __construct(private readonly AksicAmortizationScheduleGenerator $schedules) {}

    /**
     * Filters: region / district limit the rows; branch, category (male /
     * female / special / transgender) and nature (new / existing) limit the
     * cases. Category and nature also narrow the quota to that share, so
     * utilisation stays like for like.
     *
     * $measure is 'markup' (the budget) or 'principal' (lending: the budget scaled to the programme size).
     *
     * @param  array{region_id?: ?int, district_id?: ?int, branch_id?: ?int, category?: ?string, nature?: ?string}  $filters
     * @return array<string, mixed>
     */
    public function build(?User $user, CarbonInterface $asOn, array $filters = [], string $measure = 'markup'): array
    {
        $budget = AksicBudget::active();
        $asOnDate = $asOn->toDateString();
        $filters = array_filter($filters, fn ($value): bool => $value !== null && $value !== '');

        if (! $budget) {
            return ['budget' => null, 'as_on' => $asOn, 'regions' => [], 'totals' => $this->emptyFigures(), 'undisbursed' => $this->emptyUndisbursed(), 'awaiting' => $this->awaitingSummary(collect()), 'cases' => 0, 'filters' => $filters];
        }

        $allocations = $this->allocations($budget, $user);
        $scale = $measure === 'principal' ? $this->principalScale($budget) : 1.0;
        // Every case in the user's scope first, so the ledger factor (an estimate
        // across the whole book) does not move when a filter is applied.
        $cases = $this->cases($user, $asOnDate, $allocations->pluck('district_id')->all());

        $allocations = $allocations
            ->when($filters['region_id'] ?? null, fn (Collection $rows, $id) => $rows->filter(fn (AksicBudgetAllocation $a): bool => (int) $a->district?->region_id === (int) $id))
            ->when($filters['district_id'] ?? null, fn (Collection $rows, $id) => $rows->filter(fn (AksicBudgetAllocation $a): bool => (int) $a->district_id === (int) $id))
            ->values();
        $cases = $cases
            ->when($filters['branch_id'] ?? null, fn (Collection $rows, $id) => $rows->where('branch_id', (int) $id))
            ->when($filters['category'] ?? null, fn (Collection $rows, $key) => $rows->where('category', $key))
            ->when($filters['nature'] ?? null, fn (Collection $rows, $key) => $rows->where('nature', $key))
            ->values();

        $districts = $allocations->map(fn (AksicBudgetAllocation $allocation): array => $this->districtFigures(
            $allocation,
            $budget,
            $cases->where('district_id', (int) $allocation->district_id),
            $filters,
            $measure,
            $scale,
        ));

        $regions = $districts
            ->groupBy('region_id')
            ->sortKeys()
            ->map(fn (Collection $rows): array => [
                'name' => $rows->first()['region'],
                'districts' => $rows->values()->all(),
                'totals' => $this->sumFigures($rows),
            ])
            ->values()
            ->all();

        return [
            'budget' => $budget,
            'as_on' => $asOn,
            'regions' => $regions,
            'totals' => $this->sumFigures($districts),
            'awaiting' => $this->awaitingSummary($cases->where('awaiting', true)->whereIn('district_id', $allocations->pluck('district_id')->map(fn ($id): int => (int) $id)->all())),
            'undisbursed' => $this->undisbursedSummary($cases->where('awaiting', false)->whereIn('district_id', $allocations->pluck('district_id')->map(fn ($id): int => (int) $id)->all())),
            'cases' => $cases->count(),
            'filters' => $filters,
        ];
    }

    /**
     * Allocations of the active budget the user may see, ordered region then district.
     *
     * @return Collection<int, AksicBudgetAllocation>
     */
    private function allocations(AksicBudget $budget, ?User $user): Collection
    {
        $regionId = $this->limitedRegionId($user);

        return $budget->allocations()
            ->with(['district.region', 'rule'])
            ->get()
            ->filter(fn (AksicBudgetAllocation $a): bool => $regionId === null || (int) $a->district?->region_id === $regionId)
            ->sortBy(fn (AksicBudgetAllocation $a): string => sprintf('%06d-%06d', (int) $a->district?->region_id, (int) $a->district_id))
            ->values();
    }

    /**
     * Region a non bank-wide user is limited to (null = all regions, 0 = none).
     */
    private function limitedRegionId(?User $user): ?int
    {
        if (OfficeAccess::seesAll($user)) {
            return null;
        }

        $regionId = $user?->region_id ?: Branch::query()->whereKey($user?->branch_id)->value('region_id');

        return (int) $regionId;
    }

    /**
     * Disbursed and pipeline cases as on the date, each with its mark-up.
     *
     * @param  array<int, int|string>  $districtIds
     * @return Collection<int, array{district_id: int, category: string, nature: ?string, disbursed: bool, principal: float, rate: float, markup: float}>
     */
    private function cases(?User $user, string $asOnDate, array $districtIds): Collection
    {
        $latestKibor = (float) Aksic::query()->whereNotNull('kibor_rate')
            ->orderByDesc('disbursement_date')->orderByDesc('created_at')->value('kibor_rate');

        $query = Aksic::query()
            ->whereIn('district_id', $districtIds)
            ->where(fn ($q) => $q
                ->where(fn ($d) => $d->whereNotNull('disbursement_date')->whereDate('disbursement_date', '<=', $asOnDate))
                ->orWhere(fn ($p) => $p
                    ->where('consent_entry', 'Yes')
                    ->where(fn ($c) => $c->whereNull('consent_date')->orWhereDate('consent_date', '<=', $asOnDate)))
                // Consent-awaited cases (not rejected) are counted as utilised too, as in the reference pack.
                ->when(config('aksic.count_consent_awaited'), fn ($q) => $q->orWhere(fn ($w) => $w
                    ->where('status', '!=', 'Rejected')
                    ->where(fn ($c) => $c->whereNull('consent_entry')->orWhere('consent_entry', '!=', 'Yes')))))
            ->with('branch:id,name')
            ->select(['id', 'district_id', 'branch_id', 'quota', 'business_type', 'approved_as_fresh', 'status', 'principal_amount', 'tenure', 'application_no', 'name', 'cnic', 'consent_entry', 'consent_date', 'created_at',
                'disbursement_date', 'kibor_rate', 'spread_rate', 'total_interest']);

        OfficeAccess::scope($query, $user);

        $cases = $query->lazy(500)->map(function (Aksic $aksic) use ($asOnDate, $latestKibor): array {
            $disbursed = $aksic->disbursement_date !== null && $aksic->disbursement_date->toDateString() <= $asOnDate;
            [$kibor, $spread] = $aksic->kibor_rate !== null
                ? [(float) $aksic->kibor_rate, (float) ($aksic->spread_rate ?? 0)]
                : [$latestKibor, self::FALLBACK_SPREAD];

            $awaiting = ! $disbursed && $aksic->consent_entry !== 'Yes';
            $hasLedger = $disbursed && $aksic->status === 'Approved' && $aksic->total_interest !== null;

            return [
                'district_id' => (int) $aksic->district_id,
                'branch_id' => (int) $aksic->branch_id,
                'category' => AksicBudgetService::genderKey($aksic->quota),
                'nature' => AksicBudgetService::natureKey($aksic->business_type, $aksic->approved_as_fresh),
                'disbursed' => $disbursed,
                'awaiting' => $awaiting,
                'principal' => (float) $aksic->principal_amount,
                'rate' => round($kibor + $spread, 6),
                'markup' => match (true) {
                    $hasLedger => (float) $aksic->total_interest,
                    $disbursed => $this->projectedMarkup($aksic, $aksic->disbursement_date->toDateString(), $kibor, $spread),
                    default => null,
                },
                'aksic' => $disbursed ? null : $aksic,
                'info' => $awaiting ? $aksic : null,
                'kibor' => $kibor,
                'spread' => $spread,
            ];
        })->collect();

        $this->ledgerFactor = $this->ledgerFactor($cases->where('disbursed', true));

        // Undisbursed: principal x rate x ledger factor (the reference's estimate);
        // the schedule projection only when there is no disbursed ledger to derive it from.
        return $cases->map(function (array $case) use ($asOnDate): array {
            if ($case['markup'] === null) {
                $case['markup'] = $this->ledgerFactor !== null
                    ? $case['principal'] * $case['rate'] / 100 * $this->ledgerFactor
                    : $this->projectedMarkup($case['aksic'], $asOnDate, $case['kibor'], $case['spread']);
            }
            $case['info'] = $case['info'] ? [
                'application_no' => (string) $case['info']->application_no,
                'name' => (string) $case['info']->name,
                'cnic' => (string) $case['info']->cnic,
                'branch' => (string) $case['info']->branch?->name,
                'nature' => $case['info']->business_type.($case['info']->approved_as_fresh ? ' (approved as Fresh)' : ''),
                'date' => $case['info']->consent_date ?? $case['info']->created_at,
            ] : null;
            unset($case['aksic'], $case['kibor'], $case['spread']);

            return $case;
        });
    }

    /**
     * Lifetime mark-up per rupee of principal per unit of annual rate, from the
     * disbursed cases' ledgers: sum(mark-up) / sum(principal x rate).
     *
     * @param  Collection<int, array<string, mixed>>  $disbursed
     */
    private function ledgerFactor(Collection $disbursed): ?float
    {
        $base = (float) $disbursed->sum(fn (array $c): float => $c['principal'] * $c['rate'] / 100);

        return $base > 0 ? (float) $disbursed->sum('markup') / $base : null;
    }

    private function projectedMarkup(Aksic $aksic, string $fromDate, float $kibor, float $spread): float
    {
        if ((float) $aksic->principal_amount <= 0 || (int) $aksic->tenure <= 0) {
            return 0.0;
        }

        return (float) collect($this->schedules->generate(
            (string) $aksic->principal_amount,
            (int) $aksic->tenure,
            $fromDate,
            (string) $kibor,
            (string) $spread,
        ))->sum('total_interest');
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $cases
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function districtFigures(AksicBudgetAllocation $allocation, AksicBudget $budget, Collection $cases, array $filters = [], string $measure = 'markup', float $scale = 1.0): array
    {
        $rule = $allocation->rule ?? AksicRule::query()->where('district_id', $allocation->district_id)->first();
        $quota = $measure === 'principal' ? round((float) $allocation->allocated_amount * $scale, -3) : (float) $allocation->allocated_amount;
        $freshShare = (float) $budget->new_business_percentage / 100;
        $existingShare = (float) $budget->existing_business_percentage / 100;

        $categories = [];
        foreach (self::CATEGORIES as $key => [, $column]) {
            $share = (float) ($rule?->{$column} ?? 0);
            $categoryQuota = $quota * $share / 100;
            $inCategory = $cases->where('category', $key);

            $categories[$key] = [
                'share' => $share,
                // With a business-nature filter only that share of the quota applies.
                'quota' => match ($filters['nature'] ?? null) {
                    'new' => $categoryQuota * $freshShare,
                    'existing' => $categoryQuota * $existingShare,
                    default => $categoryQuota,
                },
                'utilised' => (float) $inCategory->sum($measure),
                'fresh_quota' => $categoryQuota * $freshShare,
                'fresh_utilised' => (float) $inCategory->where('nature', 'new')->sum($measure),
                'existing_quota' => $categoryQuota * $existingShare,
                'existing_utilised' => (float) $inCategory->where('nature', 'existing')->sum($measure),
            ];
        }

        return [
            'region_id' => (int) $allocation->district?->region_id,
            'region' => $allocation->district?->region?->name ?? '—',
            'district_id' => (int) $allocation->district_id,
            'district' => $allocation->district?->name ?? $rule?->district_name ?? '—',
            'population_percentage' => (float) ($rule?->population_percentage ?? 0),
            // Like for like: with a category / nature filter the quota is that share.
            'quota' => isset($filters['category']) || isset($filters['nature'])
                ? (float) collect($categories)->only(isset($filters['category']) ? [$filters['category']] : array_keys($categories))->sum('quota')
                : $quota,
            'utilised' => (float) $cases->sum($measure),
            'categories' => $categories,
            'undisbursed_cases' => $cases->where('disbursed', false)->where('awaiting', false)->count(),
            'undisbursed_amount' => (float) $cases->where('disbursed', false)->where('awaiting', false)->sum('principal'),
        ];
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    private function sumFigures(Collection $rows): array
    {
        $totals = $this->emptyFigures();
        foreach ($rows as $row) {
            foreach (['population_percentage', 'quota', 'utilised', 'undisbursed_cases', 'undisbursed_amount'] as $field) {
                $totals[$field] += $row[$field];
            }
            foreach ($row['categories'] as $key => $figures) {
                foreach ($figures as $field => $value) {
                    if ($field !== 'share') {
                        $totals['categories'][$key][$field] += $value;
                    }
                }
            }
        }

        foreach ($totals['categories'] as $key => $figures) {
            $totals['categories'][$key]['share'] = $totals['quota'] > 0 ? $figures['quota'] / $totals['quota'] * 100 : 0.0;
        }

        return $totals;
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyFigures(): array
    {
        $category = ['share' => 0.0, 'quota' => 0.0, 'utilised' => 0.0, 'fresh_quota' => 0.0, 'fresh_utilised' => 0.0, 'existing_quota' => 0.0, 'existing_utilised' => 0.0];

        return [
            'population_percentage' => 0.0,
            'quota' => 0.0,
            'utilised' => 0.0,
            'categories' => array_map(fn () => $category, self::CATEGORIES),
            'undisbursed_cases' => 0,
            'undisbursed_amount' => 0.0,
        ];
    }

    /**
     * Parts B and C of report 6: principal utilisation and average rate of return.
     *
     * @param  Collection<int, array<string, mixed>>  $cases
     * @return array<string, mixed>
     */
    private function undisbursedSummary(Collection $cases): array
    {
        $row = fn (Collection $set): array => [
            'cases' => $set->count(),
            'principal' => (float) $set->sum('principal'),
            'markup' => (float) $set->sum('markup'),
            'rate' => $set->sum('principal') > 0 ? (float) $set->sum(fn ($c) => $c['principal'] * $c['rate']) / (float) $set->sum('principal') : 0.0,
        ];

        $disbursed = $cases->where('disbursed', true);

        return [
            'disbursed' => $row($disbursed),
            'undisbursed' => $row($cases->where('disbursed', false)),
            'total' => $row($cases),
            'disbursed_rate_min' => $disbursed->isEmpty() ? null : (float) $disbursed->min('rate'),
            'disbursed_rate_max' => $disbursed->isEmpty() ? null : (float) $disbursed->max('rate'),
            'ledger_factor' => $this->ledgerFactor,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyUndisbursed(): array
    {
        return $this->undisbursedSummary(collect());
    }

    /**
     * Lending quota = the budget quota scaled so the districts add up to the programme size.
     */
    private function principalScale(AksicBudget $budget): float
    {
        $districtTotal = (float) $budget->allocations()->sum('allocated_amount');

        return $districtTotal > 0 ? (float) config('aksic.principal_programme_size') / $districtTotal : 0.0;
    }

    /**
     * Part D: cases whose consent is still awaited (counted as utilised, not in parts A-C).
     *
     * @param  Collection<int, array<string, mixed>>  $cases
     * @return array<string, mixed>
     */
    private function awaitingSummary(Collection $cases): array
    {
        return [
            'cases' => $cases->count(),
            'principal' => (float) $cases->sum('principal'),
            'markup' => (float) $cases->sum('markup'),
            'rate' => $cases->sum('principal') > 0 ? (float) $cases->sum(fn ($c) => $c['principal'] * $c['rate']) / (float) $cases->sum('principal') : 0.0,
            'rows' => $cases->values()->all(),
        ];
    }
}
