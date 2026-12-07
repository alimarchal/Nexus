<?php

use App\Models\AccountOpeningRequest;
use App\Models\Branch;
use App\Models\Region;
use App\Models\User;
use App\Models\WorkflowQueueMember;
use App\Services\AccountOpeningWorkflow;
use App\Services\Workflow\ObservationService;
use Database\Seeders\BajkAccountOpeningSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Storage;
use Tests\Support\AofActors;

beforeEach(function (): void {
    coreBankingAnswers();
    Storage::fake('public');
    Storage::fake('local');
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(BajkAccountOpeningSeeder::class);
    AofActors::create($this);
    $this->workflow = app(AccountOpeningWorkflow::class);

    // A second region with its own branch, maker, checker and desk officer.
    $this->kotli = Region::factory()->create(['name' => 'Kotli']);
    $this->kotliBranch = Branch::factory()->create(['region_id' => $this->kotli->id, 'name' => 'Kotli Main']);
    $this->kotliMaker = User::factory()->create(['name' => 'Kotli Maker', 'branch_id' => $this->kotliBranch->id]);
    $this->kotliMaker->assignRole(['branch', 'aof-branch-maker']);
    $this->kotliChecker = User::factory()->create(['name' => 'Kotli Checker', 'branch_id' => $this->kotliBranch->id]);
    $this->kotliChecker->assignRole(['branch', 'aof-branch-checker']);
    $this->kotliOfficer = User::factory()->create(['name' => 'Kotli Desk Officer']);
    $this->kotliOfficer->assignRole('aof-desk-officer');
    WorkflowQueueMember::query()->create(['queue_key' => WorkflowQueueMember::regionQueue($this->kotli->id), 'user_id' => $this->kotliOfficer->id]);
});

/** A complete draft started by this maker at their own branch. */
function inboxCase(object $test, User $maker): AccountOpeningRequest
{
    $home = $test->branch;
    $test->branch = Branch::query()->findOrFail($maker->branch_id);
    $request = completeAof($test, $maker);
    $test->branch = $home;

    return $request;
}

/** A case of the given branch people, waiting at the Operations desk. */
function atDesk(object $test, User $maker, User $checker): AccountOpeningRequest
{
    $request = inboxCase($test, $maker);
    app(AccountOpeningWorkflow::class)->submit($request->fresh(), $maker);

    return AofActors::act($request, $checker, 'approve');
}

test('a Muzaffarabad officer sees only Muzaffarabad cases in the queue', function (): void {
    $muzaffarabad = atDesk($this, $this->maker, $this->checker);
    $kotli = atDesk($this, $this->kotliMaker, $this->kotliChecker);

    actAs($this, $this->officer)->get(route('account-openings.inbox'))->assertOk()
        ->assertSee($muzaffarabad->request_number)
        ->assertDontSee($kotli->request_number);
    actAs($this, $this->kotliOfficer)->get(route('account-openings.inbox'))->assertOk()
        ->assertSee($kotli->request_number)
        ->assertDontSee($muzaffarabad->request_number);

    actAs($this, $this->officer)->post(route('account-openings.workflow.pick', $muzaffarabad))->assertSessionHas('success');

    actAs($this, $this->officerTwo)->get(route('account-openings.inbox', ['tab' => 'queue']))->assertOk()->assertDontSee($muzaffarabad->request_number);
    actAs($this, $this->officer)->get(route('account-openings.inbox', ['tab' => 'mine']))->assertOk()->assertSee($muzaffarabad->request_number);
    actAs($this, $this->officer)->get(route('account-openings.inbox', ['tab' => 'queue', 'region_id' => $this->kotli->id]))->assertOk()->assertDontSee($muzaffarabad->request_number);
});

test('the branch checker finds submitted cases of their branch only, and the maker their returned ones', function (): void {
    $request = completeAof($this, $this->maker);
    $this->workflow->submit($request->fresh(), $this->maker);
    $kotli = inboxCase($this, $this->kotliMaker);
    $this->workflow->submit($kotli->fresh(), $this->kotliMaker);

    actAs($this, $this->checker)->get(route('account-openings.inbox'))->assertOk()
        ->assertSee($request->request_number)
        ->assertDontSee($kotli->request_number);

    AofActors::act($request, $this->checker, 'return', ['reason' => 'Fix the address.']);

    actAs($this, $this->maker)->get(route('account-openings.inbox'))->assertOk()->assertSee($request->request_number);
    actAs($this, $this->checker)->get(route('account-openings.inbox'))->assertOk()->assertDontSee($request->request_number);
});

test('open observations are listed for the branch that must answer them', function (): void {
    $request = atDesk($this, $this->maker, $this->checker);
    $this->workflow->engine()->pick($this->workflow->instance($request), $this->officer);
    app(ObservationService::class)->raise($this->workflow->instance($request), $this->officer, ['body' => 'Attach the utility bill.']);
    AofActors::act($request, $this->officer, 'observe', ['reason' => 'Answer please.']);

    actAs($this, $this->checker)->get(route('account-openings.inbox', ['tab' => 'observations']))->assertOk()->assertSee($request->request_number);
    actAs($this, $this->officer)->get(route('account-openings.inbox', ['tab' => 'observations']))->assertOk()->assertSee($request->request_number);
    actAs($this, $this->kotliOfficer)->get(route('account-openings.inbox', ['tab' => 'observations']))->assertOk()->assertDontSee($request->request_number);
});

test('the manager board shows all regions', function (): void {
    $muzaffarabad = atDesk($this, $this->maker, $this->checker);
    atDesk($this, $this->kotliMaker, $this->kotliChecker);
    $this->workflow->engine()->pick($this->workflow->instance($muzaffarabad), $this->officer);

    actAs($this, $this->manager)->get(route('account-openings.desk.board'))->assertOk()
        ->assertSee('Muzaffarabad')
        ->assertSee('Kotli')
        ->assertSee('data-board-cell="'.$this->region->id.':desk_review">1<', false)
        ->assertSee('data-board-cell="'.$this->kotli->id.':desk_review">1<', false)
        ->assertSee('data-workload="'.$this->officer->id.'"', false)
        ->assertSee('Kotli Desk Officer');

    actAs($this, $this->officer)->get(route('account-openings.desk.board'))->assertForbidden();
});

test('after reassign the first officer finds the case under participated with its history', function (): void {
    $request = atDesk($this, $this->maker, $this->checker);
    actAs($this, $this->officer)->post(route('account-openings.workflow.pick', $request))->assertSessionHas('success');

    actAs($this, $this->manager)->post(route('account-openings.desk.reassign'), ['ids' => [$request->id], 'user_id' => $this->officerTwo->id, 'reason' => 'On leave'])
        ->assertSessionHas('success');

    expect($this->workflow->instance($request->fresh())->assigned_user_id)->toBe($this->officerTwo->id);

    actAs($this, $this->officer)->get(route('account-openings.inbox', ['tab' => 'mine']))->assertOk()->assertDontSee($request->request_number);
    actAs($this, $this->officer)->get(route('account-openings.inbox', ['tab' => 'participated']))->assertOk()->assertSee($request->request_number);
    actAs($this, $this->officerTwo)->get(route('account-openings.inbox', ['tab' => 'mine']))->assertOk()->assertSee($request->request_number);
    actAs($this, $this->officer)->get(route('account-openings.show', $request))->assertOk()
        ->assertSee('data-timeline-event="reassigned"', false)
        ->assertSee('On leave');
});

test('a reassignment needs a reason and a member who may work the case', function (): void {
    $request = atDesk($this, $this->maker, $this->checker);

    actAs($this, $this->manager)->post(route('account-openings.desk.reassign'), ['ids' => [$request->id], 'user_id' => $this->officer->id])->assertSessionHasErrors('reason');
    actAs($this, $this->manager)->post(route('account-openings.desk.reassign'), ['ids' => [$request->id], 'user_id' => $this->maker->id, 'reason' => 'Try'])->assertSessionHas('error');
    expect($this->workflow->instance($request->fresh())->assigned_user_id)->toBeNull();

    // An officer of another region can cover for leave (#286).
    actAs($this, $this->manager)->post(route('account-openings.desk.reassign'), ['ids' => [$request->id], 'user_id' => $this->kotliOfficer->id, 'reason' => 'Muzaffarabad desk on leave'])->assertSessionHas('success');
    expect($this->workflow->instance($request->fresh())->assigned_user_id)->toBe($this->kotliOfficer->id);
});

test('desk members screen is forbidden without manage account opening desk', function (): void {
    actAs($this, $this->officer)->get(route('account-openings.desk.members'))->assertForbidden();
    actAs($this, $this->officer)->post(route('account-openings.desk.members.store'), ['queue_key' => WorkflowQueueMember::regionQueue($this->kotli->id), 'user_id' => $this->officer->id])->assertForbidden();

    actAs($this, $this->manager)->get(route('account-openings.desk.members'))->assertOk()
        ->assertSee('Muzaffarabad')->assertSee('Kotli')->assertSee('Compliance')
        ->assertSee('Desk Officer Two');

    $queue = WorkflowQueueMember::regionQueue($this->kotli->id);
    actAs($this, $this->manager)->post(route('account-openings.desk.members.store'), ['queue_key' => $queue, 'user_id' => $this->officer->id])->assertSessionHas('success');
    expect(WorkflowQueueMember::query()->where('queue_key', $queue)->where('user_id', $this->officer->id)->where('is_active', true)->exists())->toBeTrue();

    // A user without the desk permission cannot join a desk queue.
    actAs($this, $this->manager)->post(route('account-openings.desk.members.store'), ['queue_key' => $queue, 'user_id' => $this->maker->id])->assertSessionHas('error');

    $member = WorkflowQueueMember::query()->where('queue_key', $queue)->where('user_id', $this->officer->id)->sole();
    actAs($this, $this->manager)->post(route('account-openings.desk.members.toggle', $member))->assertSessionHas('success');
    expect($member->fresh()->is_active)->toBeFalse();
});
