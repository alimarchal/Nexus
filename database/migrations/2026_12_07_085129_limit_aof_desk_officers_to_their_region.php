<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Issue #286: a Regional Officer (aof-desk-officer) sees only their own region's account openings, plus any case the
 * desk manager reassigned to them. The role loses "view all account openings"; the desk manager and Compliance keep it.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->role()?->revokePermissionTo('view all account openings');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $this->role()?->givePermissionTo('view all account openings');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function role(): ?Role
    {
        return Role::query()->where('name', 'aof-desk-officer')->where('guard_name', 'web')->first();
    }
};
