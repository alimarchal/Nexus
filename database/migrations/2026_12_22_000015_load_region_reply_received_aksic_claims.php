<?php

use App\Models\AksicClaim;
use App\Services\AksicClaimService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Log;

/**
 * Posts the held claim rows that the CMD resolved on 21-12-2026 (case numbers given by the Bank, and three rows whose
 * case is still unknown as unallocated received). The claims that the data files created are removed and all of them
 * are posted again in period order, so the new June claim takes its own quarter's instalments before September does.
 * Claims entered by users, which have their own remarks, are not touched.
 */
return new class extends Migration
{
    /**
     * @return list<string>
     */
    private function dataFiles(): array
    {
        return [
            database_path('data/aksic_received_claims.json'),
            database_path('data/aksic_received_claims_cmd_verdicts.json'),
            database_path('data/aksic_received_claims_region_replies.json'),
        ];
    }

    public function up(): void
    {
        $remarks = collect($this->dataFiles())
            ->flatMap(fn (string $path): array => is_file($path) ? json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR) : [])
            ->pluck('remarks');

        AksicClaim::query()->whereIn('remarks', $remarks)->get()->each->forceDelete();

        foreach (app(AksicClaimService::class)->loadReceivedFromDataFiles($this->dataFiles()) as $line) {
            Log::info('AKSIC received claim loaded', $line);
        }
    }

    public function down(): void
    {
        //
    }
};
