<?php

declare(strict_types=1);

use App\Models\User;
use App\Models\WorkflowQueueMember;
use App\Support\Workflow\AofSeededUsers;
use App\Support\Workflow\AofStandardRoute;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\PermissionRegistrar;

/**
 * The people of the account opening route: a maker for every branch (maker<code>@bankajk.com), the branch's manager
 * login as its checker (created where missing), a desk officer per region, one desk manager and one Compliance officer,
 * plus the designations they carry. Safe to run again: nobody is duplicated and later renames are kept.
 */
return new class extends Migration
{
    public function up(): void
    {
        AofSeededUsers::install();
    }

    public function down(): void
    {
        WorkflowQueueMember::query()
            ->where(fn ($query) => $query->where('queue_key', 'like', 'desk:region:%')->orWhere('queue_key', AofStandardRoute::COMPLIANCE_QUEUE))
            ->whereIn('user_id', User::query()->where('seed_key', 'like', 'aof-%')->select('id'))
            ->delete();

        // Branch logins that became checkers stay; they only lose the checker role.
        User::query()->where('seed_key', 'like', 'aof-checker:%')->get()->each(function (User $user): void {
            $user->removeRole('aof-branch-checker');
            $user->forceFill(['seed_key' => null])->save();
        });

        User::query()->where(fn ($query) => $query->where('seed_key', 'like', 'aof-maker:%')
            ->orWhere('seed_key', 'like', 'aof-desk-%')
            ->orWhere('seed_key', 'aof-compliance'))
            ->get()->each->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
