<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Issue #307: Marital Status also offers Widowed, Divorced and Separated, before Others. The seeder adds them on a
 * fresh install; this adds them to a database that was seeded before.
 */
return new class extends Migration
{
    /** @var array<string, array{name: string, name_ur: string, sort_order: int}> */
    private const STATUSES = [
        'WIDOWED' => ['name' => 'Widowed', 'name_ur' => 'بیوہ / رنڈوا', 'sort_order' => 3],
        'DIVORCED' => ['name' => 'Divorced', 'name_ur' => 'طلاق یافتہ', 'sort_order' => 4],
        'SEPARATED' => ['name' => 'Separated', 'name_ur' => 'علیحدگی اختیار کردہ', 'sort_order' => 5],
    ];

    public function up(): void
    {
        foreach (self::STATUSES as $code => $status) {
            if (DB::table('marital_statuses')->where('code', $code)->exists()) {
                continue;
            }

            DB::table('marital_statuses')->insert([
                'id' => (string) Str::uuid(),
                'code' => $code,
                ...$status,
                'is_other' => false,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        DB::table('marital_statuses')->where('code', 'MS_OTHERS')->update(['sort_order' => 6, 'updated_at' => now()]);
    }

    public function down(): void
    {
        // A status already given to a customer stays, so no customer loses their answer.
        DB::table('marital_statuses')
            ->whereIn('code', array_keys(self::STATUSES))
            ->whereNotExists(fn ($query) => $query->select(DB::raw(1))->from('customer_individuals')->whereColumn('customer_individuals.marital_status_id', 'marital_statuses.id'))
            ->delete();

        DB::table('marital_statuses')->where('code', 'MS_OTHERS')->update(['sort_order' => 3, 'updated_at' => now()]);
    }
};
