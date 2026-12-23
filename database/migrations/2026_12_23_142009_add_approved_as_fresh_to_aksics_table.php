<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An Existing business that the Industries Department / AKSIC approved to be treated as Fresh. Its business type stays
 * Existing; the Fresh / Existing split of the quota reports and of the budget counts it as Fresh.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('aksics', function (Blueprint $table): void {
            $table->boolean('approved_as_fresh')->default(false)->after('is_startup_business');
        });
    }

    public function down(): void
    {
        Schema::table('aksics', function (Blueprint $table): void {
            $table->dropColumn('approved_as_fresh');
        });
    }
};
