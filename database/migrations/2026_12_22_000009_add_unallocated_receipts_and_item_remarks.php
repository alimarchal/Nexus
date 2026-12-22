<?php

use App\Support\Database\UuidKey;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('aksic_claim_items', 'remarks')) {
            Schema::table('aksic_claim_items', function (Blueprint $table) {
                $table->text('remarks')->nullable()->after('markup_amount');
            });
        }

        if (! Schema::hasTable('aksic_claim_unallocated_receipts')) {
            Schema::create('aksic_claim_unallocated_receipts', function (Blueprint $table) {
                $table->uuid('id')->primary();
                UuidKey::foreignTo($table, 'aksic_claim_id', 'aksic_claims', 'aksic_unalloc_receipt_claim_fk');
                $table->string('name');
                $table->string('cnic', 20)->nullable();
                $table->unsignedInteger('claim_file_row')->nullable();
                $table->decimal('amount', 20, 2);
                $table->text('remarks')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('aksic_claim_unallocated_receipts');

        if (Schema::hasColumn('aksic_claim_items', 'remarks')) {
            Schema::table('aksic_claim_items', function (Blueprint $table) {
                $table->dropColumn('remarks');
            });
        }
    }
};
