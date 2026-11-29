<?php

use App\Models\Branch;
use App\Models\Region;
use App\Models\Report;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);

    $this->admin = User::factory()->create();
    $this->admin->assignRole('super-admin');

    Report::create(['date' => '2026-10-01', 'branch_name' => 'Muzaffarabad', 'branch_code' => '0001']);
    Report::create(['date' => '2026-10-01', 'branch_name' => 'Mirpur', 'branch_code' => '0002']);
});

test('reports can be filtered by branch name', function () {
    $this->actingAs($this->admin)
        ->get(route('reports.index', ['branch_name' => 'Mirpur']))
        ->assertSuccessful()
        ->assertViewHas('reports', fn ($reports) => $reports->pluck('branch_name')->all() === ['Mirpur']);
});

test('reports can be filtered by branch code', function () {
    $this->actingAs($this->admin)
        ->get(route('reports.index', ['branch_code' => '0001']))
        ->assertViewHas('reports', fn ($reports) => $reports->pluck('branch_code')->all() === ['0001']);
});

test('empty filters keep branch data in the regional deposit report', function (): void {
    $region = Region::create(['name' => 'Test Region']);
    $branch = Branch::factory()->create(['region_id' => $region->id]);

    $response = $this->actingAs($this->admin)->get(route('reports.deposit-advances-reports-region', [
        'filter' => ['branch_id' => '', 'date' => ''],
    ]));

    $response->assertOk();
    expect($response->viewData('dailyPositions')->firstWhere('id', $region->id)->branches->modelKeys())
        ->toBe([$branch->id]);
});
