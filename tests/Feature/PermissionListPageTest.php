<?php

use App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    foreach (['view permissions', 'create permissions', 'edit permissions', 'delete permissions', 'view users', 'view file management systems', 'create boxes', 'view account openings', 'approve account openings'] as $name) {
        Permission::firstOrCreate(['name' => $name]);
    }

    $this->superRole = Role::firstOrCreate(['name' => 'super-admin']);
    $this->superRole->givePermissionTo(Permission::all());
    $this->admin = User::factory()->create();
    $this->admin->assignRole($this->superRole);
});

test('the permissions list shows the permissions without summary cards', function () {
    Permission::create(['name' => 'frobnicate widgets']);

    $this->actingAs($this->admin)->get(route('permissions.index', ['filter' => ['search' => 'frobnicate']]))
        ->assertSuccessful()
        ->assertSee('frobnicate widgets')
        ->assertDontSee('class="ak-kpis"', false);
});

test('the not-given card filters to permissions nobody has', function () {
    Permission::create(['name' => 'frobnicate widgets']);

    $this->actingAs($this->admin)->get(route('permissions.index', ['filter' => ['usage' => 'orphan']]))
        ->assertSee('frobnicate widgets')->assertDontSee('view file management systems')->assertSee('Remove filter Usage', false);
});

test('a module filter lists only that module and never another', function () {
    $response = $this->actingAs($this->admin)->get(route('permissions.index', ['filter' => ['module' => 'file-management'], 'per_page' => 'all']))->assertSuccessful();

    $names = $response->viewData('permissions')->pluck('name');
    expect($names->all())->toContain('view file management systems', 'create boxes')
        ->and($names->implode(' '))->not->toContain('account opening');
    $response->assertSee('Remove filter Module', false);
});

test('the module list in the filter shows every module with its count', function () {
    $response = $this->actingAs($this->admin)->get(route('permissions.index'))->assertSuccessful();

    $keys = collect($response->viewData('modules'))->pluck('key')->all();
    expect($keys)->toContain('file-management', 'account-opening', 'access');
    $response->assertSee('File management')->assertSee('Account opening (AOF)');
});

test('search and the role filter narrow the list', function () {
    $role = Role::create(['name' => 'branch-checker']);
    $role->givePermissionTo('approve account openings');

    $this->actingAs($this->admin)->get(route('permissions.index', ['filter' => ['search' => 'boxes']]))
        ->assertSee('create boxes')->assertDontSee('approve account openings');

    $response = $this->actingAs($this->admin)->get(route('permissions.index', ['filter' => ['role_id' => $role->id]]));
    expect($response->viewData('permissions')->pluck('name')->all())->toBe(['approve account openings']);
    $response->assertSee('Branch Checker');
});

test('sorting and rows per page are applied and unknown values fall back', function () {
    $response = $this->actingAs($this->admin)->get(route('permissions.index', ['sort' => '-name', 'per_page' => '50']))->assertSuccessful();

    expect($response->viewData('permissions')->perPage())->toBe(50)
        ->and($response->viewData('permissions')->first()->name)->toBe(Permission::orderByDesc('name')->first()->name);

    expect($this->actingAs($this->admin)->get(route('permissions.index', ['per_page' => 7]))->viewData('perPage'))->toBe('10')
        ->and($this->actingAs($this->admin)->get(route('permissions.index', ['sort' => 'evil']))->viewData('sort'))->toBe('name');
});

test('row actions follow the permissions', function () {
    $permission = Permission::where('name', 'create boxes')->first();
    $viewer = User::factory()->create();
    $viewer->givePermissionTo('view permissions');

    $this->actingAs($viewer)->get(route('permissions.index'))
        ->assertDontSee(route('permissions.edit', $permission), false)
        ->assertDontSee('Deactivate create boxes');

    $this->actingAs($this->admin)->get(route('permissions.index', ['filter' => ['search' => 'create boxes']]))
        ->assertSee(route('permissions.edit', $permission), false)
        ->assertSee('Deactivate create boxes')
        ->assertDontSee('Delete create boxes');
});

test('a critical permission or one in use cannot be deactivated, an unused one can', function () {
    $this->admin->givePermissionTo([Permission::firstOrCreate(['name' => 'create roles']), Permission::firstOrCreate(['name' => 'assign permissions'])]);
    $critical = Permission::firstOrCreate(['name' => 'view roles']);
    $inRole = Permission::where('name', 'create boxes')->first();
    Role::firstOrCreate(['name' => 'box-keeper'])->givePermissionTo($inRole);
    $ordinary = Permission::create(['name' => 'frobnicate widgets']);

    $this->actingAs($this->admin)->post(route('permissions.toggle-active', $critical))->assertSessionHas('error');
    $this->actingAs($this->admin)->post(route('permissions.toggle-active', $inRole))->assertSessionHas('error');
    expect((bool) $critical->fresh()->is_active)->toBeTrue()->and((bool) $inRole->fresh()->is_active)->toBeTrue();

    $this->actingAs($this->admin)->post(route('permissions.toggle-active', $ordinary))->assertSessionHas('success');
    expect((bool) $ordinary->fresh()->is_active)->toBeFalse();

    // An inactive permission is no longer offered on the role form and cannot be given to a role.
    $this->actingAs($this->admin)->get(route('roles.create'))->assertDontSee('data-permission="frobnicate widgets"', false);
    $this->actingAs($this->admin)->post(route('roles.store'), ['name' => 'widgeteer', 'guard_name' => 'web', 'permissions' => [$ordinary->id]])
        ->assertSessionHasErrors('permissions.0');

    expect(Permission::whereKey($ordinary->id)->exists())->toBeTrue();
});

test('permissions cannot be deleted', function () {
    $permission = Permission::create(['name' => 'frobnicate widgets']);

    $this->actingAs($this->admin)->delete('/settings/user-module/permissions/'.$permission->id)->assertMethodNotAllowed();

    expect(Permission::whereKey($permission->id)->exists())->toBeTrue();
});

test('the empty state offers to add a permission when no filter matches', function () {
    $this->actingAs($this->admin)->get(route('permissions.index', ['filter' => ['search' => 'zzzz-nothing']]))
        ->assertSee('No permissions match these filters')->assertSee('Clear all filters');
});
