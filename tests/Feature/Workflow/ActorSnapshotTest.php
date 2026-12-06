<?php

use App\Models\Branch;
use App\Models\Designation;
use App\Models\User;
use App\Models\UserProfileChange;
use App\Models\WorkflowEvent;
use App\Observers\UserProfileObserver;
use App\Services\Workflow\ActorSnapshot;
use Database\Seeders\RolesAndPermissionsSeeder;

test('an event keeps the name and branch the user had at the time', function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $branch = Branch::factory()->create();
    $designation = Designation::query()->create(['name' => 'Branch Manager']);
    $user = User::factory()->create(['name' => 'Asad Khan', 'branch_id' => $branch->id, 'designation_id' => $designation->id]);
    $user->assignRole('super-admin');

    $event = WorkflowEvent::query()->create(['event' => 'started', ...ActorSnapshot::of($user)]);

    $user->update(['name' => 'Asad Ali Khan', 'branch_id' => Branch::factory()->create()->id]);
    $event->refresh();

    expect($event->actor_name)->toBe('Asad Khan')
        ->and($event->actor_branch_code)->toBe($branch->code)
        ->and($event->actor_branch_name)->toBe($branch->name)
        ->and($event->actor_designation)->toBe('Branch Manager')
        ->and($event->actor_region_id)->toBe($branch->region_id)
        ->and($event->actor_roles)->toBe(['super-admin']);
});

test('a missing user gives an empty snapshot', function (): void {
    expect(ActorSnapshot::of(null))->toBe([]);
});

test('renaming a user writes a profile change', function (): void {
    $admin = User::factory()->create(['name' => 'Admin']);
    $user = User::factory()->create(['name' => 'Old Name']);

    $this->actingAs($admin);
    $user->update(['name' => 'New Name']);

    $change = UserProfileChange::query()->sole();
    expect($change->user_id)->toBe($user->id)
        ->and($change->field)->toBe('name')
        ->and($change->old_value)->toBe('Old Name')
        ->and($change->new_value)->toBe('New Name')
        ->and($change->changed_by_id)->toBe($admin->id)
        ->and($change->changed_by_name)->toBe('Admin');
});

test('a role change is logged with the roles before and after', function (): void {
    $user = User::factory()->create();

    UserProfileObserver::logRoles($user, ['aof-branch-maker'], ['aof-branch-checker', 'aof-branch-maker'], null);
    UserProfileObserver::logRoles($user, ['a'], ['a'], null);

    $change = UserProfileChange::query()->sole();
    expect($change->field)->toBe('roles')
        ->and($change->old_value)->toBe('aof-branch-maker')
        ->and($change->new_value)->toBe('aof-branch-checker, aof-branch-maker');
});
