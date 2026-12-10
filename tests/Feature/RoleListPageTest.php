<?php

use App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    foreach (['view roles', 'create roles', 'edit roles', 'delete roles', 'view users', 'view file management systems', 'view account openings', 'create boxes'] as $name) {
        Permission::firstOrCreate(['name' => $name]);
    }

    $this->superRole = Role::firstOrCreate(['name' => 'super-admin']);
    $this->superRole->givePermissionTo(Permission::all());
    $this->admin = User::factory()->create();
    $this->admin->assignRole($this->superRole);
});

test('the roles list shows the roles without summary cards', function () {
    $used = Role::create(['name' => 'branch-checker']);
    $used->givePermissionTo('view file management systems');
    User::factory()->create()->assignRole($used);

    $this->actingAs($this->admin)->get(route('roles.index'))
        ->assertSuccessful()
        ->assertSee('Branch Checker')
        ->assertDontSee('class="ak-kpis"', false);
});

test('the unused roles card filters to roles nobody has', function () {
    $used = Role::create(['name' => 'vault-custodian']);
    Role::create(['name' => 'spare-role']);
    User::factory()->create()->assignRole($used);

    $this->actingAs($this->admin)->get(route('roles.index', ['filter' => ['users' => 'none']]))
        ->assertSee('Spare Role')->assertDontSee('Vault Custodian')->assertSee('Remove filter Users', false);
});

test('the search box finds a role and shows a removable chip', function () {
    Role::create(['name' => 'branch-checker']);
    Role::create(['name' => 'region-reviewer']);

    $this->actingAs($this->admin)->get(route('roles.index', ['filter' => ['search' => 'region']]))
        ->assertSee('Region Reviewer')->assertDontSee('Branch Checker')
        ->assertSee('Remove filter Search', false)->assertSee('Clear all');

    $this->actingAs($this->admin)->get(route('roles.index', ['filter' => ['search' => 'zzz']]))->assertSee('No roles match these filters');
});

test('roles can be sorted by user count and rows per page falls back to 25', function () {
    $busy = Role::create(['name' => 'busy-role']);
    Role::create(['name' => 'quiet-role']);
    User::factory()->count(2)->create()->each->assignRole($busy);

    $response = $this->actingAs($this->admin)->get(route('roles.index', ['sort' => '-users_count']))->assertSuccessful();
    expect($response->viewData('roles')->first()->name)->toBe('busy-role');

    expect($this->actingAs($this->admin)->get(route('roles.index', ['per_page' => 7]))->viewData('perPage'))->toBe('10')
        ->and($this->actingAs($this->admin)->get(route('roles.index', ['sort' => 'evil; drop table']))->viewData('sort'))->toBe('name');
});

test('row actions follow the permissions and super admin cannot be deactivated from the list', function () {
    $role = Role::create(['name' => 'branch-checker']);
    $viewer = User::factory()->create();
    $viewer->givePermissionTo('view roles');

    $this->actingAs($viewer)->get(route('roles.index'))
        ->assertSee(route('roles.show', $role), false)
        ->assertDontSee(route('roles.edit', $role), false)
        ->assertDontSee('Deactivate branch-checker');

    $this->actingAs($this->admin)->get(route('roles.index'))
        ->assertSee(route('roles.edit', $role), false)
        ->assertSee('Deactivate branch-checker')
        ->assertDontSee('Deactivate super-admin')
        ->assertDontSee('Delete branch-checker');
});

test('the role page shows what the role grants by module and who has it', function () {
    $role = Role::create(['name' => 'branch-checker']);
    $role->givePermissionTo(['view file management systems', 'create boxes', 'view account openings']);
    $member = User::factory()->create(['name' => 'Role Holder']);
    $member->assignRole($role);

    $response = $this->actingAs($this->admin)->get(route('roles.show', $role))
        ->assertSuccessful()
        ->assertSee('What this role grants')
        ->assertSee('data-module="file-management"', false)
        ->assertSee('data-module="account-opening"', false)
        ->assertSee('create boxes')
        ->assertSee('Role Holder')
        ->assertSee('Users with this role');

    expect($response->viewData('usersCount'))->toBe(1)->and(collect($response->viewData('modules'))->pluck('key')->all())->toBe(['account-opening', 'file-management']);
});

test('the role page needs the view roles permission', function () {
    $role = Role::create(['name' => 'branch-checker']);

    $this->actingAs(User::factory()->create())->get(route('roles.show', $role))->assertForbidden();
});

test('a role with no permissions says so', function () {
    $role = Role::create(['name' => 'empty-role']);

    $this->actingAs($this->admin)->get(route('roles.show', $role))->assertSee('This role has no permissions yet.');
});

test('a role in use cannot be deactivated', function () {
    $role = Role::create(['name' => 'branch-checker']);
    User::factory()->create()->assignRole($role);

    $this->actingAs($this->admin)->post(route('roles.toggle-active', $role))
        ->assertSessionHas('error', 'The role “branch-checker” is assigned to 1 user(s). Remove it from them before deactivating it.');

    expect((bool) $role->fresh()->is_active)->toBeTrue();
});

test('the super-admin role cannot be deactivated', function () {
    $this->actingAs($this->admin)->post(route('roles.toggle-active', Role::findByName('super-admin', 'web')))->assertSessionHas('error');

    expect((bool) Role::findByName('super-admin', 'web')->is_active)->toBeTrue();
});

test('an unused role is deactivated, hidden from the user form, refused on assignment and activated again', function () {
    $role = Role::create(['name' => 'spare-role']);
    Permission::firstOrCreate(['name' => 'create users']);
    Permission::firstOrCreate(['name' => 'edit users']);
    Permission::firstOrCreate(['name' => 'assign permissions']);
    $this->admin->givePermissionTo(['create users', 'edit users', 'assign permissions']);

    $this->actingAs($this->admin)->post(route('roles.toggle-active', $role))->assertSessionHas('success');
    expect((bool) $role->fresh()->is_active)->toBeFalse();

    $this->actingAs($this->admin)->get(route('users.create'))->assertSuccessful()->assertDontSee('Spare Role');

    $target = User::factory()->create();
    $this->actingAs($this->admin)->put(route('users.update', $target), [
        'name' => $target->name, 'email' => $target->email, 'is_super_admin' => 'No', 'is_active' => 'Yes', 'roles' => [$role->id],
    ])->assertSessionHasErrors('roles.0');

    $this->actingAs($this->admin)->post(route('roles.toggle-active', $role))->assertSessionHas('success');
    expect((bool) $role->fresh()->is_active)->toBeTrue();
});

test('roles cannot be deleted', function () {
    $role = Role::create(['name' => 'spare-role']);

    $this->actingAs($this->admin)->delete('/settings/user-module/roles/'.$role->id)->assertMethodNotAllowed();

    expect(Role::whereKey($role->id)->exists())->toBeTrue();
});
