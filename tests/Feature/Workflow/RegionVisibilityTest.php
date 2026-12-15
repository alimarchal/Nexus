<?php

use App\Models\Branch;
use App\Models\Region;
use App\Models\RiskCategory;
use App\Models\User;
use App\Models\WorkflowQueueMember;
use App\Services\AccountOpeningWorkflow;
use App\Services\Workflow\Subjects\AccountOpeningSubject;
use Database\Seeders\BajkAccountOpeningSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Storage;
use Tests\Support\AofActors;

/*
 * Issue #286: a Regional Officer (desk officer) sees only their own region's forms, plus any form reassigned to them.
 * The desk manager and Compliance see every region.
 */
beforeEach(function (): void {
    config(['core_banking.sandbox.enabled' => true]);
    Storage::fake('public');
    Storage::fake('local');
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(BajkAccountOpeningSeeder::class);
    AofActors::create($this);
    $this->workflow = app(AccountOpeningWorkflow::class);

    $this->otherRegion = Region::factory()->create(['name' => 'Kotli']);
    $this->otherBranch = Branch::factory()->create(['region_id' => $this->otherRegion->id]);
    $this->otherOfficer = User::factory()->create(['name' => 'Kotli Desk Officer']);
    $this->otherOfficer->assignRole('aof-desk-officer');
    WorkflowQueueMember::query()->create(['queue_key' => WorkflowQueueMember::regionQueue((int) $this->otherRegion->id), 'user_id' => $this->otherOfficer->id]);
});

test('a desk officer cannot open a form from another region', function (): void {
    $request = AofActors::toDesk($this, completeAof($this, $this->maker));

    actAs($this, $this->officer)->get(route('account-openings.show', $request))->assertOk();
    actAs($this, $this->otherOfficer)->get(route('account-openings.show', $request))->assertNotFound();
    actAs($this, $this->otherOfficer)->get(route('account-openings.print', $request))->assertNotFound();
});

test('a desk officer with a region on their profile sees that region, not the others', function (): void {
    $request = AofActors::toDesk($this, completeAof($this, $this->maker));
    $profileOfficer = User::factory()->create(['region_id' => $this->otherRegion->id]);
    $profileOfficer->assignRole('aof-desk-officer');

    actAs($this, $profileOfficer)->get(route('account-openings.show', $request))->assertNotFound();
    $profileOfficer->forceFill(['region_id' => $this->region->id])->save();
    actAs($this, $profileOfficer)->get(route('account-openings.show', $request))->assertOk();
});

test('the list and My work show a desk officer only their own region', function (): void {
    $own = AofActors::toDesk($this, completeAof($this, $this->maker));

    actAs($this, $this->otherOfficer)->get(route('account-openings.index'))->assertOk()->assertDontSee($own->request_number);
    actAs($this, $this->otherOfficer)->get(route('account-openings.inbox', ['tab' => 'queue']))->assertOk()->assertDontSee($own->request_number);
    actAs($this, $this->officer)->get(route('account-openings.index'))->assertOk()->assertSee($own->request_number);
});

test('an officer from another region who is reassigned a case can open and work that case only', function (): void {
    $reassigned = AofActors::toDesk($this, completeAof($this, $this->maker));
    $notReassigned = AofActors::toDesk($this, completeAof($this, $this->maker));
    $instance = $this->workflow->instance($reassigned);

    $this->workflow->engine()->reassign($instance, $this->manager, $this->otherOfficer, 'Muzaffarabad desk on leave');

    actAs($this, $this->otherOfficer)->get(route('account-openings.show', $reassigned))->assertOk();
    actAs($this, $this->otherOfficer)->get(route('account-openings.show', $notReassigned))->assertNotFound();

    app(AccountOpeningSubject::class)->setRiskCategory($reassigned->fresh(), $this->otherOfficer, RiskCategory::query()->where('code', 'LOW')->firstOrFail());
    expect($this->workflow->availableActions($reassigned->fresh(), $this->otherOfficer)->pluck('action')->all())->toContain('approve');

    AofActors::act($reassigned, $this->otherOfficer, 'approve');
    expect($this->workflow->reviewStage($reassigned->fresh()))->toBe('manager_confirm');
});

test('the desk manager and Compliance still see every region', function (): void {
    $otherMaker = User::factory()->create(['branch_id' => $this->otherBranch->id]);
    $otherMaker->assignRole(['branch', 'aof-branch-maker']);
    $this->branch = $this->otherBranch;
    $request = completeAof($this, $otherMaker);
    submitAs($this, $otherMaker, $request); // an unsubmitted draft is its inputter's alone (#322)

    actAs($this, $this->manager)->get(route('account-openings.show', $request))->assertOk();
    actAs($this, $this->compliance)->get(route('account-openings.show', $request))->assertOk();
    actAs($this, $this->officer)->get(route('account-openings.show', $request))->assertNotFound();
});

test('the dashboard shows a desk officer their own region', function (): void {
    actAs($this, $this->officer)->get(route('dashboard.section', 'account-opening'))->assertOk()->assertSee('Accounts: Region: Muzaffarabad');
});
