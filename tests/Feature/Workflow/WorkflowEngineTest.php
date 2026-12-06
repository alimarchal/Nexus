<?php

use App\Exceptions\WorkflowException;
use App\Models\Branch;
use App\Models\Region;
use App\Models\User;
use App\Models\WorkflowInstance;
use App\Models\WorkflowObservation;
use App\Models\WorkflowQueueMember;
use App\Services\Workflow\WorkflowEngine;
use Tests\Support\Workflow\BranchSubjectAdapter;
use Tests\Support\WorkflowFixtures;

beforeEach(function (): void {
    $this->version = WorkflowFixtures::linear();
    $this->engine = app(WorkflowEngine::class);
    $this->region = Region::factory()->create();
    $this->branch = Branch::factory()->create(['region_id' => $this->region->id]);

    $this->maker = User::factory()->create(['name' => 'Maker', 'branch_id' => $this->branch->id]);
    $this->maker->givePermissionTo('make account openings');
    $this->checker = User::factory()->create(['name' => 'Checker', 'branch_id' => $this->branch->id]);
    $this->checker->givePermissionTo('check account openings');
    $this->officer = User::factory()->create(['name' => 'Officer One']);
    $this->officer->givePermissionTo('work account opening desk');
    $this->officerTwo = User::factory()->create(['name' => 'Officer Two']);
    $this->officerTwo->givePermissionTo('work account opening desk');
    $this->manager = User::factory()->create(['name' => 'Desk Manager']);
    $this->manager->givePermissionTo('manage account opening desk');
    foreach ([$this->officer, $this->officerTwo] as $member) {
        WorkflowQueueMember::query()->create(['queue_key' => WorkflowQueueMember::regionQueue($this->region->id), 'user_id' => $member->id]);
    }
});

function act(WorkflowInstance $instance, string $action, User $user, array $input = []): WorkflowInstance
{
    $engine = app(WorkflowEngine::class);
    $transition = $engine->availableActions($instance->fresh(), $user)->firstWhere('action', $action);
    expect($transition)->not->toBeNull("{$user->name} has no {$action} action");

    return $engine->perform($instance, $transition->id, $user, $input);
}

function toDesk(object $test): WorkflowInstance
{
    $instance = $test->engine->start($test->branch, $test->maker);
    act($instance, 'submit', $test->maker);

    return act($instance, 'approve', $test->checker);
}

test('start puts the case at the start stage', function (): void {
    $instance = $this->engine->start($this->branch, $this->maker);

    expect($instance->stageKey())->toBe('maker')
        ->and($instance->status)->toBe('active')
        ->and($instance->assigned_user_id)->toBe($this->maker->id)
        ->and($instance->events()->sole()->event)->toBe('started')
        ->and($instance->participants()->pluck('user_id')->all())->toBe([$this->maker->id])
        ->and($this->engine->instanceFor($this->branch)?->id)->toBe($instance->id)
        ->and(BranchSubjectAdapter::$entered)->toBe(['maker']);
});

test('only a maker of the branch can start, and only once', function (): void {
    expect(fn () => $this->engine->start($this->branch, $this->checker))->toThrow(WorkflowException::class);

    $this->engine->start($this->branch, $this->maker);

    expect(fn () => $this->engine->start($this->branch, $this->maker))->toThrow(WorkflowException::class);
});

test('perform moves the case and records the event', function (): void {
    $instance = $this->engine->start($this->branch, $this->maker);

    $instance = act($instance, 'submit', $this->maker, ['note' => 'All papers attached']);

    $event = $instance->events()->get()->last();
    expect($instance->stageKey())->toBe('check')
        ->and($event->event)->toBe('transition')
        ->and($event->action)->toBe('submit')
        ->and($event->from_stage_key)->toBe('maker')
        ->and($event->to_stage_key)->toBe('check')
        ->and($event->note)->toBe('All papers attached')
        ->and($event->actor_name)->toBe('Maker')
        ->and($this->engine->availableActions($instance, $this->maker)->pluck('action')->all())->toBe([]);
});

test('the maker cannot check their own case', function (): void {
    $this->maker->givePermissionTo('check account openings');
    $instance = $this->engine->start($this->branch, $this->maker);
    act($instance, 'submit', $this->maker);

    expect($this->engine->availableActions($instance->fresh(), $this->maker)->pluck('action')->all())->not->toContain('approve');
});

test('reason is required where configured', function (): void {
    $instance = $this->engine->start($this->branch, $this->maker);
    act($instance, 'submit', $this->maker);
    $return = $this->engine->availableActions($instance->fresh(), $this->checker)->firstWhere('action', 'return');

    expect(fn () => $this->engine->perform($instance, $return->id, $this->checker, ['reason' => '  ']))
        ->toThrow(WorkflowException::class, 'A reason is required');

    $instance = $this->engine->perform($instance, $return->id, $this->checker, ['reason' => 'CNIC copy is unclear']);

    expect($instance->stageKey())->toBe('maker')
        ->and($instance->assigned_user_id)->toBe($this->maker->id)
        ->and($instance->events()->get()->last()->reason)->toBe('CNIC copy is unclear');
});

test('a decline ends the case', function (): void {
    $instance = $this->engine->start($this->branch, $this->maker);
    act($instance, 'submit', $this->maker);

    $instance = act($instance, 'decline', $this->checker, ['reason' => 'Customer withdrew']);

    expect($instance->status)->toBe('declined')
        ->and($instance->ended_at)->not->toBeNull()
        ->and($this->engine->availableActions($instance, $this->checker))->toBeEmpty();
});

test('pick is exclusive under a race', function (): void {
    $instance = toDesk($this);

    expect($instance->stageKey())->toBe('desk')
        ->and($instance->assigned_user_id)->toBeNull()
        ->and($instance->queue_key)->toBe(WorkflowQueueMember::regionQueue($this->region->id))
        ->and($this->engine->availableActions($instance, $this->officer))->toBeEmpty();

    $stale = $instance->fresh();
    $this->engine->pick($instance, $this->officer);

    expect(fn () => $this->engine->pick($stale, $this->officerTwo))->toThrow(WorkflowException::class, 'Already picked by Officer One.')
        ->and($instance->fresh()->assigned_user_id)->toBe($this->officer->id)
        ->and($this->engine->availableActions($instance->fresh(), $this->officer)->pluck('action')->all())->toContain('approve');
});

test('a user outside the queue cannot pick', function (): void {
    $instance = toDesk($this);
    $stranger = User::factory()->create();
    $stranger->givePermissionTo('work account opening desk');

    expect(fn () => $this->engine->pick($instance, $stranger))->toThrow(WorkflowException::class);
});

test('reassign moves the case and keeps the old assignee as participant', function (): void {
    $instance = toDesk($this);
    $this->engine->pick($instance, $this->officer);

    expect(fn () => $this->engine->reassign($instance->fresh(), $this->officerTwo, $this->officerTwo, 'Taking it'))->toThrow(WorkflowException::class)
        ->and(fn () => $this->engine->reassign($instance->fresh(), $this->manager, $this->officerTwo, ''))->toThrow(WorkflowException::class, 'A reason is required');

    $this->engine->reassign($instance->fresh(), $this->manager, $this->officerTwo, 'Officer One is on leave');

    $instance->refresh();
    $event = $instance->events()->get()->last();
    expect($instance->assigned_user_id)->toBe($this->officerTwo->id)
        ->and($event->event)->toBe('reassigned')
        ->and($event->reason)->toBe('Officer One is on leave')
        ->and($event->payload)->toMatchArray(['from' => 'Officer One', 'to' => 'Officer Two'])
        ->and($instance->participants()->pluck('user_id')->all())->toContain($this->officer->id, $this->officerTwo->id, $this->manager->id);
});

test('a case assigned to a removed member can be reassigned or put back in the queue', function (): void {
    $instance = toDesk($this);
    $this->engine->pick($instance, $this->officer);
    WorkflowQueueMember::query()->where('user_id', $this->officer->id)->update(['is_active' => false]);

    $this->engine->reassign($instance->fresh(), $this->manager, null, 'Officer One left the desk');
    expect($instance->fresh()->assigned_user_id)->toBeNull();

    $this->engine->reassign($instance->fresh(), $this->manager, $this->officerTwo, 'Covering');
    expect($instance->fresh()->assigned_user_id)->toBe($this->officerTwo->id)
        ->and(fn () => $this->engine->reassign($instance->fresh(), $this->manager, $this->officer, 'Back'))->toThrow(WorkflowException::class);
});

test('actions are refused while a referral is open', function (): void {
    $instance = $this->engine->start($this->branch, $this->maker);
    $submit = $this->engine->availableActions($instance, $this->maker)->firstWhere('action', 'submit');
    BranchSubjectAdapter::$values['blocked'] = 'This request is on hold.';

    expect(fn () => $this->engine->perform($instance, $submit->id, $this->maker))->toThrow(WorkflowException::class, 'This request is on hold.')
        ->and($instance->fresh()->stageKey())->toBe('maker');
});

test('conditional routing takes the first matching transition', function (): void {
    $instance = toDesk($this);
    $this->engine->pick($instance, $this->officer);
    $approve = $this->engine->availableActions($instance->fresh(), $this->officer)->firstWhere('action', 'approve');

    expect(fn () => $this->engine->perform($instance, $approve->id, $this->officer))->toThrow(WorkflowException::class, 'Set Risk first.');

    BranchSubjectAdapter::$values['risk'] = 'high';
    $instance = $this->engine->perform($instance, $approve->id, $this->officer);

    expect($instance->stageKey())->toBe('senior')
        ->and($this->engine->availableActions($instance, $this->manager)->pluck('action')->all())->toBe(['approve']);
});

test('the desk approver cannot also give the senior approval', function (): void {
    $this->officer->givePermissionTo('manage account opening desk');
    $instance = toDesk($this);
    $this->engine->pick($instance, $this->officer);
    BranchSubjectAdapter::$values['risk'] = 'high';
    act($instance, 'approve', $this->officer);

    expect($this->engine->availableActions($instance->fresh(), $this->officer))->toBeEmpty();
});

test('the observation rule blocks approval and the actor drafts are sent with the action', function (): void {
    $instance = toDesk($this);
    $this->engine->pick($instance, $this->officer);
    BranchSubjectAdapter::$values['risk'] = 'low';
    $observation = WorkflowObservation::query()->create([
        'instance_id' => $instance->id, 'body' => 'Mobile number missing', 'status' => 'draft',
        'raised_stage_key' => 'desk', 'raised_by' => $this->officer->id,
    ]);
    $approve = $this->engine->availableActions($instance->fresh(), $this->officer)->firstWhere('action', 'approve');

    expect(fn () => $this->engine->perform($instance, $approve->id, $this->officer))->toThrow(WorkflowException::class, 'Close every observation first.')
        ->and($observation->fresh()->status)->toBe('draft');

    $observation->update(['status' => 'closed']);

    expect($this->engine->perform($instance, $approve->id, $this->officer)->status)->toBe('completed');
});

test('a system stage that answers at once moves straight on', function (): void {
    $instance = toDesk($this);
    $this->engine->pick($instance, $this->officer);
    BranchSubjectAdapter::$systemAction = 'system_accepted';

    $instance = act($instance, 'push_core_banking', $this->officer);

    expect($instance->stageKey())->toBe('done')
        ->and($instance->status)->toBe('completed')
        ->and($instance->events()->get()->last()->action)->toBe('system_accepted');
});

test('a waiting system stage is moved on by the system later', function (): void {
    $instance = toDesk($this);
    $this->engine->pick($instance, $this->officer);
    $instance = act($instance, 'push_core_banking', $this->officer);

    expect($instance->stageKey())->toBe('cbs');

    $this->engine->systemPerform($instance, 'system_accepted');

    expect($instance->fresh()->status)->toBe('completed');
});
