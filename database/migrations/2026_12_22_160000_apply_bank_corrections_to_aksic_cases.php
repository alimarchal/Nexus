<?php

use App\Models\Aksic;
use App\Models\AksicClaim;
use App\Services\AksicAmortizationScheduleGenerator;
use App\Services\AksicClaimService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Case corrections sent by the CMD on 22-12-2026 (Markup Ledger Database v48):
 *   - 38244: name spelling, and disbursement date 13-05-2026 instead of 29-05-2026. The first instalment then covers
 *     19 days instead of 3; the later instalments do not change.
 *   - 2193: the first five digits of the CNIC were transposed (28401 instead of 82401).
 *
 * The claims that the data files created are removed and posted again, so the June amount of 38244 is spread over
 * the corrected instalments. The received amounts do not change, and claims entered by users are not touched.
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
        DB::transaction(function (): void {
            $this->correctCnic();
            $this->correctDisbursement();
            $this->repostReceivedClaims();
        });
    }

    public function down(): void
    {
        //
    }

    private function correctCnic(): void
    {
        $aksic = Aksic::query()->where('application_no', '2193')->where('cnic', 'like', '28401-%')->first();

        $aksic?->update(['cnic' => '82401-'.substr($aksic->cnic, 6)]);
    }

    private function correctDisbursement(): void
    {
        $aksic = Aksic::query()->where('application_no', '38244')->whereDate('disbursement_date', '2026-05-29')->first();

        if (! $aksic) {
            return;
        }

        $aksic->update([
            'name' => str_replace('Mehvish', 'Mehwish', $aksic->name),
            'disbursement_date' => '2026-05-13',
        ]);

        if (! $aksic->amortizations()->exists()) {
            return;
        }

        $firstRow = app(AksicAmortizationScheduleGenerator::class)->generate(
            (string) $aksic->principal_amount,
            (int) $aksic->tenure,
            '2026-05-13',
            (string) $aksic->kibor_rate,
            (string) $aksic->spread_rate,
        )[0];

        $aksic->amortizations()->where('installment_no', 1)->firstOrFail()->update($firstRow);
        $aksic->update(['total_interest' => $aksic->amortizations()->sum('total_interest')]);
    }

    private function repostReceivedClaims(): void
    {
        $remarks = collect($this->dataFiles())
            ->flatMap(fn (string $path): array => is_file($path) ? json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR) : [])
            ->pluck('remarks');

        AksicClaim::query()->whereIn('remarks', $remarks)->get()->each->forceDelete();

        foreach (app(AksicClaimService::class)->loadReceivedFromDataFiles($this->dataFiles()) as $line) {
            Log::info('AKSIC received claim loaded', $line);
        }
    }
};
