<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every change to an account opening request: who did what, when, from where. Append only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('account_opening_histories', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('account_opening_request_id')->constrained()->cascadeOnDelete();
            $table->string('event', 30)->comment('created, step_saved, submitted, approved, rejected, unlocked');
            $table->string('step', 30)->nullable();
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30)->nullable();
            $table->string('stage', 20)->nullable()->comment('maker, checker, region, admin, system');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('changes')->nullable()->comment('{"Field label": {"old": "...", "new": "..."}}');
            $table->text('note')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('created_at', 6)->useCurrent();

            $table->index(['account_opening_request_id', 'created_at'], 'aof_history_request_time');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_opening_histories');
    }
};
