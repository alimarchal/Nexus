<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Roles and permissions are deactivated instead of deleted (only when nobody uses them).
 * An inactive role or permission is no longer offered on the user and role forms.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach ([config('permission.table_names.roles'), config('permission.table_names.permissions')] as $table) {
            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->boolean('is_active')->default(true)->after('guard_name');
            });
        }
    }

    public function down(): void
    {
        foreach ([config('permission.table_names.roles'), config('permission.table_names.permissions')] as $table) {
            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->dropColumn('is_active');
            });
        }
    }
};
