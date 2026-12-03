<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A CIF number is the branch code, the date and a serial ("0001-20261203-0001"). With a prefix (the demo data's
     * "DEMO-", or a core banking system's own) it outgrew 20 characters, and MySQL strict mode and PostgreSQL refuse
     * the longer value (SQLite never checked it). CIF and account numbers now take up to 40 characters.
     */
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            $table->string('cif_number', 40)->comment('Client/Relationship ID -- AOF p.1 aur CIF header')->change();
        });

        Schema::table('accounts', function (Blueprint $table): void {
            $table->string('account_number', 40)->comment('Account Number')->change();
        });
    }

    public function down(): void
    {
        // The columns stay at 40: rows saved with longer values may exist.
    }
};
