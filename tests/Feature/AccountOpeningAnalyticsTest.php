<?php

use App\Models\AccountOpeningRequest;
use App\Models\Branch;
use App\Models\Region;
use App\Models\User;
use Database\Seeders\BajkAccountOpeningSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(BajkAccountOpeningSeeder::class);

    $this->region = Region::factory()->create(['name' => 'Rawalakot']);
    $this->otherRegion = Region::factory()->create(['name' => 'Kotli']);
    $this->branch = Branch::factory()->create(['region_id' => $this->region->id]);
    $this->sisterBranch = Branch::factory()->create(['region_id' => $this->region->id]);
    $this->otherBranch = Branch::factory()->create(['region_id' => $this->otherRegion->id]);

    $this->branchUser = User::factory()->create(['branch_id' => $this->branch->id]);
    $this->branchUser->assignRole('branch');
    $this->regionUser = User::factory()->create(['region_id' => $this->region->id]);
    $this->regionUser->assignRole('region');
    $this->superAdmin = User::where('email', 'superadmin@example.com')->firstOrFail();
});

/**
 * A request in a given state, with its workflow timestamps set as if it went through the steps.
 *
 * @param  array<string, mixed>  $attributes
 */
function analyticsAof(Branch $branch, string $edition, string $status, array $attributes = []): AccountOpeningRequest
{
    $submitted = now()->subDays(6)->setTime(10, 0);

    $request = AccountOpeningRequest::create(array_merge([
        'request_number' => 'T-'.fake()->unique()->numerify('######'),
        'aof_form_type' => AccountOpeningRequest::FORM_INDIVIDUAL,
        'form_edition' => $edition,
        'branch_id' => $branch->id,
        'request_date' => now()->toDateString(),
        'status' => $status,
        'submitted_at' => $status === 'draft' ? null : $submitted,
        'verified_at' => in_array($status, ['under_review', 'approved'], true) ? $submitted->copy()->addHours(5) : null,
        'approved_at' => $status === 'approved' ? $submitted->copy()->addDays(2) : null,
    ], $attributes));

    if ($edition === AccountOpeningRequest::EDITION_OLD) {
        $request->paperForm()->create(['data' => ['account_nature' => 'individual', 'individual_kind' => 'joint', 'pkr_account_types' => ['pls_saving']]]);
    }

    return $request;
}

test('the new and old form dashboards count only their own edition', function () {
    analyticsAof($this->branch, 'new', 'approved');
    analyticsAof($this->branch, 'new', 'submitted');
    analyticsAof($this->branch, 'old', 'under_review');

    $new = $this->actingAs($this->superAdmin)->get(route('account-openings.analytics', 'new'))->assertSuccessful();
    expect($new->viewData('data')['kpis']['total'])->toBe(2)
        ->and($new->viewData('data')['kpis']['approved'])->toBe(1)
        ->and($new->viewData('data')['kpis']['awaiting_checker'])->toBe(1)
        ->and($new->viewData('counts'))->toBe(['new' => 2, 'old' => 1])
        ->and($new->viewData('data')['mix']['Gender'])->toBe([]);
    $new->assertSee('New form dashboard')->assertSee('Old form dashboard')->assertSee('Branch scorecard');

    $old = $this->actingAs($this->superAdmin)->get(route('account-openings.analytics', 'old'))->assertSuccessful();
    expect($old->viewData('data')['kpis']['total'])->toBe(1)
        ->and($old->viewData('data')['kpis']['awaiting_desk'])->toBe(1)
        ->and($old->viewData('data')['kpis']['awaiting_checker'])->toBe(0)
        ->and($old->viewData('data')['mix']['Single or joint'])->toBe(['Joint' => 1])
        ->and($old->viewData('data')['mix']['Rupee account type'])->toBe(['PLS saving' => 1]);
});

test('a branch sees only its own branch and a region only its own branches', function () {
    analyticsAof($this->branch, 'new', 'approved');
    analyticsAof($this->sisterBranch, 'new', 'approved');
    analyticsAof($this->otherBranch, 'new', 'approved');

    $branchView = actAs($this, $this->branchUser)->get(route('account-openings.analytics'))->assertSuccessful();
    expect($branchView->viewData('data')['kpis']['total'])->toBe(1)
        ->and($branchView->viewData('options')['branches']->pluck('id')->all())->toBe([$this->branch->id]);

    $regionView = actAs($this, $this->regionUser)->get(route('account-openings.analytics'))->assertSuccessful();
    expect($regionView->viewData('data')['kpis']['total'])->toBe(2)
        ->and($regionView->viewData('options')['branches']->pluck('id')->sort()->values()->all())->toBe(collect([$this->branch->id, $this->sisterBranch->id])->sort()->values()->all());

    // A filter for another region's branch cannot widen what the user sees.
    $filtered = $this->actingAs($this->regionUser)->get(route('account-openings.analytics', ['edition' => 'new', 'filter' => ['branch_id' => $this->otherBranch->id]]));
    expect($filtered->viewData('data')['kpis']['total'])->toBe(0);

    expect(actAs($this, $this->superAdmin)->get(route('account-openings.analytics'))->viewData('data')['kpis']['total'])->toBe(3);
});

test('filters narrow the figures', function () {
    analyticsAof($this->branch, 'new', 'approved', ['return_count' => 1, 'returned_stage' => 'region']);
    analyticsAof($this->branch, 'new', 'rejected', ['return_count' => 1, 'returned_stage' => 'checker']);
    analyticsAof($this->otherBranch, 'new', 'draft', ['aof_form_type' => AccountOpeningRequest::FORM_ENTITY]);

    $get = fn (array $filter) => $this->actingAs($this->superAdmin)->get(route('account-openings.analytics', ['edition' => 'new', 'filter' => $filter]))->assertSuccessful()->viewData('data');

    expect($get(['region_id' => $this->region->id])['kpis']['total'])->toBe(2)
        ->and($get(['aof_form_type' => 'entity'])['kpis']['total'])->toBe(1)
        ->and($get(['status' => 'rejected'])['kpis']['total'])->toBe(1)
        ->and($get(['returned' => '1'])['kpis']['total'])->toBe(2)
        ->and($get(['from' => now()->addDay()->toDateString()])['kpis']['total'])->toBe(0);

    $this->actingAs($this->superAdmin)->get(route('account-openings.analytics', ['edition' => 'new', 'filter' => ['status' => 'bogus']]))->assertSessionHasErrors('status');
});

test('turnaround, stage time, funnel and return figures are worked out from the workflow timestamps', function () {
    analyticsAof($this->branch, 'new', 'approved', ['return_count' => 1, 'returned_stage' => 'desk_review']);
    analyticsAof($this->branch, 'new', 'approved');
    analyticsAof($this->branch, 'new', 'under_review');
    analyticsAof($this->branch, 'new', 'draft');

    $data = $this->actingAs($this->superAdmin)->get(route('account-openings.analytics'))->viewData('data');

    expect($data['kpis']['median_tat_days'])->toBe(2.0)
        ->and($data['kpis']['avg_checker_hours'])->toBe(5.0)
        ->and($data['kpis']['approval_rate'])->toBe(67)
        ->and($data['kpis']['return_rate'])->toBe(33)
        ->and(array_column($data['funnel'], 'value'))->toBe([4, 3, 3, 2])
        ->and($data['returns']['by_stage'])->toBe(['Branch checker' => 0, 'Regional Officer' => 1])
        ->and(array_sum($data['monthly']['requests']))->toBe(4)
        ->and($data['turnaround']['values'][array_search('2-3 days', $data['turnaround']['labels'], true)])->toBe(2);
});

test('the analytics page needs the account opening view permission', function () {
    $stranger = User::factory()->create();

    $this->actingAs($stranger)->get(route('account-openings.analytics'))->assertForbidden();
});

test('malformed id filters are a validation error, not a database error', function () {
    $this->actingAs($this->superAdmin)
        ->get(route('account-openings.analytics', ['edition' => 'new', 'filter' => ['product_id' => 'invalid', 'branch_id' => 'x', 'region_id' => '1;drop']]))
        ->assertRedirect()
        ->assertSessionHasErrors(['product_id', 'branch_id', 'region_id']);
});
