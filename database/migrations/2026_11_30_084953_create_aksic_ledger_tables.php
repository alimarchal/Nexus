<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\ColumnDefinition;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * AKSIC ledger for claimed cases (issue #238).
 *
 * aksic_claim_installments  which schedule instalments each claim line covers.
 *                           Keyed by (aksic_id, installment_no) as well as the
 *                           amortization id, because approving a case again
 *                           regenerates (force-deletes and recreates) its
 *                           schedule rows; the instalment number survives that.
 * aksic_repayments          customer payments per case, split on entry into
 *                           principal and (anything beyond the principal
 *                           balance) customer share.
 */
return new class extends Migration
{
    public function up(): void
    {
        // A first run that failed on MySQL / MariaDB leaves these tables behind (DDL is not rolled back).
        Schema::dropIfExists('aksic_repayments');
        Schema::dropIfExists('aksic_claim_installments');

        Schema::create('aksic_claim_installments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('aksic_claim_item_id')->constrained('aksic_claim_items')->cascadeOnDelete();
            $this->aksicIdColumn($table);
            $table->foreign('aksic_id')->references('id')->on('aksics')->cascadeOnDelete();
            $table->foreignId('aksic_amortization_id')->nullable()->constrained('aksic_amortizations')->nullOnDelete();
            $table->unsignedInteger('installment_no');
            $table->date('due_date');
            $table->decimal('markup_amount', 20, 6);
            $table->timestamps();

            $table->unique(['aksic_claim_item_id', 'installment_no'], 'aksic_claim_inst_item_installment_unique');
            $table->index(['aksic_id', 'installment_no'], 'aksic_claim_inst_aksic_installment_index');
        });

        Schema::create('aksic_repayments', function (Blueprint $table) {
            $table->id();
            $this->aksicIdColumn($table);
            $table->foreign('aksic_id')->references('id')->on('aksics')->cascadeOnDelete();
            $table->date('payment_date');
            $table->decimal('amount', 20, 2);
            $table->string('mode', 30);
            $table->string('reference', 100)->nullable();
            $table->decimal('principal_amount', 20, 2)->comment('Part of the payment applied to principal');
            $table->decimal('customer_share_amount', 20, 2)->comment('Part of the payment beyond the principal balance');
            $table->text('remarks')->nullable();
            $table->timestamps();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->softDeletes();

            $table->index(['aksic_id', 'payment_date']);
        });

    }

    public function down(): void
    {
        Schema::dropIfExists('aksic_repayments');
        Schema::dropIfExists('aksic_claim_installments');
    }

    /**
     * aksic_id with exactly the type, character set and collation of aksics.id.
     *
     * MySQL / MariaDB refuse a foreign key ("errno 150") when the two columns differ in any of
     * these, which happens when the table was created on another server version (native uuid vs
     * char(36)) or restored from a dump with another collation.
     */
    private function aksicIdColumn(Blueprint $table): ColumnDefinition
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return $table->uuid('aksic_id');
        }

        $parent = DB::selectOne(
            'select column_type as column_type, character_set_name as character_set_name, collation_name as collation_name from information_schema.columns
             where table_schema = database() and table_name = ? and column_name = ?',
            ['aksics', 'id'],
        );

        if ($parent === null || strtolower((string) $parent->column_type) === 'uuid') {
            return $table->uuid('aksic_id');
        }

        $column = $table->char('aksic_id', 36);

        if ($parent->character_set_name) {
            $column->charset($parent->character_set_name)->collation($parent->collation_name);
        }

        return $column;
    }
};
