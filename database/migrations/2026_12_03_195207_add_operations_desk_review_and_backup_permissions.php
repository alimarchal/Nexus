<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permissions and roles for the operations desk (core banking hand-off), review referrals with field comments, the
 * core banking settings page and the database export.
 *
 *   aof-operations  Divisional Head Operations desk: sees every approved request, sends it to the new / old core
 *                   banking system, may first refer it to another division (Compliance, Risk ...).
 *   aof-reviewer    A reviewer in another division (Compliance, Risk, AML ...): sees what is referred to them, comments
 *                   field by field, returns it or forwards it on. Never edits.
 */
return new class extends Migration
{
    /** @var array<int, string> */
    private const PERMISSIONS = [
        'view account opening operations desk',
        'manage account opening core banking settings',
        'forward account openings',
        'comment account openings',
        'export database backups',
    ];

    /** @var array<string, array<int, string>> */
    private const ROLES = [
        'aof-operations' => [
            'view account openings', 'view all account openings', 'print account openings', 'view account opening dashboard',
            'view account opening operations desk', 'push account openings to core banking', 'view account opening core banking log',
            'forward account openings', 'comment account openings',
        ],
        'aof-reviewer' => ['view account openings', 'print account openings', 'comment account openings', 'forward account openings'],
    ];

    /**
     * Extra grants to roles that already exist.
     *
     * @var array<string, array<int, string>>
     */
    private const GRANTS = [
        'head-office' => ['view account opening operations desk', 'forward account openings', 'comment account openings'],
        'aof-checker' => ['forward account openings'],
        'aof-regional-approver' => ['forward account openings'],
        'aof-crbd' => ['forward account openings', 'comment account openings'],
    ];

    public function up(): void
    {
        foreach (self::PERMISSIONS as $name) {
            Permission::findOrCreate($name, 'web');
        }

        $exists = fn (string $name): bool => Permission::query()->where('name', $name)->where('guard_name', 'web')->exists();

        foreach (self::ROLES as $roleName => $permissions) {
            Role::findOrCreate($roleName, 'web')->givePermissionTo(array_values(array_filter($permissions, $exists)));
        }

        foreach (self::GRANTS as $roleName => $permissions) {
            Role::query()->where('name', $roleName)->where('guard_name', 'web')->first()?->givePermissionTo(array_values(array_filter($permissions, $exists)));
        }

        Role::query()->where('name', 'super-admin')->where('guard_name', 'web')->first()?->givePermissionTo(self::PERMISSIONS);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Role::query()->whereIn('name', array_keys(self::ROLES))->where('guard_name', 'web')->delete();
        Permission::query()->whereIn('name', self::PERMISSIONS)->where('guard_name', 'web')->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
