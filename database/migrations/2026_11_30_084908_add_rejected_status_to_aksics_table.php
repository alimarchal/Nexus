<?php

use App\Support\Database\EnumColumn;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * AKSIC cases can be rejected (bulk action on the case list): a Rejected
     * status plus who rejected the case, when and why.
     */
    public function up(): void
    {
        EnumColumn::change('aksics', 'status', ['Pending', 'Approved', 'Rejected'], 'Pending');

        Schema::table('aksics', function (Blueprint $table) {
            $table->text('rejection_reason')->nullable()->after('status');
            $table->timestamp('rejected_at')->nullable()->after('rejection_reason');
            $table->foreignId('rejected_by')->nullable()->after('rejected_at')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        DB::table('aksics')->where('status', 'Rejected')->update(['status' => 'Pending']);

        Schema::table('aksics', function (Blueprint $table) {
            $table->dropConstrainedForeignId('rejected_by');
            $table->dropColumn(['rejection_reason', 'rejected_at']);
        });

        EnumColumn::change('aksics', 'status', ['Pending', 'Approved'], 'Pending');
    }
};
