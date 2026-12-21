<?php

use App\Models\AksicClaim;
use App\Services\AksicClaimService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Log;

/**
 * The received claims were first loaded one data file after the other, so the 30-09-2026 claim had already used the
 * instalments that the extra 30-06-2026 rows belong to and those rows landed on later instalments. The claims that
 * these data files created are removed and posted again in period order (June before September). Claims entered by
 * users, which have their own remarks, are not touched.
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
