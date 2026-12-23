<?php

use App\Support\Database\UuidKey;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Markup received against a claim for a row whose case is not yet known.
 */
return new class extends Migration
{
    public function up(): void
    {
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

    public function down(): void
    {
        Schema::dropIfExists('aksic_claim_unallocated_receipts');
    }
};
