<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Tier follows the financing amount: 1 up to Rs 500,000, 2 up to Rs 1,000,000, 3 up to Rs 2,000,000.
     */
    public function up(): void
    {
        $amount = 'COALESCE(principal_amount, amount)';

        DB::table('aksics')->whereRaw("$amount > 0 AND $amount <= 500000")->update(['tier' => 1]);
        DB::table('aksics')->whereRaw("$amount > 500000 AND $amount <= 1000000")->update(['tier' => 2]);
        DB::table('aksics')->whereRaw("$amount > 1000000")->update(['tier' => 3]);
    }

    public function down(): void
    {
        // The previous tier values were not recorded and cannot be restored.
    }
};
