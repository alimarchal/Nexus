<?php

use App\Models\Branch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    // Create permissions
    Permission::create(['name' => 'view users']);
    Permission::create(['name' => 'create users']);
    Permission::create(['name' => 'edit users']);
    Permission::create(['name' => 'delete users']);

    // Create roles
    $this->superAdminRole = Role::create(['name' => 'super-admin']);
    $this->managerRole = Role::create(['name' => 'manager']);
    $this->userRole = Role::create(['name' => 'user']);

    // Assign permissions
    $this->superAdminRole->givePermissionTo(['view users', 'create users', 'edit users', 'delete users']);
    $this->managerRole->givePermissionTo(['view users', 'edit users']);
    $this->userRole->givePermissionTo(['view users']);

    // Create test branch
    $this->branch = Branch::factory()->create();

    // Create users
    $this->superAdmin = User::factory()->create();
    $this->superAdmin->assignRole('super-admin');

    $this->manager = User::factory()->create();
    $this->manager->assignRole('manager');

    $this->regularUser = User::factory()->create();
    $this->regularUser->assignRole('user');
});

test('super admin can view users index', function () {
    $response = $this->actingAs($this->superAdmin)->get(route('users.index'));

    $response->assertSuccessful();
    $response->assertViewIs('users.index');
});

test('user without permission cannot view users index', function () {
    $unauthorizedUser = User::factory()->create();

    $response = $this->actingAs($unauthorizedUser)->get(route('users.index'));

    $response->assertForbidden();
});

test('super admin can create user', function () {
    $response = $this->actingAs($this->superAdmin)->get(route('users.create'));

    $response->assertSuccessful();
    $response->assertViewIs('users.create');
});

test('user without create permission cannot access create form', function () {
    $response = $this->actingAs($this->regularUser)->get(route('users.create'));

    $response->assertForbidden();
});

test('super admin can store new user with roles', function () {
    $userData = [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => 'password123',
        'branch_id' => $this->branch->id,
        'is_super_admin' => 'No',
        'is_active' => 'Yes',
        'roles' => [$this->userRole->id],
    ];

    $response = $this->actingAs($this->superAdmin)->post(route('users.store'), $userData);

    $response->assertRedirect(route('users.index'));
    $response->assertSessionHas('success', 'The user account for Test User has been created.');

    $this->assertDatabaseHas('users', [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'branch_id' => $this->branch->id,
    ]);

    $user = User::where('email', 'test@example.com')->first();
    $this->assertTrue($user->hasRole('user'));
});

test('user creation validates required fields', function () {
    $response = $this->actingAs($this->superAdmin)->post(route('users.store'), []);

    $response->assertSessionHasErrors(['name', 'email', 'password', 'is_super_admin', 'is_active']);
});

test('user creation validates unique email', function () {
    $existingUser = User::factory()->create(['email' => 'existing@example.com']);

    $userData = [
        'name' => 'Test User',
        'email' => 'existing@example.com',
        'password' => 'password123',
        'is_super_admin' => 'No',
        'is_active' => 'Yes',
    ];

    $response = $this->actingAs($this->superAdmin)->post(route('users.store'), $userData);

    $response->assertSessionHasErrors(['email']);
});

test('super admin can edit user', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($this->superAdmin)->get(route('users.edit', $user));

    $response->assertSuccessful();
    $response->assertViewIs('users.edit');
});

test('user without edit permission cannot edit users', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($this->regularUser)->get(route('users.edit', $user));

    $response->assertForbidden();
});

test('super admin can update user with role changes', function () {
    $user = User::factory()->create();
    $user->assignRole('user');

    $updateData = [
        'name' => 'Updated Name',
        'email' => $user->email,
        'branch_id' => $this->branch->id,
        'is_super_admin' => 'No',
        'is_active' => 'Yes',
        'roles' => [$this->managerRole->id],
    ];

    $response = $this->actingAs($this->superAdmin)->put(route('users.update', $user), $updateData);

    $response->assertRedirect(route('users.index'));
    $response->assertSessionHas('success', 'Changes to Updated Name have been saved.');

    $user->refresh();
    $this->assertEquals('Updated Name', $user->name);
    $this->assertTrue($user->hasRole('manager'));
    $this->assertFalse($user->hasRole('user'));
});

test('user cannot deactivate their own account', function () {
    $updateData = [
        'name' => $this->superAdmin->name,
        'email' => $this->superAdmin->email,
        'is_super_admin' => 'Yes',
        'is_active' => 'No', // Trying to deactivate own account
    ];

    $response = $this->actingAs($this->superAdmin)->put(route('users.update', $this->superAdmin), $updateData);

    $response->assertSessionHasErrors(['is_active']);
});

test('users are suspended and activated again instead of deleted', function () {
    $user = User::factory()->create(['name' => 'Toggle Tahir']);

    $this->actingAs($this->superAdmin)->post(route('users.toggle-active', $user))
        ->assertRedirect()
        ->assertSessionHas('success', 'Toggle Tahir has been suspended and can no longer sign in. Their records are retained.');
    expect($user->fresh()->is_active)->toBe('No');

    $this->actingAs($this->superAdmin)->post(route('users.toggle-active', $user))
        ->assertSessionHas('success', 'Toggle Tahir has been reactivated and can sign in again.');
    expect($user->fresh()->is_active)->toBe('Yes');
});

test('there is no delete route for users', function () {
    $user = User::factory()->create();

    $this->actingAs($this->superAdmin)->delete('/settings/user-module/users/'.$user->id)->assertMethodNotAllowed();

    $this->assertDatabaseHas('users', ['id' => $user->id, 'deleted_at' => null]);
});

test('user cannot suspend their own account', function () {
    $this->actingAs($this->superAdmin)->post(route('users.toggle-active', $this->superAdmin))
        ->assertSessionHas('error', 'You cannot suspend your own account.');

    expect($this->superAdmin->fresh()->is_active)->toBe('Yes');
});

test('user without edit permission cannot suspend users', function () {
    $user = User::factory()->create();

    $this->actingAs($this->regularUser)->post(route('users.toggle-active', $user))->assertForbidden();

    expect($user->fresh()->is_active)->toBe('Yes');
});
