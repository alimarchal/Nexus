<?php

use App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    foreach (['view roles', 'create roles', 'edit roles', 'view permissions', 'create permissions', 'edit permissions', 'assign permissions', 'view file management systems', 'create boxes'] as $name) {
        Permission::firstOrCreate(['name' => $name]);
    }

    $superRole = Role::firstOrCreate(['name' => 'super-admin']);
    $superRole->givePermissionTo(Permission::all());
    $this->admin = User::factory()->create();
    $this->admin->assignRole($superRole);
});

test('the role form shows every permission as a pill and saves the ticked ones', function () {
    $this->actingAs($this->admin)->get(route('roles.create'))
        ->assertSuccessful()
        ->assertSee('data-permission="create boxes"', false)
        ->assertSee('Review &amp; save', false);

    $boxes = Permission::findByName('create boxes', 'web');

    $this->actingAs($this->admin)->post(route('roles.store'), ['name' => 'box-keeper', 'guard_name' => 'web', 'permissions' => [$boxes->id]])
        ->assertRedirect();

    expect(Role::findByName('box-keeper', 'web')->hasPermissionTo('create boxes'))->toBeTrue();
});

test('the role edit form shows the users it affects and updates the permissions', function () {
    $role = Role::create(['name' => 'box-keeper']);
    $role->givePermissionTo('create boxes');
    User::factory()->create()->assignRole($role);

    $this->actingAs($this->admin)->get(route('roles.edit', $role))
        ->assertSuccessful()
        ->assertSee('Edit Role: box-keeper')
        ->assertSee('1 user');

    $view = Permission::findByName('view file management systems', 'web');
    $this->actingAs($this->admin)->put(route('roles.update', $role), ['name' => 'box-keeper', 'guard_name' => 'web', 'permissions' => [$view->id]]);

    expect($role->fresh()->hasPermissionTo('view file management systems'))->toBeTrue()
        ->and($role->fresh()->hasPermissionTo('create boxes'))->toBeFalse();
});

test('the permission form creates and renames a permission', function () {
    $this->actingAs($this->admin)->get(route('permissions.create'))->assertSuccessful()->assertSee('Where it goes');

    $this->actingAs($this->admin)->post(route('permissions.store'), ['name' => 'approve widgets'])->assertRedirect();
    $permission = Permission::findByName('approve widgets', 'web');

    $this->actingAs($this->admin)->get(route('permissions.edit', $permission))->assertSuccessful()->assertSee('Edit Permission: approve widgets');
    $this->actingAs($this->admin)->put(route('permissions.update', $permission), ['name' => 'approve gadgets'])->assertRedirect();

    expect($permission->fresh()->name)->toBe('approve gadgets');
});
