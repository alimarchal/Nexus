<?php

declare(strict_types=1);

namespace App\Support;

use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Who may do what with account openings: the workflow permissions, the functional AOF roles, and what the office
 * roles (branch, region, division, head office, President Office) keep: view, dashboard and print. Shared by the migration that moved AOF onto
 * the workflow engine and by RolesAndPermissionsSeeder, so a fresh install and an upgraded one end up the same.
 */
final class AccountOpeningAccess
{
    /** @var array<int, string> */
    public const PERMISSIONS = [
        'view account openings',
        'view all account openings',
        'print account openings',
        'view account opening dashboard',
        'make account openings',
        'check account openings',
        'work account opening desk',
        'manage account opening desk',
        'review account opening compliance',
        'manage account opening workflows',
        'manage account opening risk categories',
        'manage designations',
        'push account openings to core banking',
        'view account opening core banking log',
        'manage account opening core banking settings',
        'forward account openings',
        'comment account openings',
        'manage account opening references',
        // Settings > Holidays: the working days the SBP turnaround is counted in (#325).
        'manage holidays',
    ];

    /** Permissions of the regional-approval workflow, replaced by the engine. @var array<int, string> */
    public const REMOVED_PERMISSIONS = [
        'create account openings',
        'edit account openings',
        'submit account openings',
        'delete account openings',
        'verify account openings',
        'approve account openings',
        'unlock account openings',
        'view account opening operations desk',
    ];

    /** @var array<int, string> */
    public const REMOVED_ROLES = ['aof-maker', 'aof-checker', 'aof-regional-approver', 'aof-crbd', 'aof-operations', 'aof-reviewer'];

    /** @var array<string, array<int, string>> */
    public const ROLES = [
        'aof-branch-maker' => ['make account openings', 'view account openings', 'print account openings'],
        'aof-branch-checker' => ['check account openings', 'view account openings', 'print account openings', 'view account opening dashboard'],
        'aof-desk-officer' => ['work account opening desk', 'view account openings', 'print account openings', 'view account opening dashboard', 'forward account openings', 'comment account openings'],
        'aof-desk-manager' => ['manage account opening desk', 'view account openings', 'view all account openings', 'print account openings', 'view account opening dashboard', 'forward account openings', 'comment account openings', 'view account opening core banking log', 'push account openings to core banking'],
        'aof-compliance' => ['review account opening compliance', 'view account openings', 'view all account openings', 'print account openings', 'forward account openings', 'comment account openings'],
    ];

    /** The AOF permissions each office role keeps: view, dashboard and print. @var array<string, array<int, string>> */
    public const OFFICE_ROLES = [
        'branch' => ['view account openings', 'print account openings', 'view account opening dashboard'],
        'region' => ['view account openings', 'print account openings', 'view account opening dashboard'],
        'division' => ['view account openings', 'print account openings', 'view account opening dashboard'],
        'head-office' => ['view account openings', 'view all account openings', 'print account openings', 'view account opening dashboard'],
        'president-office' => ['view account openings', 'view all account openings', 'print account openings', 'view account opening dashboard'],
    ];

    /** Every AOF permission name, current or removed, to strip from an office role before giving it its own. */
    public static function isAofPermission(string $name): bool
    {
        return in_array($name, [...self::PERMISSIONS, ...self::REMOVED_PERMISSIONS], true);
    }

    /**
     * Creates the workflow permissions and roles, trims the office roles to view, dashboard and print, and removes the
     * regional-approval roles and permissions. Safe to run again.
     */
    public static function apply(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::PERMISSIONS as $name) {
            Permission::findOrCreate($name, 'web');
        }

        foreach (self::OFFICE_ROLES as $roleName => $keep) {
            $role = Role::query()->where('name', $roleName)->where('guard_name', 'web')->first();
            if ($role === null) {
                continue;
            }

            $other = $role->permissions->pluck('name')->reject(fn (string $name) => self::isAofPermission($name))->values()->all();
            $role->syncPermissions([...$other, ...$keep]);
        }

        foreach (self::ROLES as $roleName => $permissions) {
            Role::findOrCreate($roleName, 'web')->syncPermissions($permissions);
        }

        Role::query()->whereIn('name', self::REMOVED_ROLES)->get()->each->delete();
        Permission::query()->whereIn('name', self::REMOVED_PERMISSIONS)->get()->each->delete();

        Role::query()->where('name', 'super-admin')->first()?->givePermissionTo(self::PERMISSIONS);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
