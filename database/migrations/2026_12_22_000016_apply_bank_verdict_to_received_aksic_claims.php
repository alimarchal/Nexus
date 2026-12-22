<?php

use App\Models\AksicClaim;
use App\Services\AksicClaimService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Log;

/**
 * Applies the CMD verdict of 22-12-2026: Rs 787.40 moves from unallocated to case 2512298756, Rs 204.66 from case
 * 2512298756 to 2512319255 and Rs 5,935.07 from case 4216 to 42868. Rs 383.15 stays unallocated. The claims that the
 * data files created are removed and all of them are posted again in period order, so each case takes its own
 * quarter's instalments. Claims entered by users, which have their own remarks, are not touched.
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
