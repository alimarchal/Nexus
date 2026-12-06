<?php

namespace Database\Seeders;

use App\Models\User;
// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use App\Support\Workflow\AofSeededUsers;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // User::factory(10)->create();

        $this->call([
            RegionSeeder::class,
            DistrictSeeder::class,
            BranchSeeder::class,
            ContactSeeder::class,
            RolesAndPermissionsSeeder::class,
            DivisionSeeder::class,
            HeadOfficeSeeder::class,
            ComplaintStatusTypeSeeder::class,
            ComplaintCategorySeeder::class,
            CategorySeeder::class,
            AksicBusinessCategorySeeder::class,
            BajkAccountOpeningSeeder::class,
        ]);

        // The account opening route's people (branch makers and checkers, desk officers, desk manager, Compliance).
        // The migration finds no branches on a fresh install, so they are created here once branches and divisions exist.
        AofSeededUsers::install();

        // Sample Account Opening requests for testing: only when asked for in .env (SEED_ACCOUNT_OPENING_DEMO=true).
        // ACCOUNT_OPENING_DEMO_COUNT sets how many. Never run on its own, so a real database is not filled with samples.
        if (filter_var(env('SEED_ACCOUNT_OPENING_DEMO', false), FILTER_VALIDATE_BOOLEAN)) {
            $this->call(AccountOpeningDemoSeeder::class);
        }
    }
}
