<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Branch 0088 was created as an "EXAMPLE" placeholder. The AKSIC ledger workbook names it "Jabbi Branch, Bhimber".
     */
    public function up(): void
    {
        DB::table('branches')
            ->where('code', '0088')
            ->where('name', 'EXAMPLE')
            ->update(['name' => 'Jabbi Branch, Bhimber', 'updated_at' => now()]);
    }

    public function down(): void
    {
        DB::table('branches')
            ->where('code', '0088')
            ->where('name', 'Jabbi Branch, Bhimber')
            ->update(['name' => 'EXAMPLE', 'updated_at' => now()]);
    }
};
