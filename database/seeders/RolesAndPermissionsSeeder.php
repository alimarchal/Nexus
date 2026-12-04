<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        // Create comprehensive permissions for all modules
        $permissions = [
            // User Management
            'view users',
            'create users',
            'edit users',
            'delete users',

            // Manager Management
            'view managers',
            'create managers',
            'edit managers',
            'delete managers',

            // Role & Permission Management
            'view roles',
            'create roles',
            'edit roles',
            'delete roles',
            'view permissions',
            'create permissions',
            'edit permissions',
            'delete permissions',
            'assign roles',
            'revoke roles',
            'assign permissions',
            'revoke permissions',

            // Complaint Management
            'view complaints',
            'create complaints',
            'edit complaints',
            'delete complaints',
            'assign complaints',
            'escalate complaints',

            // AKSIC Management
            'view aksics',
            'view aksic applications',
            'create aksics',
            'edit aksics',
            'delete aksics',
            'view aksic rules',
            'create aksic rules',
            'edit aksic rules',
            'delete aksic rules',
            'approve aksics',
            'sync aksic applications',
            'update aksic application status',
            'import aksics',

            // Branch Management
            'view branches',
            'create branches',
            'edit branches',
            'delete branches',

            // Region Management
            'view regions',
            'create regions',
            'edit regions',
            'delete regions',

            // Division Management
            'view divisions',
            'create divisions',
            'edit divisions',
            'delete divisions',

            // Category Management
            'view categories',
            'create categories',
            'edit categories',
            'delete categories',

            // File Category Management (Bank FMS - shared master data for branch/region/division)
            'view file categories',
            'create file categories',
            'edit file categories',
            'delete file categories',

            // File Management System (scanned documents - branch/region/division/head-office)
            'view file management systems',
            'create file management systems',
            'edit file management systems',
            'delete file management systems',
            'transfer file management systems',
            'archive file management systems',
            'submit file management systems',
            'approve file management systems',
            'create boxes',
            'manage boxes',

            // Account Opening (AOF) with maker-checker
            'view account openings',
            'create account openings',
            'edit account openings',
            'delete account openings',
            'submit account openings',
            'approve account openings',
            'verify account openings',
            'view all account openings',
            'print account openings',
            'push account openings to core banking',
            'view account opening core banking log',
            'view account opening operations desk',
            'manage account opening core banking settings',
            'forward account openings',
            'comment account openings',
            'unlock account openings',
            'manage account opening references',
            'approve file management transfers',
            'unlock file management systems',

            // Report Management
            'view reports',
            'generate reports',
            'export reports',

            // Dashboard Access
            'view dashboard',
            'view analytics',

            // Settings Management
            'view settings',
            'edit settings',
            'system settings',
            'export database backups',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission]);
        }

        // Create roles
        $branchRole = Role::firstOrCreate(['name' => 'branch']);
        $regionRole = Role::firstOrCreate(['name' => 'region']);
        $divisionRole = Role::firstOrCreate(['name' => 'division']);
        $headOfficeRole = Role::firstOrCreate(['name' => 'head-office']);
        $presidentOfficeRole = Role::firstOrCreate(['name' => 'president-office']);
        $superAdmin = Role::firstOrCreate(['name' => 'super-admin']);

        // Define role permissions
        $rolePermissions = [
            'branch' => [
                'view users',
                'view managers',
                'view complaints',
                'create complaints',
                'edit complaints',
                'view dashboard',
                'view reports',
                'view file categories',
                'view file management systems',
                'create file management systems',
                'edit file management systems',
                'transfer file management systems',
                'archive file management systems',
                'submit file management systems',
                'approve file management systems',
                'create boxes',
                'manage boxes',
                'view account openings',
                'create account openings',
                'edit account openings',
                'submit account openings',
                'print account openings',
            ],
            'region' => [
                'view users',
                'edit users',
                'view managers',
                'view complaints',
                'create complaints',
                'edit complaints',
                'assign complaints',
                'view aksics',
                'view aksic applications',
                'view aksic rules',
                'view branches',
                'view dashboard',
                'view reports',
                'generate reports',
                'view file categories',
                'view file management systems',
                'create file management systems',
                'edit file management systems',
                'transfer file management systems',
                'archive file management systems',
                'submit file management systems',
                'approve file management systems',
                'create boxes',
                'manage boxes',
                'view account openings',
                'create account openings',
                'edit account openings',
                'submit account openings',
                'approve account openings',
                'print account openings',
            ],
            'division' => [
                'view users',
                'edit users',
                'create users',
                'view managers',
                'create managers',
                'edit managers',
                'view complaints',
                'create complaints',
                'edit complaints',
                'assign complaints',
                'escalate complaints',
                'view aksics',
                'view aksic applications',
                'create aksics',
                'edit aksics',
                'view aksic rules',
                'view branches',
                'edit branches',
                'view dashboard',
                'view reports',
                'generate reports',
                'export reports',
                'view file categories',
                'create file categories',
                'edit file categories',
                'view file management systems',
                'create file management systems',
                'edit file management systems',
                'transfer file management systems',
                'archive file management systems',
                'submit file management systems',
                'approve file management systems',
                'create boxes',
                'manage boxes',
                'view account openings',
                'create account openings',
                'edit account openings',
                'submit account openings',
            ],
            'head-office' => [
                'view users',
                'create users',
                'edit users',
                'delete users',
                'view managers',
                'create managers',
                'edit managers',
                'delete managers',
                'view roles',
                'edit roles',
                'assign roles',
                'revoke roles',
                'view complaints',
                'create complaints',
                'edit complaints',
                'delete complaints',
                'assign complaints',
                'escalate complaints',
                'view aksics',
                'view aksic applications',
                'create aksics',
                'edit aksics',
                'delete aksics',
                'view aksic rules',
                'create aksic rules',
                'edit aksic rules',
                'delete aksic rules',
                'approve aksics',
                'sync aksic applications',
                'update aksic application status',
                'import aksics',
                'view branches',
                'edit branches',
                'delete branches',
                'view dashboard',
                'view analytics',
                'view reports',
                'generate reports',
                'export reports',
                'view settings',
                'edit settings',
                'view file categories',
                'create file categories',
                'edit file categories',
                'delete file categories',
                'view file management systems',
                'create file management systems',
                'edit file management systems',
                'delete file management systems',
                'transfer file management systems',
                'archive file management systems',
                'submit file management systems',
                'approve file management systems',
                'create boxes',
                'manage boxes',
                'view account openings',
                'create account openings',
                'edit account openings',
                'submit account openings',
                'delete account openings',
                'approve account openings',
                'verify account openings',
                'view all account openings',
                'print account openings',
                'push account openings to core banking',
                'view account opening core banking log',
                'view account opening operations desk',
                'forward account openings',
                'comment account openings',
                'manage account opening references',
                'approve file management transfers',
            ],
            // Functional account opening roles (with an office role, which decides whose requests they see).
            'aof-maker' => ['view account openings', 'create account openings', 'edit account openings', 'submit account openings', 'delete account openings', 'print account openings'],
            'aof-checker' => ['view account openings', 'verify account openings', 'print account openings', 'forward account openings'],
            'aof-regional-approver' => ['view account openings', 'approve account openings', 'print account openings', 'forward account openings'],
            'aof-crbd' => ['view account openings', 'view all account openings', 'print account openings', 'view account opening core banking log', 'forward account openings', 'comment account openings'],
            'aof-operations' => ['view account openings', 'view all account openings', 'print account openings', 'view account opening operations desk', 'push account openings to core banking', 'view account opening core banking log', 'forward account openings', 'comment account openings'],
            'aof-reviewer' => ['view account openings', 'print account openings', 'comment account openings', 'forward account openings'],
            'super-admin' => Permission::all()->pluck('name')->toArray(),
        ];

        $presidentOfficeRole->syncPermissions([
            'view users',
            'view managers',
            'view complaints',
            'view aksics',
            'view aksic applications',
            'view aksic rules',
            'view branches',
            'view dashboard',
            'view analytics',
            'view reports',
            'generate reports',
            'view file categories',
            'view file management systems',
            'view account openings',
            'view all account openings',
            'print account openings',
        ]);

        // Assign permissions to roles
        foreach ($rolePermissions as $roleName => $permissionNames) {
            $role = in_array($roleName, ['aof-maker', 'aof-checker', 'aof-regional-approver', 'aof-crbd', 'aof-operations', 'aof-reviewer'], true)
                ? Role::firstOrCreate(['name' => $roleName])
                : Role::where('name', $roleName)->first();
            if ($role) {
                $role->syncPermissions($permissionNames);
            }
        }

        foreach (Branch::all() as $branch) {
            $new_user = User::firstOrCreate(
                ['email' => 'manager'.$branch->code.'@'.'bankajk.com'],
                [
                    'branch_id' => $branch->id,
                    'name' => 'Branch '.$branch->code.'-'.$branch->district_id.'-'.$branch->region_id,
                    'password' => Hash::make('password@999'),
                    'email_verified_at' => now(),
                ]
            );

            $new_user->assignRole('branch');
        }

        // Create super admin
        $user = User::firstOrCreate(
            ['email' => 'superadmin@example.com'],
            [
                'name' => 'Ali Raza Marchal',
                'password' => Hash::make('password'),
                'email_verified_at' => now(),
            ]
        );

        $user->assignRole('super-admin');
    }
}
