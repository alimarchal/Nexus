<?php

use App\Models\AksicClaim;
use App\Services\AksicClaimService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Log;

/**
 * Posts the markup the Bank has already received from the department (the 30-06-2026 and 30-09-2026 claims) as
 * Settled claims, so the case ledgers show Markup Received. Only rows whose CNIC, disbursement date and amount all
 * match the department workbook, and whose CNIC appears once in it, are loaded. Future claims are marked received
 * from the claim page ("Mark markup received").
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (app(AksicClaimService::class)->loadReceivedFromDataFile(database_path('data/aksic_received_claims.json')) as $line) {
            Log::info('AKSIC received claim loaded', $line);
        }
    }

    public function down(): void
    {
        foreach (json_decode((string) file_get_contents(database_path('data/aksic_received_claims.json')), true, 512, JSON_THROW_ON_ERROR) as $claim) {
            AksicClaim::query()->where('remarks', $claim['remarks'])->get()->each->forceDelete();
        }
    }
};
