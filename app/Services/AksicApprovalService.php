<?php

namespace App\Services;

use App\Models\Aksic;
use Illuminate\Support\Facades\DB;

/**
 * Approves one AKSIC case: the checks, the markup budget and the saved repayment schedule.
 * Used by the approve buttons and by the import's automatic approval.
 */
class AksicApprovalService
{
    public function __construct(
        private readonly AksicAmortizationScheduleGenerator $scheduleGenerator,
        private readonly AksicBudgetService $budgetService,
    ) {}

    /**
     * Why a case cannot be approved in bulk, or null when it can.
     */
    public function problem(Aksic $aksic): ?string
    {
        if (config('aksic.require_consent_and_sub_category')) {
            $subCategory = $aksic->businessSubCategory;

            if (! $subCategory || (int) $subCategory->parent_id === 0 || (int) $subCategory->parent_id !== (int) $aksic->business_category_id) {
                return 'Business sub-category is not set -- approve it from the case page.';
            }

            if ($aksic->consent_entry !== 'Yes') {
                return 'Consent is not recorded (consent must be Yes).';
            }
        }

        $blockers = $aksic->approvalBlockers();

        return $blockers ? implode(' ', $blockers) : null;
    }

    /**
     * @return array{text: string, enforcement: string}
     */
    public function budgetBreach(Aksic $aksic): array
    {
        $projectedMarkup = (float) collect($this->scheduleGenerator->generate(
            (string) $aksic->principal_amount,
            (int) $aksic->tenure,
            $aksic->disbursement_date->toDateString(),
            (string) $aksic->kibor_rate,
            (string) $aksic->spread_rate,
        ))->sum('total_interest');

        $budgetCheck = $this->budgetService->check($aksic, $projectedMarkup);

        return [
            'text' => collect($budgetCheck['breaches'])
                ->map(fn (array $b): string => $b['scope'].': limit '.number_format($b['limit'], 2)
                    .', used '.number_format($b['used'], 2).', this case '.number_format($b['requested'], 2)
                    .' (short by '.number_format($b['shortfall'], 2).')')
                ->implode(' | '),
            'enforcement' => config('aksic.allow_over_quota') && $budgetCheck['enforcement'] === 'block' ? 'warn' : (string) $budgetCheck['enforcement'],
        ];
    }

    public function approve(Aksic $aksic, ?int $subCategoryId): void
    {
        DB::transaction(function () use ($aksic, $subCategoryId): void {
            if ($subCategoryId !== null) {
                $aksic->update(['business_sub_category_id' => $subCategoryId]);
            }

            $totalInterest = $this->syncSchedule($aksic);

            $aksic->update([
                'status' => 'Approved',
                'total_interest' => $totalInterest,
            ]);
        });
    }

    private function syncSchedule(Aksic $aksic): string
    {
        $rows = $this->scheduleGenerator->generate(
            (string) $aksic->principal_amount,
            (int) $aksic->tenure,
            $aksic->disbursement_date->toDateString(),
            (string) $aksic->kibor_rate,
            (string) $aksic->spread_rate,
        );

        $aksic->amortizations()->forceDelete();
        $aksic->amortizations()->createMany($rows);

        return collect($rows)->reduce(
            fn (string $carry, array $row): string => bcadd($carry, (string) $row['total_interest'], 6),
            '0.000000',
        );
    }
}
