<?php

use Database\Seeders\CountrySeeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Loads the full ISO 3166-1 country list, so every country dropdown of the AOF offers all countries instead of the
 * five that were seeded at first. Existing countries are matched on iso2 and keep their ids.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new CountrySeeder)->run();
    }

    public function down(): void
    {
        //
    }
};
