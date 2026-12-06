<?php

use App\Models\Branch;
use App\Models\Region;
use App\Models\User;
use App\Models\WorkflowDefinition;
use App\Models\WorkflowEvent;
use App\Models\WorkflowInstance;
use App\Models\WorkflowQueueMember;
use App\Models\WorkflowTransition;
use App\Services\Workflow\ActorResolver;
use Spatie\Permission\Models\Permission;
use Tests\Support\Workflow\BranchSubjectAdapter;

beforeEach(function (): void {
    config(['workflow.subjects.branch_test' => BranchSubjectAdapter::class]);
    foreach (['make account openings', 'check account openings', 'work account opening desk'] as $permission) {
        Permission::findOrCreate($permission);
    }

    $definition = WorkflowDefinition::query()->create(['key' => 'branch_test', 'subject_type' => 'branch', 'name' => 'Test']);
    $version = $definition->versions()->create(['number' => 1, 'status' => 'published']);
    $definition->update(['active_version_id' => $version->id]);

    $stage = fn (string $key, array $attributes) => $version->stages()->create(['key' => $key, 'name' => ucfirst($key), ...$attributes]);
    $this->maker = $stage('maker', ['kind' => 'start', 'actor_permission' => 'make account openings', 'scope' => 'own_branch', 'queue_mode' => 'creator']);
    $this->checker = $stage('checker', ['actor_permission' => 'check account openings', 'scope' => 'own_branch']);
    $this->desk = $stage('desk', ['actor_permission' => 'work account opening desk', 'scope' => 'region_desk', 'queue_mode' => 'shared_pick']);

    $this->approve = WorkflowTransition::query()->create([
        'version_id' => $version->id, 'from_stage_id' => $this->checker->id, 'to_stage_id' => $this->desk->id,
        'action' => 'approve', 'label' => 'Approve', 'exclude_actors' => ['maker:submit'],
    ]);
    $this->forward = WorkflowTransition::query()->create([
        'version_id' => $version->id, 'from_stage_id' => $this->desk->id, 'to_stage_id' => $this->desk->id,
        'action' => 'clear', 'label' => 'Clear',
    ]);

    $this->region = Region::factory()->create();
    $this->branch = Branch::factory()->create(['region_id' => $this->region->id]);
    $this->instance = WorkflowInstance::query()->create([
        'subject_type' => 'branch', 'subject_id' => (string) $this->branch->id, 'definition_id' => $definition->id,
        'version_id' => $version->id, 'current_stage_id' => $this->checker->id, 'status' => 'active',
    ]);
    $this->resolver = app(ActorResolver::class);
});

function staff(array $attributes, string ...$permissions): User
{
    $user = User::factory()->create($attributes);
    $user->givePermissionTo($permissions);

    return $user;
}

test('a branch checker of the same branch can act, one of another branch cannot', function (): void {
    $own = staff(['branch_id' => $this->branch->id], 'check account openings');
    $other = staff(['branch_id' => Branch::factory()->create()->id], 'check account openings');
    $noPermission = staff(['branch_id' => $this->branch->id]);

    expect($this->resolver->canActInStage($this->instance, $own, $this->checker))->toBeTrue()
        ->and($this->resolver->canActInStage($this->instance, $other, $this->checker))->toBeFalse()
        ->and($this->resolver->canActInStage($this->instance, $noPermission, $this->checker))->toBeFalse();
});

test('a desk officer outside the region queue cannot act', function (): void {
    $member = staff([], 'work account opening desk');
    $outsider = staff([], 'work account opening desk');
    $otherRegion = staff([], 'work account opening desk');
    WorkflowQueueMember::query()->create(['queue_key' => WorkflowQueueMember::regionQueue($this->region->id), 'user_id' => $member->id]);
    WorkflowQueueMember::query()->create(['queue_key' => WorkflowQueueMember::regionQueue(Region::factory()->create()->id), 'user_id' => $otherRegion->id]);
    WorkflowQueueMember::query()->create(['queue_key' => WorkflowQueueMember::regionQueue($this->region->id), 'user_id' => $outsider->id, 'is_active' => false]);

    expect($this->resolver->canActInStage($this->instance, $member, $this->desk))->toBeTrue()
        ->and($this->resolver->canActInStage($this->instance, $outsider, $this->desk))->toBeFalse()
        ->and($this->resolver->canActInStage($this->instance, $otherRegion, $this->desk))->toBeFalse()
        ->and($this->resolver->eligibleUsers($this->desk, $this->branch->id)->pluck('id')->all())->toBe([$member->id]);
});

test('a shared pick stage needs the case assigned to the user', function (): void {
    $member = staff([], 'work account opening desk');
    WorkflowQueueMember::query()->create(['queue_key' => WorkflowQueueMember::regionQueue($this->region->id), 'user_id' => $member->id]);
    $this->instance->update(['current_stage_id' => $this->desk->id]);

    expect($this->resolver->canPerform($this->instance, $member, $this->forward))->toBeFalse();

    $this->instance->update(['assigned_user_id' => $member->id]);

    expect($this->resolver->canPerform($this->instance->fresh(), $member, $this->forward))->toBeTrue();
});

test('an excluded maker cannot check', function (): void {
    $makerChecker = staff(['branch_id' => $this->branch->id], 'make account openings', 'check account openings');
    $checker = staff(['branch_id' => $this->branch->id], 'check account openings');
    WorkflowEvent::query()->create([
        'instance_id' => $this->instance->id, 'event' => 'transition', 'action' => 'submit',
        'from_stage_key' => 'maker', 'to_stage_key' => 'checker', 'actor_user_id' => $makerChecker->id,
    ]);

    expect($this->resolver->canPerform($this->instance, $makerChecker, $this->approve))->toBeFalse()
        ->and($this->resolver->canPerform($this->instance, $checker, $this->approve))->toBeTrue();
});

test('a revoked permission blocks the user even when a role grants it', function (): void {
    $user = staff(['branch_id' => $this->branch->id], 'check account openings');
    $user->deniedPermissions()->attach(Permission::findByName('check account openings'));

    expect($this->resolver->canActInStage($this->instance, $user->fresh(), $this->checker))->toBeFalse()
        ->and($this->resolver->eligibleUsers($this->checker, $this->branch->id)->count())->toBe(0);
});
