<?php

use App\Exceptions\WorkflowException;
use App\Models\Branch;
use App\Models\Region;
use App\Models\User;
use App\Models\WorkflowEvent;
use App\Models\WorkflowInstance;
use App\Models\WorkflowQueueMember;
use App\Models\WorkflowStage;
use App\Models\WorkflowTransition;
use App\Models\WorkflowVersion;
use App\Services\Workflow\VersionPublisher;
use App\Services\Workflow\WorkflowEngine;
use App\Services\Workflow\WorkflowValidator;
use App\Support\Workflow\AofStandardRoute;
use Tests\Support\WorkflowFixtures;

beforeEach(function (): void {
    $this->version = WorkflowFixtures::linear();
    $this->validator = app(WorkflowValidator::class);
    $this->publisher = app(VersionPublisher::class);
    $this->engine = app(WorkflowEngine::class);

    $this->region = Region::factory()->create();
    $this->branch = Branch::factory()->create(['region_id' => $this->region->id]);
    $this->admin = User::factory()->create();
    $this->maker = User::factory()->create(['branch_id' => $this->branch->id]);
    $this->maker->givePermissionTo('make account openings');
    $this->checker = User::factory()->create(['branch_id' => $this->branch->id]);
    $this->checker->givePermissionTo('check account openings');
    $this->officer = User::factory()->create();
    $this->officer->givePermissionTo('work account opening desk');
    WorkflowQueueMember::query()->create(['queue_key' => WorkflowQueueMember::regionQueue($this->region->id), 'user_id' => $this->officer->id]);
    $this->manager = User::factory()->create();
    $this->manager->givePermissionTo('manage account opening desk');
});

/** A fresh draft of the fixture route. */
function draftOf(object $test): WorkflowVersion
{
    return app(VersionPublisher::class)->draftFrom($test->version, $test->admin);
}

function stageIn(WorkflowVersion $version, string $key): WorkflowStage
{
    return $version->stages()->where('key', $key)->sole();
}

function addMove(WorkflowVersion $version, string $from, string $action, string $to, array $attributes = []): WorkflowTransition
{
    return WorkflowTransition::query()->create([
        'version_id' => $version->id, 'from_stage_id' => stageIn($version, $from)->id, 'to_stage_id' => stageIn($version, $to)->id,
        'action' => $action, 'label' => WorkflowTransition::ACTIONS[$action] ?? $action, ...$attributes,
    ]);
}

test('draftFrom copies stages and transitions', function (): void {
    $draft = draftOf($this);

    expect($draft->status)->toBe(WorkflowVersion::STATUS_DRAFT)
        ->and($draft->number)->toBe(2)
        ->and($draft->created_by)->toBe($this->admin->id)
        ->and($draft->stages()->pluck('key')->all())->toBe($this->version->stages()->pluck('key')->all())
        ->and($draft->transitions()->count())->toBe($this->version->transitions()->count())
        ->and($draft->transitions()->pluck('from_stage_id')->merge($draft->transitions()->pluck('to_stage_id'))->unique()->diff($draft->stages()->pluck('id'))->all())->toBe([])
        ->and($draft->transitions()->where('action', 'approve')->whereNotNull('condition')->sole()->condition)->toBe(['all' => [['field' => 'risk', 'op' => '=', 'value' => 'high']]])
        ->and(fn () => draftOf($this))->toThrow(WorkflowException::class, 'A draft of this workflow already exists');
});

test('the fixture route and the AOF standard route validate clean', function (): void {
    expect($this->validator->validate($this->version, forPublish: true))->toBe(['errors' => [], 'warnings' => []]);

    $aof = AofStandardRoute::install();
    expect($this->validator->validate($aof, forPublish: false)['errors'])->toBe([]);
});

test('a stage with no way out is an error', function (): void {
    $draft = draftOf($this);
    $draft->stages()->create(['key' => 'limbo', 'name' => 'Limbo', 'actor_permission' => 'check account openings', 'scope' => 'own_branch', 'sort' => 50]);
    addMove($draft, 'check', 'send_to_maker', 'limbo');

    expect($this->validator->validate($draft->fresh(), false)['errors'])
        ->toContain('Limbo has no way out: add at least one action from it.')
        ->toContain('Limbo cannot reach an end stage.');
});

test('an unreachable stage is an error', function (): void {
    $draft = draftOf($this);
    $draft->stages()->create(['key' => 'island', 'name' => 'Island', 'actor_permission' => 'check account openings', 'scope' => 'own_branch', 'sort' => 50]);
    addMove($draft, 'island', 'approve', 'done');

    expect($this->validator->validate($draft->fresh(), false)['errors'])->toContain('Island cannot be reached from the start stage.');
});

test('a conditional group without a catch-all is an error', function (): void {
    $draft = draftOf($this);
    $draft->transitions()->where('action', 'approve')->whereNull('condition')->where('from_stage_id', stageIn($draft, 'desk')->id)->sole()
        ->update(['condition' => ['all' => [['field' => 'risk', 'op' => '=', 'value' => 'low']]]]);

    expect($this->validator->validate($draft->fresh(), false)['errors'])->toContain('Desk: "Approve" has conditions on every route; add one without a condition (the catch-all).');
});

test('the start, end, permission and condition rules are checked', function (): void {
    $draft = draftOf($this);
    stageIn($draft, 'check')->update(['kind' => 'start']);
    stageIn($draft, 'declined')->update(['kind' => 'work', 'terminal_outcome' => null, 'actor_permission' => 'no such permission', 'scope' => 'all']);
    addMove($draft, 'declined', 'approve', 'done');
    $draft->transitions()->where('action', 'approve')->whereNotNull('condition')->sole()->update(['condition' => ['all' => [['field' => 'salary', 'op' => 'like', 'value' => 'x']]]]);

    $errors = $this->validator->validate($draft->fresh(), false)['errors'];

    expect($errors)->toContain('There must be exactly one start stage (found 2).')
        ->toContain('There must be an end stage with the outcome "declined".')
        ->toContain('Declined: the permission "no such permission" does not exist.')
        ->toContain('Desk: "Approve" uses the condition field "salary", which this workflow does not offer.')
        ->toContain('Desk: "Approve" uses the operator "like", which is not allowed.');
});

test('nobody to act and an empty region queue warn on a draft and block a publish', function (): void {
    WorkflowQueueMember::query()->delete();
    $this->checker->revokePermissionTo('check account openings');

    $draft = $this->validator->validate($this->version, forPublish: false);
    $publish = $this->validator->validate($this->version, forPublish: true);

    expect($draft['errors'])->toBe([])
        ->and($draft['warnings'])->toContain('Check: no active user can act in this stage.')
        ->and($draft['warnings'])->toContain("Desk: the desk queue of {$this->region->name} has no active member.")
        ->and($publish['errors'])->toContain('Check: no active user can act in this stage.');
});

test('an approval at a branch stage without a maker-checker exclusion is a warning', function (): void {
    $draft = draftOf($this);
    $draft->transitions()->where('action', 'approve')->where('from_stage_id', stageIn($draft, 'check')->id)->sole()->update(['exclude_actors' => null]);

    expect($this->validator->validate($draft->fresh(), false)['warnings'])->toContain('Check: "Approve" has no maker-checker exclusion; the maker could approve their own case.');
});

test('publish without mapping removed stages is refused', function (): void {
    $instance = $this->engine->start($this->branch, $this->maker);
    $this->engine->perform($instance, $this->engine->availableActions($instance, $this->maker)->firstWhere('action', 'submit')->id, $this->maker);
    $draft = draftOf($this);
    stageIn($draft, 'check')->delete();
    addMove($draft, 'maker', 'submit', 'desk');
    addMove($draft, 'desk', 'decline', 'declined', ['requires_reason' => true]);

    expect($this->publisher->removedStagesInUse($draft->fresh()))->toBe(['check' => 1])
        ->and(fn () => $this->publisher->publish($draft->fresh(), $this->admin, 'Drop the branch check', []))->toThrow(WorkflowException::class, 'Choose where the cases at Check go')
        ->and(fn () => $this->publisher->publish($draft->fresh(), $this->admin, 'Drop the branch check', ['check' => 'nowhere']))->toThrow(WorkflowException::class, 'Choose where the cases at Check go')
        ->and(fn () => $this->publisher->publish($draft->fresh(), $this->admin, '  ', ['check' => 'desk']))->toThrow(WorkflowException::class, 'change note');

    stageIn($draft, 'maker')->update(['kind' => 'work']);
    expect(fn () => $this->publisher->publish($draft->fresh(), $this->admin, 'Broken', ['check' => 'desk']))->toThrow(WorkflowException::class, 'exactly one start stage')
        ->and($draft->fresh()->status)->toBe(WorkflowVersion::STATUS_DRAFT)
        ->and($instance->fresh()->version_id)->toBe($this->version->id);
});

test('publish moves running cases and records version_moved', function (): void {
    $atMaker = $this->engine->start($this->branch, $this->maker);
    $startAt = function (): WorkflowInstance {
        $branch = Branch::factory()->create(['region_id' => $this->region->id]);
        $maker = User::factory()->create(['branch_id' => $branch->id]);
        $maker->givePermissionTo('make account openings');

        return $this->engine->start($branch, $maker);
    };
    $atCheck = $startAt();
    $this->engine->perform($atCheck, $this->engine->availableActions($atCheck, $atCheck->assignee)->firstWhere('action', 'submit')->id, $atCheck->assignee);
    $done = $startAt();
    $done->forceFill(['status' => 'completed', 'current_stage_id' => stageIn($this->version, 'done')->id])->save();

    $draft = draftOf($this);
    stageIn($draft, 'maker')->update(['name' => 'Branch maker']);
    stageIn($draft, 'check')->delete();
    addMove($draft, 'maker', 'submit', 'desk');
    addMove($draft, 'desk', 'decline', 'declined', ['requires_reason' => true]);

    $this->publisher->publish($draft->fresh(), $this->admin, 'Straight to the desk', ['check' => 'desk']);

    $draft->refresh();
    $atMaker->refresh();
    $atCheck->refresh();
    $moved = WorkflowEvent::query()->where('instance_id', $atCheck->id)->where('event', 'version_moved')->sole();

    expect($draft->status)->toBe(WorkflowVersion::STATUS_PUBLISHED)
        ->and($draft->published_by)->toBe($this->admin->id)
        ->and($draft->change_note)->toBe('Straight to the desk')
        ->and($draft->definition->active_version_id)->toBe($draft->id)
        ->and($this->version->fresh()->status)->toBe(WorkflowVersion::STATUS_RETIRED)
        ->and($atMaker->version_id)->toBe($draft->id)
        ->and($atMaker->stageKey())->toBe('maker')
        ->and($atMaker->assigned_user_id)->toBe($this->maker->id)
        ->and($atCheck->version_id)->toBe($draft->id)
        ->and($atCheck->stageKey())->toBe('desk')
        ->and($atCheck->assigned_user_id)->toBeNull()
        ->and($moved->from_stage_key)->toBe('check')
        ->and($moved->to_stage_key)->toBe('desk')
        ->and($moved->version_id)->toBe($draft->id)
        ->and($moved->payload)->toBe(['from_version' => 1, 'to_version' => 2])
        ->and($moved->actor_user_id)->toBe($this->admin->id)
        ->and($done->fresh()->version_id)->toBe($this->version->id)
        ->and(WorkflowEvent::query()->where('event', 'version_moved')->count())->toBe(2);

    // The moved case works on the new version: the desk officer picks it there.
    $this->engine->pick($atCheck, $this->officer);
    expect($atCheck->fresh()->assigned_user_id)->toBe($this->officer->id)->and($atCheck->fresh()->stage->version_id)->toBe($draft->id);
});

test('running cases cannot be mapped into a closing or automatic stage', function (): void {
    $instance = $this->engine->start($this->branch, $this->maker);
    $this->engine->perform($instance, $this->engine->availableActions($instance, $this->maker)->firstWhere('action', 'submit')->id, $this->maker);
    $draft = draftOf($this);
    stageIn($draft, 'check')->delete();
    addMove($draft, 'maker', 'submit', 'desk');
    addMove($draft, 'desk', 'decline', 'declined', ['requires_reason' => true]);

    expect(fn () => $this->publisher->publish($draft->fresh(), $this->admin, 'Drop the check', ['check' => 'declined']))
        ->toThrow(WorkflowException::class, 'Choose where the cases at Check go')
        ->and($instance->fresh()->version_id)->toBe($this->version->id);
});
