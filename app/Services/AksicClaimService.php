<?php

namespace App\Services;

use App\Models\Aksic;
use App\Models\AksicClaim;
use App\Models\AksicClaimItem;
use App\Models\AksicClaimUnallocatedReceipt;
use App\Models\Branch;
use App\Models\District;
use App\Models\Region;
use App\Models\User;
use App\Support\OfficeAccess;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * AKSIC claim lodging (Portal Change #5).
 *
 * A claim covers a period and, optionally, one district / region / branch /
 * gender. Each approved loan with schedule instalments falling due inside the
 * period contributes the markup of those instalments. Every claim line records
 * the exact instalments it covers (aksic_claim_installments), and an instalment
 * already in a live (not rejected, not deleted) claim is left out, so the same
 * markup is never claimed twice. A rejected or deleted claim frees its
 * instalments to be claimed again.
 */
class AksicClaimService
{
    public const UNALLOCATED_LABEL = 'Unallocated (case not identified yet)';

    /**
     * @param  array{period_from: string, period_to: string, district_id?: ?int, region_id?: ?int, branch_id?: ?int, gender?: ?string}  $filters
     * @return Collection<int, array<string, mixed>>
     */
    public function eligible(array $filters): Collection
    {
        $from = $filters['period_from'];
        $to = $filters['period_to'];

        $loans = Aksic::query()
            ->where('status', 'Approved')
            // No disbursement date = not disbursed: counted in the quota, never claimed.
            ->whereNotNull('disbursement_date')
            ->whereHas('amortizations', fn ($q) => $this->dueWithin($q, $from, $to)->unclaimed())
            ->when($filters['district_id'] ?? null, fn ($q, $id) => $q->where('district_id', $id))
            ->when($filters['branch_id'] ?? null, fn ($q, $id) => $q->where('branch_id', $id))
            ->when($filters['region_id'] ?? null, fn ($q, $id) => Aksic::whereCountedRegion($q, (int) $id))
            ->when($filters['gender'] ?? null, fn ($q, $gender) => $q->where('gender', $gender))
            ->with([
                'branch:id,code,name,region_id',
                'district:id,name',
                'amortizations' => fn ($q) => $this->dueWithin($q, $from, $to)->unclaimed()->orderBy('installment_no'),
            ])
            ->orderBy('application_no')
            ->get();

        return $loans->map(function (Aksic $aksic): array {
            $rows = $aksic->amortizations;

            return [
                'aksic' => $aksic,
                'aksic_id' => $aksic->getKey(),
                'district_id' => $aksic->district_id,
                'region_id' => $aksic->countedRegionId(),
                'branch_id' => $aksic->branch_id,
                'gender' => $aksic->gender,
                'installments_count' => $rows->count(),
                'principal_outstanding' => round((float) $rows->first()->principal_amount_os, 2),
                'markup_amount' => round((float) $rows->sum('total_interest'), 2),
                'installments' => $rows,
            ];
        })->values();
    }

    /**
     * Instalments whose due date falls inside the claim period (inclusive,
     * compared as dates so a stored time part can never drop the last day).
     */
    private function dueWithin($query, string $from, string $to)
    {
        return $query->whereDate('due_date', '>=', $from)->whereDate('due_date', '<=', $to);
    }

    /**
     * @param  array<string, mixed>  $data  validated claim data (period + filters + claim_date + remarks)
     */
    public function lodge(array $data): ?AksicClaim
    {
        return DB::transaction(function () use ($data): ?AksicClaim {
            $lines = $this->eligible($data);

            if ($lines->isEmpty()) {
                return null;
            }

            $claim = AksicClaim::create([
                'claim_no' => $this->nextClaimNumber($data['claim_date']),
                'claim_date' => $data['claim_date'],
                'period_from' => $data['period_from'],
                'period_to' => $data['period_to'],
                'district_id' => $data['district_id'] ?? null,
                'region_id' => $data['region_id'] ?? null,
                'branch_id' => $data['branch_id'] ?? null,
                'gender' => $data['gender'] ?? null,
                'total_loans' => $lines->count(),
                'total_principal_outstanding' => round($lines->sum('principal_outstanding'), 2),
                'total_markup' => round($lines->sum('markup_amount'), 2),
                'status' => 'Lodged',
                'remarks' => $data['remarks'] ?? null,
            ]);

            foreach ($lines as $line) {
                $item = $claim->items()->create(collect($line)->except(['aksic', 'installments'])->all());

                $item->installments()->createMany($line['installments']->map(fn ($row): array => [
                    'aksic_id' => $row->aksic_id,
                    'aksic_amortization_id' => $row->getKey(),
                    'installment_no' => $row->installment_no,
                    'due_date' => $row->due_date,
                    'markup_amount' => $row->total_interest,
                ])->all());
            }

            return $claim;
        });
    }

    /**
     * Record a claim that the Bank has already received from the department (earlier claims, loaded from the
     * claim workbooks). The claim is created as Settled. For every case the received markup is spread over the
     * case's instalments due up to the end of the period that no live claim covers yet, in proportion to each
     * instalment's scheduled markup, so the claim total is exactly the received amount and the case ledger shows
     * it as Markup Received.
     *
     * @param  array<string, float>  $amounts  received markup keyed by AKSIC case id
     * @param  string|null  $advanceAfter  when no instalment is due by the period end (the Bank record date is later than the department's), post the amount against the case's first unclaimed instalment due after this date
     * @param  array<string, string>  $itemRemarks  a note per case id, kept on the claim line
     * @param  list<array{name: string, cnic?: ?string, row?: ?int, amount: float, remarks?: ?string}>  $unallocated  received amounts whose case is not identified yet; they count in the claim total
     * @return array{claim: ?AksicClaim, recorded: int, skipped: array<string, string>}
     */
    public function recordReceived(array $amounts, string $periodFrom, string $periodTo, string $remarks, ?string $advanceAfter = null, array $itemRemarks = [], array $unallocated = []): array
    {
        return DB::transaction(function () use ($amounts, $periodFrom, $periodTo, $remarks, $advanceAfter, $itemRemarks, $unallocated): array {
            $lines = [];
            $skipped = [];

            Aksic::query()
                ->whereIn('id', array_keys($amounts))
                ->with('branch:id,region_id')
                ->get()
                ->each(function (Aksic $aksic) use ($amounts, $periodTo, $advanceAfter, &$lines, &$skipped): void {
                    $rows = $aksic->amortizations()->unclaimed()->whereDate('due_date', '<=', $periodTo)->orderBy('installment_no')->get();

                    if ($rows->isEmpty() && $advanceAfter !== null) {
                        $rows = $aksic->amortizations()->unclaimed()->whereDate('due_date', '>', $advanceAfter)->orderBy('installment_no')->limit(1)->get();
                    }

                    $scheduled = (float) $rows->sum('total_interest');

                    if ($rows->isEmpty() || $scheduled <= 0) {
                        $skipped[$aksic->getKey()] = 'no unclaimed instalment due by '.$periodTo;

                        return;
                    }

                    $remaining = round((float) $amounts[$aksic->getKey()], 2);
                    $split = $rows->map(function ($row, int $index) use ($rows, $scheduled, $amounts, $aksic, &$remaining): array {
                        $part = $index === $rows->count() - 1
                            ? $remaining
                            : round((float) $amounts[$aksic->getKey()] * (float) $row->total_interest / $scheduled, 2);
                        $remaining = round($remaining - $part, 2);

                        return ['row' => $row, 'amount' => $part];
                    });

                    $lines[] = compact('aksic', 'rows', 'split');
                });

            if ($lines === [] && $unallocated === []) {
                return ['claim' => null, 'recorded' => 0, 'skipped' => $skipped];
            }

            $claim = AksicClaim::create([
                'claim_no' => $this->nextClaimNumber($periodTo),
                'claim_date' => $periodTo,
                'period_from' => $periodFrom,
                'period_to' => $periodTo,
                'total_loans' => count($lines),
                'total_principal_outstanding' => round(collect($lines)->sum(fn (array $l): float => (float) $l['rows']->first()->principal_amount_os), 2),
                'total_markup' => round(collect($lines)->sum(fn (array $l): float => (float) $l['split']->sum('amount')) + collect($unallocated)->sum('amount'), 2),
                'status' => 'Settled',
                'status_date' => $periodTo,
                'remarks' => $remarks,
            ]);

            foreach ($lines as $line) {
                /** @var Aksic $aksic */
                $aksic = $line['aksic'];

                $item = $claim->items()->create([
                    'aksic_id' => $aksic->getKey(),
                    'district_id' => $aksic->district_id,
                    'region_id' => $aksic->countedRegionId(),
                    'branch_id' => $aksic->branch_id,
                    'gender' => $aksic->gender,
                    'installments_count' => $line['rows']->count(),
                    'principal_outstanding' => round((float) $line['rows']->first()->principal_amount_os, 2),
                    'markup_amount' => round((float) $line['split']->sum('amount'), 2),
                ] + (isset($itemRemarks[$aksic->getKey()]) ? ['remarks' => $itemRemarks[$aksic->getKey()]] : []));

                $item->installments()->createMany($line['split']->map(fn (array $part): array => [
                    'aksic_id' => $aksic->getKey(),
                    'aksic_amortization_id' => $part['row']->getKey(),
                    'installment_no' => $part['row']->installment_no,
                    'due_date' => $part['row']->due_date,
                    'markup_amount' => $part['amount'],
                ])->all());
            }

            foreach ($unallocated as $receipt) {
                $claim->unallocatedReceipts()->create([
                    'name' => $receipt['name'],
                    'cnic' => $receipt['cnic'] ?? null,
                    'claim_file_row' => $receipt['row'] ?? null,
                    'amount' => round((float) $receipt['amount'], 2),
                    'remarks' => $receipt['remarks'] ?? null,
                ]);
            }

            return ['claim' => $claim, 'recorded' => count($lines), 'skipped' => $skipped];
        });
    }

    /**
     * CLM-YYYYMM-0001, sequential per claim month.
     */
    private function nextClaimNumber(string $claimDate): string
    {
        $prefix = 'CLM-'.date('Ym', strtotime($claimDate)).'-';

        $last = AksicClaim::withTrashed()
            ->whereLike('claim_no', $prefix.'%')
            ->lockForUpdate()
            ->orderByDesc('claim_no')
            ->value('claim_no');

        $sequence = $last ? ((int) substr($last, -4)) + 1 : 1;

        return $prefix.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Aggregate claim lines for MIS: grouped by district, region, branch or gender.
     *
     * @param  array<string, mixed>  $filters  status / date_from / date_to / district_id / region_id / branch_id / gender
     * @return Collection<int, object{label: string, claims: int, loans: int, principal: float, markup: float}>
     *
     * When a user is given, only claim lines for the branches that user may see are counted. A loan that is in several
     * claims is counted once, and its principal outstanding is the schedule balance on the report date (the "to" date,
     * or today), not the sum of the balances stored on the claim lines.
     */
    public function summary(string $groupBy, array $filters, ?User $user = null): Collection
    {
        $column = match ($groupBy) {
            'region' => 'aksic_claim_items.region_id',
            'branch' => 'aksic_claim_items.branch_id',
            'gender' => 'aksic_claim_items.gender',
            default => 'aksic_claim_items.district_id',
        };

        $lines = fn () => AksicClaimItem::query()
            ->join('aksic_claims', 'aksic_claims.id', '=', 'aksic_claim_items.aksic_claim_id')
            ->whereNull('aksic_claims.deleted_at')
            ->when($user, fn ($q) => OfficeAccess::scope($q, $user, 'aksic_claim_items.branch_id'))
            ->when($filters['status'] ?? null, fn ($q, $v) => $q->where('aksic_claims.status', $v))
            ->when($filters['date_from'] ?? null, fn ($q, $v) => $q->whereDate('aksic_claims.claim_date', '>=', $v))
            ->when($filters['date_to'] ?? null, fn ($q, $v) => $q->whereDate('aksic_claims.claim_date', '<=', $v))
            ->when($filters['district_id'] ?? null, fn ($q, $v) => $q->where('aksic_claim_items.district_id', $v))
            ->when($filters['region_id'] ?? null, fn ($q, $v) => $q->where('aksic_claim_items.region_id', $v))
            ->when($filters['branch_id'] ?? null, fn ($q, $v) => $q->where('aksic_claim_items.branch_id', $v))
            ->when($filters['gender'] ?? null, fn ($q, $v) => $q->where('aksic_claim_items.gender', $v))
            ->selectRaw("{$column} as group_key");

        $rows = $lines()
            ->selectRaw('count(distinct aksic_claim_items.aksic_claim_id) as claims')
            ->selectRaw('count(distinct aksic_claim_items.aksic_id) as loans')
            ->selectRaw('sum(aksic_claim_items.markup_amount) as markup')
            ->groupBy('group_key')
            ->get();

        $balances = DB::table('aksic_amortizations')
            ->whereNull('deleted_at')
            ->whereDate('due_date', '<=', $filters['date_to'] ?? now()->toDateString())
            ->selectRaw('aksic_id, min(principal_balance_after_installment) as balance')
            ->groupBy('aksic_id');

        $principal = DB::query()
            ->fromSub($lines()->addSelect('aksic_claim_items.aksic_id')->distinct(), 'loans')
            ->join('aksics', 'aksics.id', '=', 'loans.aksic_id')
            ->leftJoinSub($balances, 'balances', 'balances.aksic_id', '=', 'loans.aksic_id')
            ->selectRaw('loans.group_key, sum(coalesce(balances.balance, aksics.principal_amount, 0)) as principal')
            ->groupBy('loans.group_key')
            ->get()
            ->mapWithKeys(fn (object $row): array => [(string) $row->group_key => (float) $row->principal]);

        $names = match ($groupBy) {
            'region' => Region::query()->pluck('name', 'id'),
            'branch' => Branch::query()->get(['id', 'code', 'name'])->mapWithKeys(fn ($b) => [$b->id => $b->code.' - '.$b->name]),
            'gender' => collect(),
            default => District::query()->pluck('name', 'id'),
        };

        $summary = $rows->map(fn ($row) => (object) [
            'label' => $groupBy === 'gender'
                ? ($row->group_key ?: 'Not recorded')
                : ($names[$row->group_key] ?? 'Not recorded'),
            'claims' => (int) $row->claims,
            'loans' => (int) $row->loans,
            'principal' => $principal[(string) $row->group_key] ?? 0.0,
            'markup' => (float) $row->markup,
        ])->sortBy('label')->values();

        $unallocated = $this->unallocatedTotals($filters, $user);

        return $unallocated ? $summary->push((object) [
            'label' => self::UNALLOCATED_LABEL,
            'claims' => $unallocated->claims,
            'loans' => 0,
            'principal' => 0.0,
            'markup' => $unallocated->markup,
        ]) : $summary;
    }

    /**
     * The received amounts not tied to a case yet, shown as a separate line of the claim reports. They have no district,
     * region, branch or gender, so there is none when one of those filters is used or the user sees only one office.
     *
     * @param  array<string, mixed>  $filters
     */
    public function unallocatedTotals(array $filters, ?User $user): ?object
    {
        if (($user && ! OfficeAccess::seesAll($user)) || array_filter(Arr::only($filters, ['district_id', 'region_id', 'branch_id', 'gender']))) {
            return null;
        }

        $totals = AksicClaimUnallocatedReceipt::query()
            ->join('aksic_claims', 'aksic_claims.id', '=', 'aksic_claim_unallocated_receipts.aksic_claim_id')
            ->whereNull('aksic_claims.deleted_at')
            ->when($filters['status'] ?? null, fn ($q, $v) => $q->where('aksic_claims.status', $v))
            ->when($filters['date_from'] ?? null, fn ($q, $v) => $q->whereDate('aksic_claims.claim_date', '>=', $v))
            ->when($filters['date_to'] ?? null, fn ($q, $v) => $q->whereDate('aksic_claims.claim_date', '<=', $v))
            ->selectRaw('count(distinct aksic_claim_unallocated_receipts.aksic_claim_id) as claims, sum(aksic_claim_unallocated_receipts.amount) as markup')
            ->selectRaw("sum(case when aksic_claims.status = 'Settled' then aksic_claim_unallocated_receipts.amount else 0 end) as settled")
            ->selectRaw("sum(case when aksic_claims.status = 'Lodged' then aksic_claim_unallocated_receipts.amount else 0 end) as outstanding")
            ->selectRaw("sum(case when aksic_claims.status = 'Rejected' then aksic_claim_unallocated_receipts.amount else 0 end) as rejected")
            ->first();

        if (! $totals || (int) $totals->claims === 0) {
            return null;
        }

        return (object) [
            'claims' => (int) $totals->claims,
            'markup' => (float) $totals->markup,
            'claimed' => (float) $totals->markup - (float) $totals->rejected,
            'settled' => (float) $totals->settled,
            'outstanding' => (float) $totals->outstanding,
            'rejected' => (float) $totals->rejected,
        ];
    }

    /**
     * Posts the received claims listed in a data file (application number => received markup, per claim period) as
     * Settled claims. A claim whose remarks already exist is left alone, so it is safe to run again.
     *
     * @return list<array{period_to: string, in_file: int, found: int, recorded: int, skipped: int}>
     */
    public function loadReceivedFromDataFile(string $path): array
    {
        return $this->loadReceivedFromDataFiles([$path]);
    }

    /**
     * Loads the received claims of several data files in period order, so that each quarter takes its own instalments
     * before a later quarter can use them.
     *
     * @param  list<string>  $paths
     * @return list<array{period_to: string, in_file: int, found: int, recorded: int, skipped: int}>
     */
    public function loadReceivedFromDataFiles(array $paths): array
    {
        if (! Aksic::query()->exists()) {
            return [];
        }

        $claims = [];

        foreach ($paths as $path) {
            if (is_file($path)) {
                array_push($claims, ...json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR));
            }
        }

        usort($claims, fn (array $a, array $b): int => $a['period_to'] <=> $b['period_to']);

        $lastPeriodEnd = collect($claims)->max('period_to');

        $report = [];

        foreach ($claims as $claim) {
            if (AksicClaim::query()->where('remarks', $claim['remarks'])->exists()) {
                continue;
            }

            $caseIds = Aksic::query()->whereIn('application_no', array_map('strval', array_keys($claim['amounts'])))->pluck('id', 'application_no');
            $amounts = [];
            $itemRemarks = [];

            foreach ($claim['amounts'] as $applicationNo => $amount) {
                if (isset($caseIds[$applicationNo])) {
                    $amounts[$caseIds[$applicationNo]] = (float) $amount;

                    if (isset($claim['item_remarks'][$applicationNo])) {
                        $itemRemarks[$caseIds[$applicationNo]] = $claim['item_remarks'][$applicationNo];
                    }
                }
            }

            $result = $this->recordReceived($amounts, $claim['period_from'], $claim['period_to'], $claim['remarks'], ($claim['allow_advance'] ?? false) ? $lastPeriodEnd : null, $itemRemarks, $claim['unallocated'] ?? []);

            $report[] = [
                'period_to' => $claim['period_to'],
                'in_file' => count($claim['amounts']),
                'found' => count($amounts),
                'recorded' => $result['recorded'],
                'skipped' => count($result['skipped']),
            ];
        }

        return $report;
    }
}
