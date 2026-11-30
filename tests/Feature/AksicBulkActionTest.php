<?php

use App\Models\Aksic;
use App\Models\AksicBusinessCategory;
use App\Models\AksicRule;
use App\Models\Branch;
use App\Models\District;
use App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    foreach (['view aksics', 'approve aksics', 'view all aksic cases'] as $permission) {
        Permission::firstOrCreate(['name' => $permission]);
    }
    Role::create(['name' => 'aksic-approver'])->givePermissionTo(['view aksics', 'approve aksics', 'view all aksic cases']);
    Role::create(['name' => 'aksic-viewer'])->givePermissionTo(['view aksics', 'view all aksic cases']);

    $this->user = User::factory()->create();
    $this->user->assignRole('aksic-approver');

    $this->district = District::factory()->create();
    $this->rule = AksicRule::create([
        'district_id' => $this->district->id,
        'district_name' => $this->district->name,
        'population_percentage' => 16.24,
        'proposed_beneficiaries' => 456,
        'male_percentage' => 48,
        'female_percentage' => 48,
        'special_person_percentage' => 2,
        'transgender_percentage' => 2,
        'requires_site_visit' => true,
        'requires_business_nature' => true,
        'is_active' => true,
    ]);
    $this->branch = Branch::factory()->create(['district_id' => $this->district->id]);
    $this->category = AksicBusinessCategory::create(['name' => 'Retail', 'parent_id' => 0]);
    $this->subCategory = AksicBusinessCategory::create(['name' => 'Grocery', 'parent_id' => $this->category->id]);
});

/**
 * A Pending case that passes every approval rule unless overridden.
 *
 * @param  array<string, mixed>  $attributes
 */
function readyAksic(array $attributes = []): Aksic
{
    return Aksic::factory()->create([
        'district_id' => test()->district->id,
        'branch_id' => test()->branch->id,
        'aksic_rule_id' => test()->rule->id,
        'business_category_id' => test()->category->id,
        'business_sub_category_id' => test()->subCategory->id,
        'business_type' => 'Existing',
        'quota' => 'Male',
        'site_visit_completed' => true,
        'site_visit_date' => '2026-05-05',
        'consent_entry' => 'Yes',
        'status' => 'Pending',
        'total_interest' => null,
        ...$attributes,
    ]);
}

test('bulk approve approves ready cases and reports the skipped ones with the reason', function (): void {
    config(['aksic.require_consent_and_sub_category' => true]);
    $ready = readyAksic();
    $noSiteVisit = readyAksic(['site_visit_completed' => false, 'site_visit_date' => null]);
    $noSubCategory = readyAksic(['business_sub_category_id' => null]);

    $this->actingAs($this->user)
        ->post(route('aksic.bulk'), ['action' => 'approve', 'scope' => 'selected', 'ids' => [$ready->id, $noSiteVisit->id, $noSubCategory->id]])
        ->assertRedirect()
        ->assertSessionHas('success', '1 case approved, 2 skipped.')
        ->assertSessionHas('bulk_skipped_total', 2)
        ->assertSessionHas('bulk_skipped', fn (array $skipped): bool => str_contains(collect($skipped)->pluck('reason')->implode(' '), 'Site visit must be completed')
            && str_contains(collect($skipped)->pluck('reason')->implode(' '), 'Business sub-category is not set'));

    expect($ready->fresh()->status)->toBe('Approved')
        ->and($ready->fresh()->total_interest)->not->toBeNull()
        ->and($ready->amortizations()->count())->toBeGreaterThan(0)
        ->and($noSiteVisit->fresh()->status)->toBe('Pending')
        ->and($noSubCategory->fresh()->status)->toBe('Pending');
});

test('bulk approve of all matching cases respects the list filters and ignores non-pending cases', function (): void {
    $match = readyAksic(['quota' => 'Female']);
    $otherQuota = readyAksic(['quota' => 'Male']);
    $rejected = readyAksic(['quota' => 'Female', 'status' => 'Rejected']);

    $this->actingAs($this->user)
        ->post(route('aksic.bulk'), ['action' => 'approve', 'scope' => 'matching', 'filter' => ['quota' => 'Female']])
        ->assertSessionHas('success', '1 case approved, 0 skipped.');

    expect($match->fresh()->status)->toBe('Approved')
        ->and($otherQuota->fresh()->status)->toBe('Pending')
        ->and($rejected->fresh()->status)->toBe('Rejected');
});

test('bulk reject records who rejected the cases, when and why', function (): void {
    $pending = readyAksic();
    $approved = readyAksic(['status' => 'Approved']);

    $this->actingAs($this->user)
        ->post(route('aksic.bulk'), ['action' => 'reject', 'scope' => 'selected', 'ids' => [$pending->id, $approved->id], 'reason' => 'Duplicate application'])
        ->assertSessionHas('success', '1 case rejected.');

    $pending->refresh();
    expect($pending->status)->toBe('Rejected')
        ->and($pending->rejection_reason)->toBe('Duplicate application')
        ->and($pending->rejected_by)->toBe($this->user->id)
        ->and($pending->rejected_at)->not->toBeNull()
        ->and($approved->fresh()->status)->toBe('Approved');

    $this->actingAs($this->user)->get(route('aksic.index', ['filter' => ['schedule' => 'rejected']]))
        ->assertOk()->assertSee($pending->name);
});

test('bulk reject requires a reason', function (): void {
    $pending = readyAksic();

    $this->actingAs($this->user)
        ->post(route('aksic.bulk'), ['action' => 'reject', 'scope' => 'selected', 'ids' => [$pending->id]])
        ->assertSessionHasErrors('reason');

    expect($pending->fresh()->status)->toBe('Pending');
});

test('bulk actions need the approve aksics permission', function (): void {
    $viewer = User::factory()->create();
    $viewer->assignRole('aksic-viewer');
    $pending = readyAksic();

    $this->actingAs($viewer)
        ->post(route('aksic.bulk'), ['action' => 'approve', 'scope' => 'selected', 'ids' => [$pending->id]])
        ->assertForbidden();

    expect($pending->fresh()->status)->toBe('Pending');
});

test('bulk actions ignore cases outside the user office', function (): void {
    Role::firstOrCreate(['name' => 'branch'])->givePermissionTo(['view aksics', 'approve aksics']);
    $otherBranch = Branch::factory()->create(['district_id' => $this->district->id]);
    $branchUser = User::factory()->create(['branch_id' => $this->branch->id]);
    $branchUser->assignRole('branch');

    $own = readyAksic();
    $foreign = readyAksic(['branch_id' => $otherBranch->id]);

    $this->actingAs($branchUser->fresh())
        ->post(route('aksic.bulk'), ['action' => 'reject', 'scope' => 'selected', 'ids' => [$own->id, $foreign->id], 'reason' => 'Ineligible'])
        ->assertSessionHas('success', '1 case rejected.');

    expect($own->fresh()->status)->toBe('Rejected')
        ->and($foreign->fresh()->status)->toBe('Pending');
});

test('rejected cases free their district quota place', function (): void {
    $this->rule->update(['proposed_beneficiaries' => 1]);
    $existing = readyAksic();

    expect(Aksic::query()->countsTowardQuota()->where('district_id', $this->district->id)->count())->toBe(1);

    $existing->update(['status' => 'Rejected']);

    expect(Aksic::query()->countsTowardQuota()->where('district_id', $this->district->id)->count())->toBe(0);
});

test('a rejected case cannot be approved on its own', function (): void {
    $rejected = readyAksic(['status' => 'Rejected']);

    $this->actingAs($this->user)
        ->post(route('aksic.approve', $rejected), ['business_sub_category_id' => $this->subCategory->id])
        ->assertSessionHas('error', 'Not approved -- this case was rejected.');

    expect($rejected->fresh()->status)->toBe('Rejected');
});

test('the case list offers bulk actions only to approvers', function (): void {
    readyAksic();
    $viewer = User::factory()->create();
    $viewer->assignRole('aksic-viewer');

    $this->actingAs($this->user)->get(route('aksic.index'))
        ->assertOk()->assertSee('Approve selected')->assertSee('Reject selected');
    $this->actingAs($viewer)->get(route('aksic.index'))
        ->assertOk()->assertDontSee('Approve selected');
});

test('consent and sub-category are not needed to approve unless the switch is on', function (): void {
    $case = readyAksic(['business_sub_category_id' => null, 'consent_entry' => null]);

    $this->actingAs($this->user)
        ->post(route('aksic.bulk'), ['action' => 'approve', 'scope' => 'selected', 'ids' => [$case->id]])
        ->assertSessionHas('success', '1 case approved, 0 skipped.');

    config(['aksic.require_consent_and_sub_category' => true]);
    $other = readyAksic(['consent_entry' => 'No']);

    $this->actingAs($this->user)
        ->post(route('aksic.bulk'), ['action' => 'approve', 'scope' => 'selected', 'ids' => [$other->id]])
        ->assertSessionHas('bulk_skipped', fn (array $skipped): bool => str_contains($skipped[0]['reason'], 'Consent'));
});

test('the case list can show only cases that are not disbursed yet', function (): void {
    $open = readyAksic(['disbursement_date' => null, 'name' => 'Open Case Person']);
    $done = readyAksic(['name' => 'Done Case Person']);

    $this->actingAs($this->user)->get(route('aksic.index', ['filter' => ['disbursement' => 'pending']]))
        ->assertOk()->assertSee('Open Case Person')->assertDontSee('Done Case Person');
});

test('the AKSIC guide page opens for case viewers and is linked from the case list', function (): void {
    $this->actingAs($this->user)->get(route('aksic.help'))
        ->assertOk()->assertSee('Lodge Claim')->assertSee(asset('help/aksic/claim-create.png'), false);

    $this->actingAs($this->user)->get(route('aksic.index'))->assertSee(route('aksic.help'), false);

    $this->actingAs(User::factory()->create())->get(route('aksic.help'))->assertForbidden();
});
