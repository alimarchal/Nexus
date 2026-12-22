<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Country;
use Illuminate\Database\Seeder;

/**
 * The full ISO 3166-1 country list (database/data/countries.json), used by every country field of the AOF.
 *
 * The countries the forms name most often are listed first and carry their Urdu names; all others follow
 * alphabetically. Rows are matched on iso2, so existing countries keep their ids.
 */
class CountrySeeder extends Seeder
{
    /**
     * @var array<string, array{name_ur: string, sort_order: int}>
     */
    private const PRIORITY = [
        'PK' => ['name_ur' => 'پاکستان', 'sort_order' => 1],
        'US' => ['name_ur' => 'امریکہ', 'sort_order' => 2],
        'GB' => ['name_ur' => 'برطانیہ', 'sort_order' => 3],
        'AE' => ['name_ur' => 'متحدہ عرب امارات', 'sort_order' => 4],
        'SA' => ['name_ur' => 'سعودی عرب', 'sort_order' => 5],
    ];

    private const DEFAULT_SORT_ORDER = 100;

    public function run(): void
    {
        /** @var list<array{iso2: string, iso3: string, name: string, dial_code: string}> $countries */
        $countries = json_decode((string) file_get_contents(database_path('data/countries.json')), true, 512, JSON_THROW_ON_ERROR);

        foreach ($countries as $row) {
            Country::updateOrCreate(
                ['iso2' => $row['iso2']],
                $row + (self::PRIORITY[$row['iso2']] ?? ['sort_order' => self::DEFAULT_SORT_ORDER]) + ['is_active' => true]
            );
        }
    }
}
