<?php

use App\Exceptions\AccountOpeningWorkflowException;
use App\Models\AccountOpeningRequest;
use App\Models\Branch;
use App\Models\Region;
use App\Models\User;
use App\Models\WorkflowEvent;
use App\Models\WorkflowQueueMember;
use App\Services\AccountOpeningWorkflow;
use Database\Seeders\BajkAccountOpeningSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Storage;
use Tests\Support\AofActors;

/*
 * Who sees a request and in which queue it waits: the branch sees its own branch, a regional office its region's
 * branches, the Operations desk every request but works only its own region's queue.
 */
beforeEach(function () {
    coreBankingAnswers();
    Storage::fake('public');
    Storage::fake('local');
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(BajkAccountOpeningSeeder::class);

    AofActors::create($this);
    $this->otherRegion = Region::factory()->create(['name' => 'Mirpur']);
    $this->otherBranch = Branch::factory()->create(['region_id' => $this->otherRegion->id]);

    $this->regionUser = User::factory()->create(['region_id' => $this->region->id]);
    $this->regionUser->assignRole('region');
    $this->otherRegionUser = User::factory()->create(['region_id' => $this->otherRegion->id]);
    $this->otherRegionUser->assignRole('region');
    $this->otherBranchUser = User::factory()->create(['branch_id' => $this->otherBranch->id]);
    $this->otherBranchUser->assignRole('branch');

    $this->otherDeskOfficer = User::factory()->create();
    $this->otherDeskOfficer->assignRole('aof-desk-officer');
    WorkflowQueueMember::query()->create(['queue_key' => WorkflowQueueMember::regionQueue($this->otherRegion->id), 'user_id' => $this->otherDeskOfficer->id]);
});

test('a regional office sees only its own branches and cannot act on a request', function () {
    $request = AofActors::toDesk($this, completeAof($this, $this->maker));

    actAs($this, $this->otherRegionUser)->get(route('account-openings.show', $request))->assertNotFound();
    actAs($this, $this->regionUser)->get(route('account-openings.show', $request))->assertSuccessful()->assertDontSee('data-action="pick"', false);
    actAs($this, $this->regionUser)->post(route('account-openings.workflow.pick', $request))->assertForbidden();

    expect(actAs($this, $this->otherRegionUser)->get(route('account-openings.index'))->viewData('accountOpeningRequests')->total())->toBe(0);
});

test('a desk officer of another region cannot see, pick or act on the request (#286)', function () {
    $request = AofActors::toDesk($this, completeAof($this, $this->maker));

    actAs($this, $this->otherDeskOfficer)->get(route('account-openings.show', $request))->assertNotFound();
    actAs($this, $this->otherDeskOfficer)->post(route('account-openings.workflow.pick', $request))->assertNotFound();
    actAs($this, $this->officer)->get(route('account-openings.show', $request))->assertSee('data-action="pick"', false);

    expect(app(AccountOpeningWorkflow::class)->instance($request->fresh())->assigned_user_id)->toBeNull();
});

test('once picked, the case is the holder\'s: the second officer of the region cannot take it', function () {
    $request = AofActors::toDesk($this, completeAof($this, $this->maker));

    actAs($this, $this->officer)->post(route('account-openings.workflow.pick', $request))->assertSessionHas('success');
    actAs($this, $this->officerTwo)->post(route('account-openings.workflow.pick', $request))->assertSessionHas('error', 'Already picked by Desk Officer.');

    actAs($this, $this->manager)->post(route('account-openings.workflow.reassign', $request), ['user_id' => $this->officerTwo->id, 'reason' => 'Desk Officer is on leave'])
        ->assertSessionHas('success');
    expect(app(AccountOpeningWorkflow::class)->instance($request->fresh())->assigned_user_id)->toBe($this->officerTwo->id);

    actAs($this, $this->officer)->post(route('account-openings.workflow.reassign', $request), ['user_id' => $this->officer->id, 'reason' => 'Mine'])->assertForbidden();
});

test('one branch cannot see another branch', function () {
    $request = completeAof($this, $this->maker);
    submitAs($this, $this->maker, $request);

    actAs($this, $this->otherBranchUser)->get(route('account-openings.show', $request))->assertNotFound();
    expect(actAs($this, $this->otherBranchUser)->get(route('account-openings.index'))->viewData('accountOpeningRequests')->total())->toBe(0);
});

test('a completed request cannot be edited, returned or approved again', function () {
    $request = AofActors::pushed($this, completeAof($this, $this->maker));

    actAs($this, $this->maker)->put(route('account-openings.steps.update', [$request, 'compliance']), ['is_pep' => 1])->assertSessionHas('error');
    foreach (['return', 'approve', 'decline', 'push_core_banking'] as $action) {
        expect(fn () => AofActors::act($request, $this->manager, $action, ['reason' => 'Late change']))->toThrow(AccountOpeningWorkflowException::class);
    }

    expect($request->fresh()->status)->toBe('approved')->and($request->fresh()->isLocked())->toBeTrue();
});

test('every print is logged in the audit trail with the user', function () {
    $request = AofActors::toDesk($this, completeAof($this, $this->maker));

    actAs($this, $this->checker)->postJson(route('account-openings.print.record', $request))->assertSuccessful()->assertJson(['print_count' => 1, 'print_count_label' => '1 time']);
    actAs($this, $this->checker)->postJson(route('account-openings.print.record', $request))->assertSuccessful()->assertJson(['print_count' => 2, 'print_count_label' => '2 times']);

    $request->refresh();
    $prints = WorkflowEvent::query()->where('instance_id', $request->workflow_instance_id)->where('event', 'printed')->get();
    expect($request->print_count)->toBe(2)
        ->and($request->last_printed_by)->toBe($this->checker->id)
        ->and($prints)->toHaveCount(2)
        ->and($prints->pluck('actor_name')->unique()->all())->toBe([$this->checker->name])
        ->and($prints->last()->note)->toStartWith('Print window opened (copy 2)')
        ->and($prints->pluck('from_stage_key')->unique()->all())->toBe([$request->workflowInstance->stageKey()]);
});

test('viewing the print copy does not count as a print (issue #301)', function () {
    $request = AofActors::toDesk($this, completeAof($this, $this->maker));

    actAs($this, $this->checker)->get(route('account-openings.print', $request))->assertSuccessful()
        ->assertSee('data-print-copy', false)
        ->assertSee('aofPrintCopy()', false);

    expect($request->fresh()->print_count)->toBe(0)
        ->and(WorkflowEvent::query()->where('instance_id', $request->workflow_instance_id)->where('event', 'printed')->count())->toBe(0);
});

test('the Print form button prints from the same page and View copy opens the copy (issue #301)', function () {
    $request = AofActors::toDesk($this, completeAof($this, $this->maker));

    actAs($this, $this->checker)->get(route('account-openings.show', $request))->assertSuccessful()
        ->assertSee('x-data="aofPrintButton(', false)
        ->assertSee('data-record-url="'.route('account-openings.print.record', $request).'"', false)
        ->assertSee('data-aof-view-copy', false)
        ->assertDontSee('href="'.route('account-openings.print', $request).'" target="_blank" class="ak-btn ak-btn-outline">Print form</a>', false);
});

test('the list puts each request in the maker, checker or desk queue', function () {
    completeAof($this, $this->maker); // never submitted: only its inputter sees it (#322)
    $returned = completeAof($this, $this->maker);
    submitAs($this, $this->maker, $returned);
    AofActors::act($returned, $this->checker, 'return', ['reason' => 'CNIC copy is not attested']);
    $submitted = completeAof($this, $this->maker);
    submitAs($this, $this->maker, $submitted);
    $atDesk = AofActors::toDesk($this, completeAof($this, $this->maker));

    $stats = actAs($this, $this->manager)->get(route('account-openings.index'))->viewData('stats');
    expect($stats['by_place'])->toMatchArray(['inputter' => 1, 'checker' => 1, 'desk' => 1]);

    $queue = fn (string $key) => actAs($this, $this->manager)->get(route('account-openings.index', ['filter' => ['queue' => $key]]))->viewData('accountOpeningRequests')->pluck('id')->all();
    expect($queue('maker'))->toBe([$returned->id])
        ->and($queue('checker'))->toBe([$submitted->id])
        ->and($queue('desk'))->toBe([$atDesk->id]);
});

test('a branch user without a workflow role only reads the request', function () {
    $reader = User::factory()->create(['branch_id' => $this->branch->id]);
    $reader->assignRole('branch');
    $request = completeAof($this, $this->maker);
    submitAs($this, $this->maker, $request);

    actAs($this, $reader)->get(route('account-openings.show', $request))->assertSuccessful()->assertDontSee('data-action="approve"', false);
    expect(app(AccountOpeningWorkflow::class)->availableActions($request->fresh(), $reader))->toBeEmpty()
        ->and(AccountOpeningRequest::visibleTo($reader)->whereKey($request->id)->exists())->toBeTrue();
});

test('a draft that was never submitted is seen only by the inputter who created it (#322)', function () {
    $draft = completeAof($this, $this->maker);
    $otherMaker = User::factory()->create(['branch_id' => $this->branch->id]);
    $otherMaker->assignRole(['branch', 'aof-branch-maker']);

    actAs($this, $this->maker)->get(route('account-openings.show', $draft))->assertSuccessful();
    expect(actAs($this, $this->maker)->get(route('account-openings.index'))->viewData('accountOpeningRequests')->total())->toBe(1);

    foreach ([$otherMaker, $this->checker, $this->officer, $this->manager] as $user) {
        actAs($this, $user)->get(route('account-openings.show', $draft))->assertNotFound();
        expect(actAs($this, $user)->get(route('account-openings.index'))->viewData('accountOpeningRequests')->total())->toBe(0);
    }
});

test('a submitted or returned form stays visible to the branch checker and the desk (#322)', function () {
    $request = completeAof($this, $this->maker);
    submitAs($this, $this->maker, $request);

    actAs($this, $this->checker)->get(route('account-openings.show', $request))->assertSuccessful();

    $returned = AofActors::act($request, $this->checker, 'return', ['reason' => 'CNIC copy is not attested']);
    expect($returned->status)->toBe('rejected');

    actAs($this, $this->checker)->get(route('account-openings.show', $returned))->assertSuccessful();
    actAs($this, $this->manager)->get(route('account-openings.show', $returned))->assertSuccessful();
});
