<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permission to change the order of the dashboard tabs (Settings > Dashboard order). Super admin only by default.
 */
return new class extends Migration
{
    private const PERMISSION = 'manage dashboard order';

    public function up(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        Permission::firstOrCreate(['name' => self::PERMISSION, 'guard_name' => 'web']);
        Role::where('name', 'super-admin')->first()?->givePermissionTo(self::PERMISSION);

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::where('name', self::PERMISSION)->delete();
        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
