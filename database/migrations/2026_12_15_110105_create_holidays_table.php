<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Bank holidays for the account opening turnaround (#325), kept in Settings > Holidays, and the permission to keep
 * them: given to super-admin and to every role that already manages the account opening workflow settings.
 */
return new class extends Migration
{
    private const PERMISSION = 'manage holidays';

    public function up(): void
    {
        Schema::create('holidays', function (Blueprint $table) {
            $table->id();
            $table->date('date')->unique();
            $table->string('name', 150);
            $table->timestamps();
        });

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
        Permission::firstOrCreate(['name' => self::PERMISSION, 'guard_name' => 'web']);

        foreach (Role::with('permissions')->get() as $role) {
            if ($role->name === 'super-admin' || $role->permissions->contains('name', 'manage account opening workflows')) {
                $role->givePermissionTo(self::PERMISSION);
            }
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::query()->where('name', self::PERMISSION)->delete();
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        Schema::dropIfExists('holidays');
    }
};
