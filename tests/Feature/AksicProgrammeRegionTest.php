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
 * A case is counted in the region of its branch. The borrower's district decides only the quota. The Bank can fix
 * another region for a single case.
 */
beforeEach(function (): void {
    config(['cache.default' => 'array']);
    Cache::flush();
    Permission::firstOrCreate(['name' => OfficeAccess::VIEW_ALL_PERMISSION]);
    $this->viewer = User::factory()->create();
    $this->viewer->assignRole(Role::firstOrCreate(['name' => 'head-office'])->givePermissionTo(OfficeAccess::VIEW_ALL_PERMISSION));

    $this->regionA = Region::create(['name' => 'Region A']);
    $this->regionB = Region::create(['name' => 'Mirpur']);
    $this->branchInA = Branch::factory()->create(['region_id' => $this->regionA->id]);
    $this->districtInB = District::factory()->create(['region_id' => $this->regionB->id]);
});

test('a case is counted in its branch region while its district stays the borrower district', function (): void {
    Aksic::factory()->count(2)->create(['branch_id' => $this->branchInA->id, 'district_id' => $this->districtInB->id, 'status' => 'Pending']);

    $status = (new AksicProgrammeService)->status($this->viewer);
    $regions = collect($status['regions'])->keyBy('name');

    expect($regions['Region A']['cases'])->toBe(2)
        ->and($regions['Mirpur']['cases'])->toBe(0)
        ->and(collect($status['districts'])->firstWhere('name', $this->districtInB->name)['cases'])->toBe(2);
});

test('case 414 is always counted in Mirpur, in the region table, the region filter and new claims', function (): void {
    $fixed = Aksic::factory()->create(['application_no' => '414', 'branch_id' => $this->branchInA->id, 'district_id' => $this->districtInB->id, 'status' => 'Pending']);
    Aksic::factory()->create(['branch_id' => $this->branchInA->id, 'district_id' => $this->districtInB->id, 'status' => 'Pending']);

    (require database_path('migrations/2026_12_23_000001_count_aksic_cases_in_their_branch_region.php'))->up();

    $service = new AksicProgrammeService;
    $regions = collect($service->status($this->viewer)['regions'])->keyBy('name');
    $cases = fn (int $regionId): int => $service->dashboard($this->viewer, ['region_id' => $regionId, 'district_id' => null])['kpis']['cases'];

    expect($regions['Mirpur']['cases'])->toBe(1)
        ->and($regions['Region A']['cases'])->toBe(1)
        ->and($cases($this->regionB->id))->toBe(1)
        ->and($cases($this->regionA->id))->toBe(1)
        ->and($fixed->refresh()->countedRegionId())->toBe($this->regionB->id);
});
