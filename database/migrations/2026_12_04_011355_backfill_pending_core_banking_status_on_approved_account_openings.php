<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Requests approved before the core banking hand-off existed have cbs_status NULL. The pull API (cbs_status=pending),
 * the "Not yet sent" filter and the operations desk look for the literal 'pending', so mark them pending.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('account_opening_requests')->where('status', 'approved')->whereNull('cbs_status')->update(['cbs_status' => 'pending']);
    }

    public function down(): void
    {
        // Nothing to undo: 'pending' is what a NULL status already meant.
    }
};
