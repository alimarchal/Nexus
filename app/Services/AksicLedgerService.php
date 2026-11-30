<?php

namespace App\Services;

use App\Models\Aksic;
use App\Models\AksicClaimInstallment;
use App\Models\AksicRepayment;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * AKSIC case ledger (issue #238).
 *
 * Built on the fly from what is already stored, so it can never drift from
 * its sources:
 *   - opening row       the disbursed principal (aksics.principal_amount);
 *   - one row per instalment of the amortization schedule: principal due
 *     (installment_per_month) and mark-up due (total_interest), plus the claim
 *     that covers it. Mark-up is "claimed" while that claim is Lodged or
 *     Settled and "received" once it is Settled. Rejected / deleted claims
 *     claim nothing, so the instalment shows as claimable again;
 *   - one row per customer repayment: principal paid and customer share.
 *
 * Running principal balance = disbursed - principal repaid by the customer.
 * Running mark-up receivable = mark-up due so far - mark-up received.
 */
class AksicLedgerService
{
    /**
     * @return array{rows: Collection<int, object>, totals: array<string, float>}
     */
    public function forCase(Aksic $aksic, ?CarbonInterface $asOf = null): array
    {
        $asOf = Carbon::parse($asOf ?? now())->endOfDay();
        $schedule = $aksic->amortizations()->orderBy('installment_no')->get();
        $repayments = $aksic->repayments()->orderBy('payment_date')->orderBy('id')->get();
        $claims = $this->claimsByInstallment($aksic);

        $entries = collect();
        $disbursed = (float) $aksic->principal_amount;
        $openingDate = $aksic->disbursement_date ?? $schedule->first()?->period_start_date;

        $entries->push((object) [
            'type' => 'opening',
            'sort' => [$openingDate?->toDateString() ?? '0000-00-00', 0, 0],
            'date' => $openingDate,
            'installment_no' => null,
            'description' => 'Principal disbursed',
            'principal_due' => 0.0,
            'principal_paid' => 0.0,
            'markup_due' => 0.0,
            'claim_no' => null,
            'claim_status' => null,
            'rejected_claims' => [],
            'markup_claimed' => 0.0,
            'markup_received' => 0.0,
            'customer_paid' => 0.0,
            'opening_principal' => $disbursed,
        ]);

        foreach ($schedule as $row) {
            $claim = $claims->get($row->installment_no, ['live' => null, 'live_amount' => 0.0, 'rejected' => []]);

            $entries->push((object) [
                'type' => 'installment',
                'sort' => [$row->due_date->toDateString(), 1, $row->installment_no],
                'date' => $row->due_date,
                'installment_no' => $row->installment_no,
                'description' => 'Instalment '.$row->installment_no,
                'principal_due' => (float) $row->installment_per_month,
                'principal_paid' => 0.0,
                'markup_due' => (float) $row->total_interest,
                'claim_no' => $claim['live']?->claim_no,
                'claim_status' => $claim['live']?->status,
                'rejected_claims' => $claim['rejected'],
                'markup_claimed' => $claim['live_amount'],
                'markup_received' => $claim['live']?->status === 'Settled' ? $claim['live_amount'] : 0.0,
                'customer_paid' => 0.0,
                'opening_principal' => 0.0,
            ]);
        }

        foreach ($repayments as $repayment) {
            $entries->push((object) [
                'type' => 'repayment',
                'sort' => [$repayment->payment_date->toDateString(), 2, $repayment->getKey()],
                'date' => $repayment->payment_date,
                'installment_no' => null,
                'description' => trim('Repayment ('.$repayment->mode.')'.($repayment->reference ? ' '.$repayment->reference : '')),
                'principal_due' => 0.0,
                'principal_paid' => (float) $repayment->principal_amount,
                'markup_due' => 0.0,
                'claim_no' => null,
                'claim_status' => null,
                'rejected_claims' => [],
                'markup_claimed' => 0.0,
                'markup_received' => 0.0,
                'customer_paid' => (float) $repayment->customer_share_amount,
                'opening_principal' => 0.0,
                'repayment' => $repayment,
            ]);
        }

        $principalBalance = 0.0;
        $markupReceivable = 0.0;

        $rows = $entries
            ->sort(fn (object $a, object $b): int => $a->sort <=> $b->sort)
            ->values()
            ->each(function (object $row) use (&$principalBalance, &$markupReceivable): void {
                $principalBalance += $row->opening_principal - $row->principal_paid;
                $markupReceivable += $row->markup_due - $row->markup_received;
                $row->principal_balance = round($principalBalance, 2);
                $row->markup_receivable = round($markupReceivable, 2);
            });

        $installments = $rows->where('type', 'installment');
        $dueSoFar = $installments->filter(fn (object $row): bool => $row->date->lte($asOf));
        $principalPaid = (float) $repayments->sum('principal_amount');
        $markupClaimed = (float) $installments->sum('markup_claimed');
        $markupReceived = (float) $installments->sum('markup_received');
        $markupScheduled = (float) $installments->sum('markup_due');

        $totals = [
            'disbursed' => round($disbursed, 2),
            'principal_scheduled' => round((float) $installments->sum('principal_due'), 2),
            'principal_due_to_date' => round((float) $dueSoFar->sum('principal_due'), 2),
            'principal_paid' => round($principalPaid, 2),
            'principal_balance' => round($disbursed - $principalPaid, 2),
            'principal_overdue' => round(max(0, (float) $dueSoFar->sum('principal_due') - $principalPaid), 2),
            'customer_paid' => round((float) $repayments->sum('customer_share_amount'), 2),
            'markup_scheduled' => round($markupScheduled, 2),
            'markup_claimed' => round($markupClaimed, 2),
            'markup_received' => round($markupReceived, 2),
            'markup_claim_pending' => round($markupClaimed - $markupReceived, 2),
            'markup_receivable' => round($markupScheduled - $markupReceived, 2),
            'markup_unclaimed_due' => round((float) $dueSoFar->whereNull('claim_no')->sum('markup_due'), 2),
        ];

        return ['rows' => $rows, 'totals' => $totals];
    }

    /**
     * Split a payment: principal first (up to the principal still outstanding),
     * anything beyond that is customer share.
     *
     * @return array{principal_amount: string, customer_share_amount: string}
     */
    public function allocate(Aksic $aksic, string $amount): array
    {
        $repaid = (string) $aksic->repayments()->sum('principal_amount');
        $outstanding = bcsub((string) ($aksic->principal_amount ?? '0'), $repaid, 2);

        if (bccomp($outstanding, '0', 2) < 0) {
            $outstanding = '0.00';
        }

        $principal = bccomp($amount, $outstanding, 2) > 0 ? $outstanding : bcadd($amount, '0', 2);

        return [
            'principal_amount' => $principal,
            'customer_share_amount' => bcsub($amount, $principal, 2),
        ];
    }

    /**
     * @param  array{payment_date: string, amount: string|float|int, mode: string, reference?: ?string, remarks?: ?string}  $data
     */
    public function recordRepayment(Aksic $aksic, array $data): AksicRepayment
    {
        return DB::transaction(function () use ($aksic, $data): AksicRepayment {
            // Serialise payments on the same case so two entries cannot both take the last principal.
            Aksic::query()->whereKey($aksic->getKey())->lockForUpdate()->first();

            $amount = bcadd((string) $data['amount'], '0', 2);

            return $aksic->repayments()->create([
                'payment_date' => $data['payment_date'],
                'amount' => $amount,
                'mode' => $data['mode'],
                'reference' => $data['reference'] ?? null,
                'remarks' => $data['remarks'] ?? null,
            ] + $this->allocate($aksic, $amount));
        });
    }

    /**
     * Only the latest payment of a case may be removed, so the principal /
     * customer share split of the payments before it stays correct.
     */
    public function isLatestRepayment(AksicRepayment $repayment): bool
    {
        $latest = AksicRepayment::query()
            ->where('aksic_id', $repayment->aksic_id)
            ->orderByDesc('payment_date')
            ->orderByDesc('id')
            ->first();

        return $latest?->is($repayment) ?? false;
    }

    /**
     * Live claim (Lodged / Settled) and any rejected claim numbers per instalment.
     *
     * @return Collection<int, array{live: ?object, live_amount: float, rejected: array<int, string>}>
     */
    private function claimsByInstallment(Aksic $aksic): Collection
    {
        return AksicClaimInstallment::query()
            ->where('aksic_claim_installments.aksic_id', $aksic->getKey())
            ->join('aksic_claim_items', 'aksic_claim_items.id', '=', 'aksic_claim_installments.aksic_claim_item_id')
            ->join('aksic_claims', 'aksic_claims.id', '=', 'aksic_claim_items.aksic_claim_id')
            ->whereNull('aksic_claims.deleted_at')
            ->orderBy('aksic_claims.claim_date')
            ->get(['aksic_claim_installments.installment_no', 'aksic_claim_installments.markup_amount', 'aksic_claims.claim_no', 'aksic_claims.status'])
            ->groupBy('installment_no')
            ->map(function (Collection $lines): array {
                $live = $lines->first(fn ($line) => $line->status !== 'Rejected');

                return [
                    'live' => $live ? (object) ['claim_no' => $live->claim_no, 'status' => $live->status] : null,
                    'live_amount' => (float) ($live?->markup_amount ?? 0),
                    'rejected' => $lines->where('status', 'Rejected')->pluck('claim_no')->all(),
                ];
            });
    }
}
