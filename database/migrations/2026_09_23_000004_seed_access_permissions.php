<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Every permission the application needs, except the account opening ones: those, and the account opening roles,
 * come from App\Support\AccountOpeningAccess with the standard workflow. Office roles (branch, region, division,
 * head office, super admin) get their grants from RolesAndPermissionsSeeder. Safe to run again.
 */
return new class extends Migration
{
    /** @var array<int, string> */
    private const PERMISSIONS = [
        // AKSIC cases
        'view aksics',
        'create aksics',
        'edit aksics',
        'delete aksics',
        'view all aksic cases',
        'view aksic dashboard',
        'record aksic repayments',
        // AKSIC applications (government AKSIC system)
        'view aksic applications',
        'sync aksic applications',
        'update aksic application status',
        // AKSIC rules, claims and budget
        'view aksic rules',
        'create aksic rules',
        'edit aksic rules',
        'delete aksic rules',
        'view aksic claims',
        'lodge aksic claims',
        'settle aksic claims',
        'delete aksic claims',
        'view aksic budget',
        'manage aksic budget',
        // AKSIC reports, one per report
        'view aksic quota utilisation report',
        'view aksic category utilisation report',
        'view aksic fresh existing report',
        'view aksic disabled transgender report',
        'view aksic grand total report',
        'view aksic undisbursed summary report',
        'view aksic rules report',
        'view aksic upcoming schedule report',
        'view aksic overdue report',
        'view aksic claim reconciliation report',
        'view aksic principal utilisation report',
        'view aksic principal category report',
        'view aksic principal fresh existing report',
        'view aksic consent awaited report',
        'view aksic programme status report',
        // File management
        'view file categories',
        'create file categories',
        'edit file categories',
        'delete file categories',
        'view file management systems',
        'create file management systems',
        'edit file management systems',
        'delete file management systems',
        'transfer file management systems',
        'approve file management transfers',
        'archive file management systems',
        'create boxes',
        'manage boxes',
        'submit file management systems',
        'approve file management systems',
        'unlock file management systems',
        'export file management systems',
        'view file management dashboard',
        // Application
        'manage dashboard order',
        'export database backups',
    ];

    public function up(): void
    {
        foreach (self::PERMISSIONS as $name) {
            Permission::findOrCreate($name, 'web');
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::query()->whereIn('name', self::PERMISSIONS)->where('guard_name', 'web')->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
