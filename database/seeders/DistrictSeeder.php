<?php

namespace Database\Seeders;

use App\Models\District;
use App\Models\Region;
use Illuminate\Database\Seeder;

class DistrictSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $districts = [
            ['region' => 'Muzaffarabad', 'name' => 'Muzaffarabad'],
            ['region' => 'Muzaffarabad', 'name' => 'Neelum'],
            ['region' => 'Muzaffarabad', 'name' => 'Jhelum Valley'],
            ['region' => 'Rawalakot', 'name' => 'Bagh'],
            ['region' => 'Rawalakot', 'name' => 'Poonch'],
            ['region' => 'Rawalakot', 'name' => 'Haveli'],
            ['region' => 'Rawalakot', 'name' => 'Sudhanoti'],
            ['region' => 'Kotli', 'name' => 'Kotli'],
            ['region' => 'Mirpur', 'name' => 'Mirpur'],
            ['region' => 'Mirpur', 'name' => 'Bhimber'],
        ];

        // Regions by name (RegionSeeder), not by id: ids are not 1..4 after a rolled-back transaction or on a
        // PostgreSQL / MySQL database whose sequence has moved on.
        $regionIds = Region::query()->pluck('id', 'name');

        foreach ($districts as $district) {
            District::create(['region_id' => $regionIds[$district['region']], 'name' => $district['name']]);
        }
    }
}
