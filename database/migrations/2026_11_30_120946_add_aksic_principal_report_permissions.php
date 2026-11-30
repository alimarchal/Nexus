<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permissions of the principal (lending) reports and the consent-awaited report.
 * Roles with "view reports" get them, as they did for the other mark-up reports.
 */
return new class extends Migration
{
    private const PERMISSIONS = [
        'view aksic principal utilisation report',
        'view aksic principal category report',
        'view aksic principal fresh existing report',
        'view aksic consent awaited report',
    ];

    public function up(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        foreach (self::PERMISSIONS as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        foreach (Role::with('permissions')->get() as $role) {
            if ($role->name === 'super-admin' || $role->permissions->contains('name', 'view reports')) {
                $role->givePermissionTo(self::PERMISSIONS);
            }
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::whereIn('name', self::PERMISSIONS)->delete();
        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
