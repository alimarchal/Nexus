<?php

use App\Models\User;
use App\Support\PermissionCatalog;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;

test('the audits, circulars, stationery, dispatch register and daily position routes are gone', function () {
    foreach (['audits.index', 'audits.full', 'audit-types.index', 'audit-tags.index', 'circulars.index', 'printed-stationeries.index', 'stationery-transactions.index',
        'dispatch-registers.index', 'daily-positions.index', 'dashboard.daily-positions', 'reports.daily-position-report', 'report.printed-stationeries'] as $name) {
        expect(Route::has($name))->toBeFalse($name);
    }

    expect(Route::has('complaints.index'))->toBeTrue()->and(Route::has('aksic.index'))->toBeTrue()->and(Route::has('file-management-systems.index'))->toBeTrue();
});

test('the seeders no longer create audit permissions and the permission list has no Audits module', function () {
    $this->seed(RolesAndPermissionsSeeder::class);

    expect(Permission::where('name', 'like', '% audits')->count())->toBe(0)
        ->and(collect(PermissionCatalog::build(Permission::all()))->pluck('key')->all())->not->toContain('audits');
});

test('the workspace and reports pages still open for the super admin without the removed cards', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $admin = User::where('email', 'superadmin@example.com')->firstOrFail();

    foreach (['workspace.index', 'reports.index', 'dashboard'] as $route) {
        $this->actingAs($admin)->followingRedirects()->get(route($route))->assertSuccessful();
    }
});
