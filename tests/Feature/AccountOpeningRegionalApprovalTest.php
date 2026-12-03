<?php

use App\Models\AccountOpeningHistory;
use App\Models\AccountOpeningRequest;
use App\Models\Branch;
use App\Models\Region;
use App\Models\User;
use Database\Seeders\BajkAccountOpeningSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Storage;

/*
 * Three-level workflow: branch maker → branch checker (verify) → regional office (approve), with the request
 * locked for the maker while it is with the checker or the region, and every step in the timeline.
 */
beforeEach(function () {
    config(['account_opening.regional_approval.enabled' => true]);

    Storage::fake('public');
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(BajkAccountOpeningSeeder::class);

    $this->region = Region::factory()->create(['name' => 'Muzaffarabad']);
    $this->otherRegion = Region::factory()->create(['name' => 'Mirpur']);
    $this->branch = Branch::factory()->create(['region_id' => $this->region->id]);
    $this->otherBranch = Branch::factory()->create(['region_id' => $this->otherRegion->id]);

    $this->maker = User::factory()->create(['branch_id' => $this->branch->id]);
    $this->maker->assignRole('branch');

    $this->checker = User::factory()->create(['branch_id' => $this->branch->id]);
    $this->checker->assignRole(['branch', 'aof-checker']);

    $this->regionUser = User::factory()->create(['region_id' => $this->region->id]);
    $this->regionUser->assignRole('region');

    $this->otherRegionUser = User::factory()->create(['region_id' => $this->otherRegion->id]);
    $this->otherRegionUser->assignRole('region');

    $this->otherBranchUser = User::factory()->create(['branch_id' => $this->otherBranch->id]);
    $this->otherBranchUser->assignRole('branch');
});

/** A complete, submitted request made by the branch maker. */
function submittedForRegion(mixed $test): AccountOpeningRequest
{
    $request = completeAof($test, $test->maker);
    submitAs($test, $test->maker, $request);

    return $request->fresh();
}

function verifiedForRegion(mixed $test): AccountOpeningRequest
{
    $request = submittedForRegion($test);
    actAs($test, $test->checker)->post(route('account-openings.verify', $request), ['note' => 'Documents seen in original.'])
        ->assertSessionHasNoErrors();

    return $request->fresh();
}

test('the checker verifies a submitted request and it goes to the region, locked for the maker', function () {
    $request = verifiedForRegion($this);

    expect($request->status)->toBe('verified')
        ->and($request->verified_by)->toBe($this->checker->id)
        ->and($request->verification_note)->toBe('Documents seen in original.')
        ->and($request->isLocked())->toBeFalse();

    actAs($this, $this->maker)->put(route('account-openings.steps.update', [$request, 'compliance']), ['is_pep' => 1])
        ->assertSessionHas('error');
    expect($request->fresh()->customer->individual?->is_pep ?? false)->toBeFalsy();

    $history = AccountOpeningHistory::where('account_opening_request_id', $request->id)->where('event', 'verified')->firstOrFail();
    expect($history->from_status)->toBeIn(['submitted', 'under_review'])
        ->and($history->to_status)->toBe('verified')
        ->and($history->stage)->toBe('checker')
        ->and($history->user_id)->toBe($this->checker->id);
});

test('the checker cannot give the regional approval and the region approves and locks it', function () {
    $request = verifiedForRegion($this);

    actAs($this, $this->checker)->post(route('account-openings.approve', $request))->assertForbidden();
    expect($request->fresh()->status)->toBe('verified');

    actAs($this, $this->regionUser)->get(route('account-openings.show', $request))->assertSuccessful()
        ->assertSee('Regional Approval: Approve &amp; Activate', false);
    expect($request->fresh()->status)->toBe('regional_review');

    actAs($this, $this->regionUser)->post(route('account-openings.approve', $request))->assertSessionHasNoErrors();

    $request->refresh();
    expect($request->status)->toBe('approved')
        ->and($request->isLocked())->toBeTrue()
        ->and($request->approved_by)->toBe($this->regionUser->id)
        ->and($request->cbs_status)->toBe('pending');
});

test('the region cannot approve a request the checker has not verified', function () {
    $request = submittedForRegion($this);

    actAs($this, $this->regionUser)->post(route('account-openings.approve', $request))->assertSessionHas('error');

    expect($request->fresh()->status)->toBe('submitted');
});

test('a region return sends the request back to the maker and through the checker again', function () {
    $request = verifiedForRegion($this);

    actAs($this, $this->regionUser)->post(route('account-openings.reject', $request), ['reason' => 'Nominee CNIC copy missing.'])
        ->assertSessionHasNoErrors();

    $request->refresh();
    expect($request->status)->toBe('rejected')
        ->and($request->returned_stage)->toBe('region')
        ->and($request->return_count)->toBe(1)
        ->and($request->verified_by)->toBeNull();

    actAs($this, $this->maker)->put(route('account-openings.steps.update', [$request, 'compliance']), ['is_pep' => 0])
        ->assertSessionHasNoErrors();
    submitAs($this, $this->maker, $request);

    actAs($this, $this->regionUser)->post(route('account-openings.approve', $request))->assertSessionHas('error');
    expect($request->fresh()->status)->toBe('submitted');

    actAs($this, $this->checker)->post(route('account-openings.verify', $request))->assertSessionHasNoErrors();
    actAs($this, $this->regionUser)->post(route('account-openings.approve', $request))->assertSessionHasNoErrors();

    expect($request->fresh()->status)->toBe('approved');
});

test('the maker cannot verify their own request', function () {
    $this->maker->assignRole('aof-checker');
    $request = submittedForRegion($this);

    actAs($this, $this->maker)->post(route('account-openings.verify', $request))->assertSessionHas('error');

    expect($request->fresh()->status)->toBe('submitted');
});

test('the user who verified a request cannot also give the regional approval', function () {
    $this->checker->assignRole('aof-regional-approver');
    $request = verifiedForRegion($this);

    actAs($this, $this->checker)->post(route('account-openings.approve', $request))->assertSessionHas('error');

    expect($request->fresh()->status)->toBe('verified');
});

test('a region sees only its own branches and cannot act on another region', function () {
    $request = verifiedForRegion($this);

    actAs($this, $this->otherRegionUser)->get(route('account-openings.show', $request))->assertNotFound();
    actAs($this, $this->otherRegionUser)->post(route('account-openings.approve', $request))->assertNotFound();
    expect($request->fresh()->status)->toBe('verified');

    $listed = actAs($this, $this->regionUser)->get(route('account-openings.index', ['filter' => ['queue' => 'region']]))
        ->assertSuccessful()->viewData('accountOpeningRequests');
    expect($listed->pluck('id')->all())->toBe([$request->id]);

    $otherList = actAs($this, $this->otherRegionUser)->get(route('account-openings.index'))->viewData('accountOpeningRequests');
    expect($otherList->total())->toBe(0);
});

test('one branch cannot see another branch', function () {
    $request = submittedForRegion($this);

    actAs($this, $this->otherBranchUser)->get(route('account-openings.show', $request))->assertNotFound();
    expect(actAs($this, $this->otherBranchUser)->get(route('account-openings.index'))->viewData('accountOpeningRequests')->total())->toBe(0);
});

test('an approved request cannot be edited, returned or approved again', function () {
    $request = verifiedForRegion($this);
    actAs($this, $this->regionUser)->post(route('account-openings.approve', $request));

    actAs($this, $this->maker)->put(route('account-openings.steps.update', [$request, 'compliance']), ['is_pep' => 1])
        ->assertSessionHas('error');
    actAs($this, $this->regionUser)->post(route('account-openings.reject', $request), ['reason' => 'Late change'])
        ->assertSessionHas('error');
    actAs($this, $this->checker)->post(route('account-openings.verify', $request))->assertSessionHas('error');

    expect($request->fresh()->status)->toBe('approved')->and($request->fresh()->isLocked())->toBeTrue();
});

test('every print is logged with the user, and the timeline lists each step', function () {
    $request = verifiedForRegion($this);

    actAs($this, $this->checker)->get(route('account-openings.print', $request))->assertSuccessful();
    actAs($this, $this->checker)->get(route('account-openings.print', $request))->assertSuccessful();

    $request->refresh();
    expect($request->print_count)->toBe(2)
        ->and($request->last_printed_by)->toBe($this->checker->id)
        ->and(AccountOpeningHistory::where('account_opening_request_id', $request->id)->where('event', 'printed')->count())->toBe(2);

    actAs($this, $this->regionUser)->post(route('account-openings.approve', $request));

    $events = AccountOpeningHistory::where('account_opening_request_id', $request->id)->orderBy('created_at')->orderBy('id')->pluck('event')->all();
    expect($events)->toContain('submitted', 'verified', 'printed', 'approved');

    actAs($this, $this->regionUser)->get(route('account-openings.show', $request))
        ->assertSee('Timeline')
        ->assertSee($this->maker->name)
        ->assertSee($this->checker->name)
        ->assertSee($this->regionUser->name);
});

test('the list puts each request in the checker or region queue', function () {
    $submitted = submittedForRegion($this);
    $verified = verifiedForRegion($this);

    $stats = actAs($this, $this->regionUser)->get(route('account-openings.index'))->viewData('stats');
    expect($stats['awaiting_checker'])->toBe(1)->and($stats['awaiting_region'])->toBe(1);

    $checkerQueue = actAs($this, $this->checker)->get(route('account-openings.index', ['filter' => ['queue' => 'checker']]))->viewData('accountOpeningRequests');
    expect($checkerQueue->pluck('id')->all())->toBe([$submitted->id]);
});

test('turning regional approval off makes the checker verification the final approval', function () {
    config(['account_opening.regional_approval.enabled' => false]);
    $this->checker->assignRole('aof-regional-approver');
    $request = submittedForRegion($this);

    actAs($this, $this->checker)->post(route('account-openings.approve', $request))->assertSessionHasNoErrors();

    expect($request->fresh()->status)->toBe('approved');
});
