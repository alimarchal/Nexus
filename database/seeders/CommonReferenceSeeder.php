<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Currency;
use Illuminate\Database\Seeder;

/**
 * Countries + Currencies.
 *
 * NOTE: Currencies bilkul AOF ke "Type of Account Foreign Currency" box se
 * hain ($USD, GBP, AED, SAR, Euro) + PKR.
 * Countries poori ISO 3166-1 list hain -- CountrySeeder dekhein.
 * Seeder idempotent hai (code par upsert).
 */
class CommonReferenceSeeder extends Seeder
{
    public function run(): void
    {
        (new CountrySeeder)->run();

        $currencies = [
            ['code' => 'PKR', 'name' => 'Pakistani Rupee', 'symbol' => 'Rs', 'is_local' => true, 'sort_order' => 1],
            ['code' => 'USD', 'name' => 'US Dollar', 'symbol' => '$', 'is_local' => false, 'sort_order' => 2],
            ['code' => 'GBP', 'name' => 'Great Britain Pound', 'symbol' => '£', 'is_local' => false, 'sort_order' => 3],
            ['code' => 'EUR', 'name' => 'Euro', 'symbol' => '€', 'is_local' => false, 'sort_order' => 4],
            ['code' => 'AED', 'name' => 'UAE Dirham', 'symbol' => 'د.إ', 'is_local' => false, 'sort_order' => 5],
            ['code' => 'SAR', 'name' => 'Saudi Riyal', 'symbol' => '﷼', 'is_local' => false, 'sort_order' => 6],
            ['code' => 'JPY', 'name' => 'Japanese Yen', 'symbol' => '¥', 'is_local' => false, 'sort_order' => 7],
        ];

        foreach ($currencies as $row) {
            Currency::updateOrCreate(
                ['code' => $row['code']],
                $row + ['is_active' => true]
            );
        }
    }
}
