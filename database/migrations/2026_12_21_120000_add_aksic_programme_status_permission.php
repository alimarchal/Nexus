<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permission of the Programme status report. Roles that already open the AKSIC
 * dashboard or the reports get it, so nobody loses sight of these figures.
 */
return new class extends Migration
{
    private const PERMISSION = 'view aksic programme status report';

    public function up(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        Permission::firstOrCreate(['name' => self::PERMISSION, 'guard_name' => 'web']);

        foreach (Role::with('permissions')->get() as $role) {
            if ($role->name === 'super-admin' || $role->permissions->contains(fn ($p) => in_array($p->name, ['view reports', 'view aksic dashboard'], true))) {
                $role->givePermissionTo(self::PERMISSION);
            }
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::where('name', self::PERMISSION)->delete();
        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
