<?php

namespace App\Services;

use App\Models\Aksic;
use App\Models\AksicAmortization;
use App\Models\AksicClaimItem;
use App\Models\User;
use App\Support\OfficeAccess;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * AKSIC schedule reports for the ledger (issue #238). All three respect the
 * user's office (OfficeAccess) and the District / Region / Branch / Gender filters.
 *
 *   upcoming        instalments due in a period: principal due from customers,
 *                   mark-up claimable from Government (not yet in a live claim).
 *   overdue         principal: scheduled principal due by the as-of date minus
 *                   principal repaid, per case, where positive.
 *                   mark-up: instalments due by the as-of date not in a live claim.
 *   reconciliation  mark-up claimed vs settled vs outstanding (still lodged)
 *                   per claim and per case. Rejected claims are shown separately.
 */
class AksicScheduleReportService
{
    private const PER_PAGE = 50;

    public function __construct(private readonly AksicClaimService $claimService) {}

    /**
     * @param  array<string, mixed>  $filters  date_from, date_to, district_id, region_id, branch_id, gender
     * @return array{rows: LengthAwarePaginator, totals: object}
     */
    public function upcoming(array $filters, User $user): array
    {
        $query = $this->installments($filters, $user)
            ->whereDate('aksic_amortizations.due_date', '>=', $filters['date_from'])
            ->whereDate('aksic_amortizations.due_date', '<=', $filters['date_to']);

        $claimable = $this->claimableMarkupSql();

        $totals = (clone $query)->toBase()
            ->selectRaw('count(*) as installments')
            ->selectRaw('count(distinct aksic_amortizations.aksic_id) as cases')
            ->selectRaw('coalesce(sum(aksic_amortizations.installment_per_month), 0) as principal_due')
            ->selectRaw('coalesce(sum(aksic_amortizations.total_interest), 0) as markup_due')
            ->selectRaw("coalesce(sum({$claimable}), 0) as markup_claimable")
            ->first();

        $rows = $query
            ->select('aksic_amortizations.*')
            ->selectRaw("{$claimable} as markup_claimable")
            ->with('aksic:id,application_no,account_no,name,gender,branch_id', 'aksic.branch:id,code,name')
            ->orderBy('aksic_amortizations.due_date')
            ->orderBy('aksics.application_no')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return ['rows' => $rows, 'totals' => $totals];
    }

    /**
     * @param  array<string, mixed>  $filters  as_of, district_id, region_id, branch_id, gender
     * @return array{principal: LengthAwarePaginator, principal_total: float, markup: LengthAwarePaginator, markup_totals: object}
     */
    public function overdue(array $filters, User $user): array
    {
        $asOf = $filters['as_of'];

        $dueSql = '(select coalesce(sum(a.installment_per_month), 0) from aksic_amortizations a where a.aksic_id = aksics.id and a.deleted_at is null and date(a.due_date) <= ?)';
        $paidSql = '(select coalesce(sum(r.principal_amount), 0) from aksic_repayments r where r.aksic_id = aksics.id and r.deleted_at is null)';

        $principalQuery = $this->cases($filters, $user)
            ->select('aksics.id', 'aksics.application_no', 'aksics.account_no', 'aksics.name', 'aksics.gender', 'aksics.branch_id', 'aksics.principal_amount')
            ->selectRaw("{$dueSql} as principal_due", [$asOf])
            ->selectRaw("{$paidSql} as principal_paid")
            ->whereRaw("{$dueSql} - {$paidSql} > 0.004", [$asOf]);

        $principalTotal = (float) DB::query()->fromSub((clone $principalQuery)->toBase(), 'overdue')
            ->selectRaw('coalesce(sum(principal_due - principal_paid), 0) as total')
            ->value('total');

        $principal = $principalQuery
            ->with('branch:id,code,name')
            ->orderBy('aksics.application_no')
            ->paginate(self::PER_PAGE, ['*'], 'principal_page')
            ->withQueryString();

        $markupQuery = $this->installments($filters, $user)
            ->whereDate('aksic_amortizations.due_date', '<=', $asOf)
            ->unclaimed()
            ->where('aksic_amortizations.total_interest', '>', 0);

        $markupTotals = (clone $markupQuery)->toBase()
            ->selectRaw('count(*) as installments')
            ->selectRaw('coalesce(sum(aksic_amortizations.total_interest), 0) as markup')
            ->first();

        $markup = $markupQuery
            ->select('aksic_amortizations.*')
            ->with('aksic:id,application_no,account_no,name,gender,branch_id', 'aksic.branch:id,code,name')
            ->orderBy('aksic_amortizations.due_date')
            ->orderBy('aksics.application_no')
            ->paginate(self::PER_PAGE, ['*'], 'markup_page')
            ->withQueryString();

        return ['principal' => $principal, 'principal_total' => $principalTotal, 'markup' => $markup, 'markup_totals' => $markupTotals];
    }

    /**
     * @param  array<string, mixed>  $filters  date_from, date_to (claim date), status, district_id, region_id, branch_id, gender
     * @return array{claims: LengthAwarePaginator, cases: LengthAwarePaginator, totals: object, unallocated: ?object}
     */
    public function reconciliation(array $filters, User $user): array
    {
        $amounts = fn ($query) => $query
            ->selectRaw("coalesce(sum(case when aksic_claims.status <> 'Rejected' then aksic_claim_items.markup_amount else 0 end), 0) as claimed")
            ->selectRaw("coalesce(sum(case when aksic_claims.status = 'Settled' then aksic_claim_items.markup_amount else 0 end), 0) as settled")
            ->selectRaw("coalesce(sum(case when aksic_claims.status = 'Lodged' then aksic_claim_items.markup_amount else 0 end), 0) as outstanding")
            ->selectRaw("coalesce(sum(case when aksic_claims.status = 'Rejected' then aksic_claim_items.markup_amount else 0 end), 0) as rejected");

        $base = fn () => AksicClaimItem::query()
            ->join('aksic_claims', 'aksic_claims.id', '=', 'aksic_claim_items.aksic_claim_id')
            ->whereNull('aksic_claims.deleted_at')
            ->tap(fn ($q) => OfficeAccess::scope($q, $user, 'aksic_claim_items.branch_id'))
            ->when($filters['date_from'] ?? null, fn ($q, $v) => $q->whereDate('aksic_claims.claim_date', '>=', $v))
            ->when($filters['date_to'] ?? null, fn ($q, $v) => $q->whereDate('aksic_claims.claim_date', '<=', $v))
            ->when($filters['status'] ?? null, fn ($q, $v) => $q->where('aksic_claims.status', $v))
            ->when($filters['district_id'] ?? null, fn ($q, $v) => $q->where('aksic_claim_items.district_id', $v))
            ->when($filters['region_id'] ?? null, fn ($q, $v) => $q->where('aksic_claim_items.region_id', $v))
            ->when($filters['branch_id'] ?? null, fn ($q, $v) => $q->where('aksic_claim_items.branch_id', $v))
            ->when($filters['gender'] ?? null, fn ($q, $v) => $q->where('aksic_claim_items.gender', $v));

        $totals = $amounts($base()->toBase())
            ->selectRaw('count(distinct aksic_claim_items.aksic_claim_id) as claims')
            ->selectRaw('count(distinct aksic_claim_items.aksic_id) as cases')
            ->first();

        // Received amounts without a case are a separate line, included in the totals like on the claims page.
        $unallocated = $this->claimService->unallocatedTotals($filters, $user);

        foreach ($unallocated ? ['claimed', 'settled', 'outstanding', 'rejected'] : [] as $amount) {
            $totals->{$amount} = (float) $totals->{$amount} + $unallocated->{$amount};
        }

        $claims = $amounts($base()->toBase())
            ->addSelect('aksic_claims.id', 'aksic_claims.claim_no', 'aksic_claims.claim_date', 'aksic_claims.status', 'aksic_claims.status_date')
            ->selectRaw('count(*) as loans')
            ->groupBy('aksic_claims.id', 'aksic_claims.claim_no', 'aksic_claims.claim_date', 'aksic_claims.status', 'aksic_claims.status_date')
            ->orderByDesc('aksic_claims.claim_date')
            ->orderByDesc('aksic_claims.claim_no')
            ->paginate(self::PER_PAGE, ['*'], 'claims_page')
            ->withQueryString();

        $cases = $amounts($base()->toBase())
            ->join('aksics', 'aksics.id', '=', 'aksic_claim_items.aksic_id')
            ->addSelect('aksics.id', 'aksics.application_no', 'aksics.name')
            ->selectRaw('count(*) as claim_lines')
            ->groupBy('aksics.id', 'aksics.application_no', 'aksics.name')
            ->orderBy('aksics.application_no')
            ->paginate(self::PER_PAGE, ['*'], 'cases_page')
            ->withQueryString();

        return ['claims' => $claims, 'cases' => $cases, 'totals' => $totals, 'unallocated' => $unallocated];
    }

    /**
     * Schedule instalments of approved, visible cases matching the office filters.
     *
     * @param  array<string, mixed>  $filters
     * @return Builder<AksicAmortization>
     */
    private function installments(array $filters, User $user): Builder
    {
        return AksicAmortization::query()
            ->join('aksics', 'aksics.id', '=', 'aksic_amortizations.aksic_id')
            ->whereNull('aksics.deleted_at')
            ->where('aksics.status', 'Approved')
            ->tap(fn ($q) => OfficeAccess::scope($q, $user, 'aksics.branch_id'))
            ->tap(fn ($q) => $this->officeFilters($q, $filters));
    }

    /**
     * Approved, visible cases matching the office filters.
     *
     * @param  array<string, mixed>  $filters
     * @return Builder<Aksic>
     */
    private function cases(array $filters, User $user): Builder
    {
        return Aksic::query()
            ->where('aksics.status', 'Approved')
            ->tap(fn ($q) => OfficeAccess::scope($q, $user, 'aksics.branch_id'))
            ->tap(fn ($q) => $this->officeFilters($q, $filters));
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function officeFilters(Builder $query, array $filters): void
    {
        $query
            ->when($filters['district_id'] ?? null, fn ($q, $v) => $q->where('aksics.district_id', $v))
            ->when($filters['branch_id'] ?? null, fn ($q, $v) => $q->where('aksics.branch_id', $v))
            ->when($filters['region_id'] ?? null, fn ($q, $v) => Aksic::whereCountedRegion($q, (int) $v))
            ->when($filters['gender'] ?? null, fn ($q, $v) => $q->where('aksics.gender', $v));
    }

    /**
     * Mark-up of an instalment when it is not in a live claim, otherwise 0.
     */
    private function claimableMarkupSql(): string
    {
        return "case when exists (select 1 from aksic_claim_installments ci
                join aksic_claim_items i on i.id = ci.aksic_claim_item_id
                join aksic_claims c on c.id = i.aksic_claim_id
                where ci.aksic_id = aksic_amortizations.aksic_id and ci.installment_no = aksic_amortizations.installment_no
                and c.status <> 'Rejected' and c.deleted_at is null)
            then 0 else aksic_amortizations.total_interest end";
    }
}
