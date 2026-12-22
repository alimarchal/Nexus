<?php

use App\Models\Country;
use Database\Seeders\CountrySeeder;

it('offers every ISO country with the forms\' usual countries first and the rest alphabetical', function () {
    $this->seed(CountrySeeder::class);

    $names = Country::active()->ordered()->pluck('name');

    expect($names)->toHaveCount(249)
        ->and($names->take(7)->all())->toBe([
            'Pakistan',
            'United States of America',
            'United Kingdom',
            'United Arab Emirates',
            'Saudi Arabia',
            'Afghanistan',
            'Albania',
        ]);
});

it('keeps the id and Urdu name of a country that was already seeded', function () {
    Country::query()->where('iso2', '!=', 'PK')->delete();
    $pakistan = Country::query()->where('iso2', 'PK')->sole();

    $this->seed(CountrySeeder::class);

    expect(Country::query()->where('iso2', 'PK')->sole())
        ->id->toBe($pakistan->id)
        ->name_ur->toBe('پاکستان')
        ->dial_code->toBe('+92');
});
