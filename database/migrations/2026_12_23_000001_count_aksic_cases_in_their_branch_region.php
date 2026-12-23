<?php

use App\Models\Aksic;
use App\Models\AksicClaimItem;
use App\Models\Branch;
use App\Models\Region;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Region rule from the CMD (22-12-2026): a case is counted in the region of its branch, and the borrower's district
 * decides only the quota. Exception: case 414 (Lower Plate branch, district Mirpur) is always counted in Mirpur.
 *
 * Two branches are corrected to the CMD-confirmed branch in the Bank's Markup Ledger Database, because the import
 * template still had the old one: 18193 (0001 to 0002, CMD 01-12-2026) and 30173 (0043 to 0040, CMD 09-12-2026).
 */
return new class extends Migration
{
    /** Application no => [branch code in the import template, confirmed branch code]. */
    private const BRANCHES = ['18193' => ['0001', '0002'], '30173' => ['0043', '0040']];

    public function up(): void
    {
        if (! Schema::hasColumn('aksics', 'counted_region_id')) {
            Schema::table('aksics', function (Blueprint $table): void {
                $table->foreignId('counted_region_id')->nullable()->after('branch_id')->constrained('regions')->nullOnDelete();
            });
        }

        $mirpurId = Region::query()->where('name', 'Mirpur')->value('id');

        if ($mirpurId !== null) {
            Aksic::query()->where('application_no', '414')->first()?->forceFill(['counted_region_id' => $mirpurId])->save();
        }

        foreach (self::BRANCHES as $applicationNo => [$from, $to]) {
            $this->correctBranch((string) $applicationNo, $from, $to);
        }
    }

    public function down(): void
    {
        Schema::table('aksics', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('counted_region_id');
        });
    }

    private function correctBranch(string $applicationNo, string $from, string $to): void
    {
        $branch = Branch::query()->where('code', $to)->first();
        $aksic = Aksic::query()
            ->where('application_no', $applicationNo)
            ->whereIn('branch_id', Branch::query()->where('code', $from)->select('id'))
            ->first();

        if (! $branch || ! $aksic) {
            return;
        }

        $aksic->update(['branch_id' => $branch->id]);

        AksicClaimItem::query()->where('aksic_id', $aksic->getKey())->update(['branch_id' => $branch->id, 'region_id' => $branch->region_id]);
    }
};
