<?php

use App\Models\Aksic;
use App\Models\Branch;
use App\Models\District;
use App\Models\Region;
use App\Models\User;
use App\Services\AksicProgrammeService;
use App\Support\OfficeAccess;
use Illuminate\Support\Facades\Cache;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/*
 * The region table groups cases by the borrower's district region, not by the booking branch's region.
 */
test('a case is counted under its borrower district region, not the booking branch region', function (): void {
    config(['cache.default' => 'array']);
    Cache::flush();
    Permission::firstOrCreate(['name' => OfficeAccess::VIEW_ALL_PERMISSION]);
    $user = User::factory()->create();
    $user->assignRole(Role::firstOrCreate(['name' => 'head-office'])->givePermissionTo(OfficeAccess::VIEW_ALL_PERMISSION));

    $regionA = Region::create(['name' => 'Region A']);
    $regionB = Region::create(['name' => 'Region B']);
    $branchInA = Branch::factory()->create(['region_id' => $regionA->id]);
    $districtInB = District::factory()->create(['region_id' => $regionB->id]);
    $districtInA = District::factory()->create(['region_id' => $regionA->id]);

    Aksic::factory()->count(2)->create(['branch_id' => $branchInA->id, 'district_id' => $districtInB->id, 'status' => 'Pending']);
    Aksic::factory()->create(['branch_id' => $branchInA->id, 'district_id' => $districtInA->id, 'status' => 'Pending']);

    $regions = collect((new AksicProgrammeService)->status($user)['regions'])->keyBy('name');

    expect($regions['Region B']['cases'])->toBe(2)
        ->and($regions['Region A']['cases'])->toBe(1);
});
