<?php

declare(strict_types=1);

use App\Models\RiskCategory;
use App\Models\WorkflowDefinition;
use App\Support\AccountOpeningAccess;
use App\Support\Workflow\AofStandardRoute;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Moves account openings onto the workflow engine:
 *   - risk categories Low / Medium / High (High suggests Compliance; the desk always decides)
 *   - the "AOF standard" route, version 1, published
 *   - the workflow permissions and the aof-branch-maker / -checker, aof-desk-officer / -manager and aof-compliance
 *     roles; the office roles keep only view, dashboard and print; the regional-approval roles and permissions go
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach ([['LOW', 'Low', 1, false], ['MEDIUM', 'Medium', 2, false], ['HIGH', 'High', 3, true]] as [$code, $name, $level, $compliance]) {
            RiskCategory::query()->firstOrCreate(['code' => $code], ['name' => $name, 'level' => $level, 'requires_compliance' => $compliance, 'is_active' => true]);
        }

        AccountOpeningAccess::apply();
        AofStandardRoute::install();
    }

    public function down(): void
    {
        $definition = WorkflowDefinition::query()->where('key', AofStandardRoute::KEY)->first();
        if ($definition !== null) {
            $definition->update(['active_version_id' => null]);
            $definition->versions()->delete();
            $definition->delete();
        }

        RiskCategory::query()->whereIn('code', ['LOW', 'MEDIUM', 'HIGH'])->delete();

        Role::query()->whereIn('name', array_keys(AccountOpeningAccess::ROLES))->get()->each->delete();
        foreach (AccountOpeningAccess::REMOVED_PERMISSIONS as $name) {
            Permission::findOrCreate($name, 'web');
        }
        Permission::query()->whereIn('name', array_diff(AccountOpeningAccess::PERMISSIONS, [
            'view account openings', 'view all account openings', 'print account openings', 'view account opening dashboard',
            'push account openings to core banking', 'view account opening core banking log', 'manage account opening core banking settings',
            'forward account openings', 'comment account openings', 'manage account opening references',
        ]))->get()->each->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
