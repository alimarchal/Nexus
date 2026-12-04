<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Application settings an administrator changes on the Settings pages (core banking endpoints and tokens, ...),
 * so a change needs no .env edit or deployment. Secrets are stored encrypted with the application key.
 * Works on MySQL / MariaDB, PostgreSQL and SQLite.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('app_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 150)->unique()->comment('Dotted setting name, e.g. core_banking.new.endpoint');
            $table->text('value')->nullable()->comment('Plain value, or the encrypted value when is_encrypted');
            $table->boolean('is_encrypted')->default(false);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_settings');
    }
};
