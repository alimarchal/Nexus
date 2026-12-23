<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('aksic_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('original_name');
            $table->string('file_path');
            $table->string('status', 20)->default('queued')->index();
            $table->unsignedInteger('total_rows')->nullable();
            $table->unsignedInteger('last_row')->default(1);
            $table->unsignedInteger('processed_rows')->default(0);
            $table->unsignedInteger('imported')->default(0);
            $table->unsignedInteger('skipped')->default(0);
            $table->unsignedInteger('approved')->default(0);
            $table->string('approve_cursor', 64)->nullable();
            $table->json('errors')->nullable();
            $table->json('allowed_branch_ids')->nullable();
            $table->boolean('approve_after')->default(false);
            $table->text('message')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('aksic_imports');
    }
};
