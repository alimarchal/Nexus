<?php

use App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/*
 * Settings uses the Reports menu layout: a settings page shows only when the user's role holds its permission.
 */
beforeEach(function (): void {
    $this->role = Role::firstOrCreate(['name' => 'branch']);
    $this->role->givePermissionTo(Permission::firstOrCreate(['name' => 'view settings']));
    $this->user = User::factory()->create();
    $this->user->assignRole($this->role);
});

dataset('settings pages', [
    'Users' => ['view users', 'users.index', 'Users & access'],
    'Roles' => ['view roles', 'roles.index', 'Users & access'],
    'Branches' => ['view branches', 'branches.index', 'Branch network'],
    'Regions' => ['view regions', 'regions.index', 'Branch network'],
    'Workflows' => ['manage account opening workflows', 'settings.workflows.index', 'Account opening'],
    'Database' => ['export database backups', 'settings.database.index', 'Records & system'],
]);

test('a settings page is listed only once its permission is granted', function (string $permission, string $routeName, string $category): void {
    Permission::firstOrCreate(['name' => $permission]);
    $link = 'href="'.route($routeName).'"';

    $this->actingAs($this->user)->get(route('settings.index'))
        ->assertOk()->assertDontSee($link, false);

    $this->role->givePermissionTo($permission);

    $this->actingAs($this->user->fresh())->get(route('settings.index'))
        ->assertOk()
        ->assertSee($link, false)
        ->assertSee($category)
        ->assertSee('Search settings');
})->with('settings pages');

test('a user who can open Settings but no settings page sees an empty state', function (): void {
    $this->actingAs($this->user)->get(route('settings.index'))
        ->assertOk()
        ->assertSee('No settings page has been enabled for your role yet.');
});
