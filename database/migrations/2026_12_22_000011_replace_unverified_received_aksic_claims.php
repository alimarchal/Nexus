<?php

use App\Models\AksicClaim;
use App\Services\AksicClaimService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Log;

/**
 * The first version of the received-claims load also posted rows whose disbursement date differs from the workbook
 * and one CNIC listed twice. Those claims are removed and reloaded from the verified data file. Where the first
 * version never ran, nothing is removed and the verified claims are already in place.
 */
return new class extends Migration
{
    public function up(): void
    {
        AksicClaim::query()
            ->whereIn('remarks', [
                'Received claim loaded from MArkup_claim_30-06-2026_With_Sanction_Dates.xlsx',
                'Received claim loaded from AKSIC_Markup_Claim_Sep-2026_Revised.xlsx',
            ])
            ->get()
            ->each->forceDelete();

        foreach (app(AksicClaimService::class)->loadReceivedFromDataFile(database_path('data/aksic_received_claims.json')) as $line) {
            Log::info('AKSIC received claim loaded', $line);
        }
    }

    public function down(): void
    {
        //
    }
};
