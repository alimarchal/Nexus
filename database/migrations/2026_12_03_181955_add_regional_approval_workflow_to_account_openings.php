<?php

declare(strict_types=1);

use App\Support\Database\EnumColumn;
use App\Support\Database\UuidKey;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Account opening: maker -> branch checker -> regional approval (the bank's organogram: President Office, divisions,
 * CRBD over the regions, regions over the branches).
 *
 *   draft / rejected --submit (maker)--> submitted --open--> under_review
 *        --verify (branch checker)--> verified --open--> regional_review
 *        --approve (region)--> approved + locked
 *   Either checker or region can return it to the maker (status "rejected", with the reason and who returned it);
 *   it then goes through the checker and the region again.
 *
 * Adds the verification columns, who returned the request and how often, print counts, the core banking hand-off
 * summary, richer history (status before / after, stage, IP, browser), the core banking transmission log, and the
 * permissions and roles behind it. Works on MySQL / MariaDB, PostgreSQL and SQLite.
 */
return new class extends Migration
{
    /** @var array<int, string> */
    private const STATUSES = ['draft', 'submitted', 'under_review', 'verified', 'regional_review', 'approved', 'rejected'];

    /** @var array<int, string> */
    private const OLD_STATUSES = ['draft', 'submitted', 'under_review', 'approved', 'rejected'];

    /** @var array<int, string> */
    private const PERMISSIONS = [
        'verify account openings',
        'view all account openings',
        'print account openings',
        'push account openings to core banking',
        'view account opening core banking log',
    ];

    /**
     * Functional roles. An office role (branch, region, head-office ...) still decides WHICH requests a person sees;
     * these decide WHAT they may do with them. Give a branch user "branch" + "aof-maker" or "branch" + "aof-checker",
     * a regional user "region" + "aof-regional-approver".
     *
     * @var array<string, array<int, string>>
     */
    private const ROLES = [
        'aof-maker' => ['view account openings', 'create account openings', 'edit account openings', 'submit account openings', 'delete account openings', 'print account openings'],
        'aof-checker' => ['view account openings', 'verify account openings', 'print account openings', 'view account opening dashboard'],
        'aof-regional-approver' => ['view account openings', 'approve account openings', 'print account openings', 'view account opening dashboard'],
        'aof-crbd' => ['view account openings', 'view all account openings', 'print account openings', 'view account opening dashboard', 'view account opening core banking log'],
    ];

    /**
     * Extra grants to the office roles that already exist, so nobody loses a step they could do before.
     *
     * @var array<string, array<int, string>>
     */
    private const OFFICE_GRANTS = [
        'branch' => ['print account openings'],
        'region' => ['approve account openings', 'print account openings'],
        'head-office' => ['verify account openings', 'view all account openings', 'print account openings', 'push account openings to core banking', 'view account opening core banking log'],
        'president-office' => ['view account openings', 'view all account openings', 'print account openings', 'view account opening dashboard'],
    ];

    public function up(): void
    {
        EnumColumn::change('account_opening_requests', 'status', self::STATUSES, 'draft');

        // Re-runnable: a run that failed part way (MySQL cannot roll back table changes) has already added these columns.
        if (! Schema::hasColumn('account_opening_requests', 'verified_by')) {
            $this->addRequestColumns();
        }

        if (! Schema::hasColumn('account_opening_histories', 'from_status')) {
            $this->addHistoryColumns();
        }

        Schema::dropIfExists('account_opening_cbs_transmissions');
        $this->createTransmissionsTable();

        $this->seedPermissions();
    }

    private function addRequestColumns(): void
    {
        Schema::table('account_opening_requests', function (Blueprint $table): void {
            $table->foreignId('verified_by')->nullable()->after('submitted_at')->constrained('users')->nullOnDelete()->comment('Branch checker who verified the request');
            $table->timestamp('verified_at')->nullable()->after('verified_by');
            $table->text('verification_note')->nullable()->after('verified_at');
            $table->string('returned_stage', 20)->nullable()->after('rejected_at')->comment('checker or region: who returned it to the maker last');
            $table->unsignedInteger('return_count')->default(0)->after('returned_stage');
            $table->unsignedInteger('print_count')->default(0)->after('unlock_reason');
            $table->timestamp('last_printed_at')->nullable()->after('print_count');
            $table->foreignId('last_printed_by')->nullable()->after('last_printed_at')->constrained('users')->nullOnDelete();
            $table->string('cbs_status', 20)->nullable()->after('last_printed_by')->comment('Core banking hand-off: pending, sent, failed, acknowledged');
            $table->string('cbs_reference', 100)->nullable()->after('cbs_status')->comment('Reference the core banking system returned');
            $table->timestamp('cbs_pushed_at')->nullable()->after('cbs_reference');
            $table->unsignedInteger('cbs_attempts')->default(0)->after('cbs_pushed_at');
            $table->text('cbs_last_error')->nullable()->after('cbs_attempts');

            $table->index(['status', 'branch_id'], 'aof_status_branch_index');
            $table->index(['form_edition', 'status'], 'aof_edition_status_index');
            $table->index('cbs_status', 'aof_cbs_status_index');
        });
    }

    private function addHistoryColumns(): void
    {
        Schema::table('account_opening_histories', function (Blueprint $table): void {
            $table->string('from_status', 30)->nullable()->after('step');
            $table->string('to_status', 30)->nullable()->after('from_status');
            $table->string('stage', 20)->nullable()->after('to_status')->comment('maker, checker, region, admin, system');
            $table->string('ip_address', 45)->nullable()->after('note');
            $table->string('user_agent', 255)->nullable()->after('ip_address');
        });
    }

    private function createTransmissionsTable(): void
    {
        Schema::create('account_opening_cbs_transmissions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            // Explicit short names: the generated ones pass MySQL's 64-character identifier limit.
            UuidKey::foreignTo($table, 'account_opening_request_id', 'account_opening_requests', 'aof_cbs_tx_request_fk');
            $table->foreignId('user_id')->nullable()->constrained('users', indexName: 'aof_cbs_tx_user_fk')->nullOnDelete();
            $table->string('status', 20)->comment('sent, failed, acknowledged');
            $table->string('endpoint', 500)->nullable();
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->string('payload_hash', 64)->nullable()->comment('sha256 of the JSON sent');
            $table->unsignedInteger('payload_bytes')->default(0);
            $table->unsignedSmallInteger('attachments')->default(0);
            $table->string('cbs_reference', 100)->nullable();
            $table->text('response_body')->nullable();
            $table->text('error')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->timestamps();

            $table->index(['account_opening_request_id', 'created_at'], 'aof_cbs_request_time');
            $table->index('status', 'aof_cbs_status');
        });
    }

    public function down(): void
    {
        $this->removePermissions();

        Schema::dropIfExists('account_opening_cbs_transmissions');

        Schema::table('account_opening_histories', function (Blueprint $table): void {
            $table->dropColumn(['from_status', 'to_status', 'stage', 'ip_address', 'user_agent']);
        });

        Schema::table('account_opening_requests', function (Blueprint $table): void {
            $table->dropIndex('aof_status_branch_index');
            $table->dropIndex('aof_edition_status_index');
            $table->dropIndex('aof_cbs_status_index');
            $table->dropConstrainedForeignId('verified_by');
            $table->dropConstrainedForeignId('last_printed_by');
            $table->dropColumn(['verified_at', 'verification_note', 'returned_stage', 'return_count', 'print_count', 'last_printed_at',
                'cbs_status', 'cbs_reference', 'cbs_pushed_at', 'cbs_attempts', 'cbs_last_error']);
        });

        // Requests in the two new statuses go back to the nearest old one before the list is narrowed.
        DB::table('account_opening_requests')->where('status', 'verified')->update(['status' => 'submitted']);
        DB::table('account_opening_requests')->where('status', 'regional_review')->update(['status' => 'under_review']);
        EnumColumn::change('account_opening_requests', 'status', self::OLD_STATUSES, 'draft');
    }

    private function seedPermissions(): void
    {
        foreach (self::PERMISSIONS as $name) {
            Permission::findOrCreate($name, 'web');
        }

        foreach (self::ROLES as $roleName => $permissions) {
            $role = Role::findOrCreate($roleName, 'web');
            $role->givePermissionTo(array_filter($permissions, fn (string $name): bool => Permission::query()->where('name', $name)->where('guard_name', 'web')->exists()));
        }

        foreach (self::OFFICE_GRANTS as $roleName => $permissions) {
            $role = Role::query()->where('name', $roleName)->where('guard_name', 'web')->first();
            $role?->givePermissionTo(array_filter($permissions, fn (string $name): bool => Permission::query()->where('name', $name)->where('guard_name', 'web')->exists()));
        }

        Role::query()->where('name', 'super-admin')->where('guard_name', 'web')->first()?->givePermissionTo(self::PERMISSIONS);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function removePermissions(): void
    {
        Role::query()->whereIn('name', array_keys(self::ROLES))->where('guard_name', 'web')->delete();
        Permission::query()->whereIn('name', self::PERMISSIONS)->where('guard_name', 'web')->delete();

        // The region role could not approve before this migration.
        $region = Role::query()->where('name', 'region')->where('guard_name', 'web')->first();

        if ($region && $region->hasPermissionTo('approve account openings')) {
            $region->revokePermissionTo('approve account openings');
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
