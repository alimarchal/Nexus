<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Branch staff copy full addresses from the paper form, so Tehsil/District
     * (was 120) and Nearest Landmark (was 150) take up to 255 characters on
     * both the customer addresses and the next of kin.
     */
    public function up(): void
    {
        foreach (['customer_addresses', 'customer_next_of_kin'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->string('tehsil_district', 255)->nullable()->comment('Tehsil/District')->change();
                $table->string('nearest_landmark', 255)->nullable()->comment('Nearest Landmark')->change();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // The columns stay at 255: rows saved with longer values may exist.
    }
};
