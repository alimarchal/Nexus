<?php

use App\Models\Aksic;
use App\Models\AksicClaim;
use App\Services\AksicClaimService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Log;

/**
 * Posts the markup the Bank has already received from the department (the 30-06-2026 and 30-09-2026 claims) as
 * Settled claims, so the case ledgers show Markup Received and the dashboard / claim pages carry it. Cases are
 * matched by application number; running it again, or on a database that already has the claim, changes nothing.
 * Future claims are marked received from the claim page ("Mark markup received").
 */
return new class extends Migration
{
    public function up(): void
    {
        $path = database_path('data/aksic_received_claims.json');

        if (! is_file($path) || ! Aksic::query()->exists()) {
            return;
        }

        /** @var list<array{period_from: string, period_to: string, remarks: string, amounts: array<string, float>}> $claims */
        $claims = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        $service = app(AksicClaimService::class);

        foreach ($claims as $claim) {
            if (AksicClaim::query()->where('remarks', $claim['remarks'])->exists()) {
                continue;
            }

            $caseIds = Aksic::query()->whereIn('application_no', array_keys($claim['amounts']))->pluck('id', 'application_no');
            $amounts = [];

            foreach ($claim['amounts'] as $applicationNo => $amount) {
                if (isset($caseIds[$applicationNo])) {
                    $amounts[$caseIds[$applicationNo]] = (float) $amount;
                }
            }

            $result = $service->recordReceived($amounts, $claim['period_from'], $claim['period_to'], $claim['remarks']);

            Log::info('AKSIC received claim loaded', [
                'period_to' => $claim['period_to'],
                'cases_in_file' => count($claim['amounts']),
                'cases_found' => count($amounts),
                'recorded' => $result['recorded'],
                'skipped' => count($result['skipped']),
            ]);
        }
    }

    public function down(): void
    {
        $path = database_path('data/aksic_received_claims.json');

        if (! is_file($path)) {
            return;
        }

        foreach (json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR) as $claim) {
            AksicClaim::query()->where('remarks', $claim['remarks'])->get()->each->forceDelete();
        }
    }
};
