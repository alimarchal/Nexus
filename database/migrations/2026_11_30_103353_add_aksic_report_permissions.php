<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * One permission per AKSIC report (each report has its own route under
 * reports/aksic). Every role keeps the access it had before the split:
 *
 *   mark-up reports, rules & loans  -> roles with "view reports"
 *   upcoming schedule, overdue      -> roles with "view aksics"
 *   claim reconciliation            -> roles with "view aksics" and "view aksic claims"
 *   super-admin                     -> all of them
 *
 * The names are listed here (not read from App\Support\AksicReports) so the
 * migration keeps working if that list changes later.
 */
return new class extends Migration
{
    /**
     * permission => permissions a role needs (all of them) to be granted it.
     *
     * @var array<string, array<int, string>>
     */
    private const PERMISSIONS = [
        'view aksic quota utilisation report' => ['view reports'],
        'view aksic category utilisation report' => ['view reports'],
        'view aksic fresh existing report' => ['view reports'],
        'view aksic disabled transgender report' => ['view reports'],
        'view aksic grand total report' => ['view reports'],
        'view aksic undisbursed summary report' => ['view reports'],
        'view aksic rules report' => ['view reports'],
        'view aksic upcoming schedule report' => ['view aksics'],
        'view aksic overdue report' => ['view aksics'],
        'view aksic claim reconciliation report' => ['view aksics', 'view aksic claims'],
    ];

    public function up(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        foreach (array_keys(self::PERMISSIONS) as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        foreach (Role::with('permissions')->get() as $role) {
            $has = $role->permissions->pluck('name');

            foreach (self::PERMISSIONS as $name => $requires) {
                if ($role->name === 'super-admin' || $has->intersect($requires)->count() === count($requires)) {
                    $role->givePermissionTo($name);
                }
            }
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }

    public function down(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        Permission::query()->whereIn('name', array_keys(self::PERMISSIONS))->get()->each->delete();

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
