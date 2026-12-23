<?php

declare(strict_types=1);

use App\Support\Database\UuidKey;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Log of every attempt to hand an approved account opening to core banking.
 * Works on MySQL / MariaDB, PostgreSQL and SQLite.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('account_opening_cbs_transmissions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            // Explicit short names: the generated ones pass MySQL's 64-character identifier limit.
            UuidKey::foreignTo($table, 'account_opening_request_id', 'account_opening_requests', 'aof_cbs_tx_request_fk');
            $table->foreignId('user_id')->nullable()->constrained('users', indexName: 'aof_cbs_tx_user_fk')->nullOnDelete();
            $table->string('edition', 10)->nullable()->comment('new or old core banking system');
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
        Schema::dropIfExists('account_opening_cbs_transmissions');
    }
};
