<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('aksic_imports', function (Blueprint $table): void {
            $table->boolean('approve_after')->default(false)->after('allowed_branch_ids');
            $table->unsignedInteger('approved')->default(0)->after('skipped');
            $table->string('approve_cursor', 64)->nullable()->after('approved');
        });

        Schema::table('aksics', function (Blueprint $table): void {
            $table->unsignedBigInteger('aksic_import_id')->nullable()->after('status')->index();
        });
    }

    public function down(): void
    {
        Schema::table('aksics', function (Blueprint $table): void {
            $table->dropIndex(['aksic_import_id']);
            $table->dropColumn('aksic_import_id');
        });

        Schema::table('aksic_imports', function (Blueprint $table): void {
            $table->dropColumn(['approve_after', 'approved', 'approve_cursor']);
        });
    }
};
