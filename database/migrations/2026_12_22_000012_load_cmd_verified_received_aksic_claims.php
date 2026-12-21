<?php

use App\Models\AksicClaim;
use App\Services\AksicClaimService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Log;

/**
 * Posts the department claim rows the CMD checked against the Bank ledger on 21-12-2026 (the CNIC typos in the claim
 * file are corrected, and where only the disbursement date or the amount differs the Bank record is taken as
 * correct), as two further Settled claims for the 30-06-2026 and 30-09-2026 quarters. Where the Bank record date is
 * later than the quarter end, the received amount is posted against the case's first instalment; the difference to
 * the markup due shows as short/excess in the next claim. Rows the CMD asked to hold are not in the data file.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (app(AksicClaimService::class)->loadReceivedFromDataFile(database_path('data/aksic_received_claims_cmd_verdicts.json')) as $line) {
            Log::info('AKSIC received claim loaded', $line);
        }
    }

    public function down(): void
    {
        foreach (json_decode((string) file_get_contents(database_path('data/aksic_received_claims_cmd_verdicts.json')), true, 512, JSON_THROW_ON_ERROR) as $claim) {
            AksicClaim::query()->where('remarks', $claim['remarks'])->get()->each->forceDelete();
        }
    }
};
