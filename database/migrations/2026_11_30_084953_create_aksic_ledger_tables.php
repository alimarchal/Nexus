<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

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
 *
 * Existing claim lines are linked to the instalments falling due inside their
 * claim period, which is exactly what they were lodged for.
 */
return new class extends Migration
{
    private const PERMISSION = 'record aksic repayments';

    public function up(): void
    {
        Schema::create('aksic_claim_installments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('aksic_claim_item_id')->constrained('aksic_claim_items')->cascadeOnDelete();
            $table->foreignUuid('aksic_id')->constrained('aksics')->cascadeOnDelete();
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
            $table->foreignUuid('aksic_id')->constrained('aksics')->cascadeOnDelete();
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

        $this->linkExistingClaims();
        $this->seedPermission();
    }

    public function down(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();
        Permission::where('name', self::PERMISSION)->first()?->delete();
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        Schema::dropIfExists('aksic_repayments');
        Schema::dropIfExists('aksic_claim_installments');
    }

    private function linkExistingClaims(): void
    {
        $now = now();

        DB::table('aksic_claim_items')
            ->join('aksic_claims', 'aksic_claims.id', '=', 'aksic_claim_items.aksic_claim_id')
            ->select('aksic_claim_items.id', 'aksic_claim_items.aksic_id', 'aksic_claims.period_from', 'aksic_claims.period_to')
            ->orderBy('aksic_claim_items.id')
            ->chunk(500, function ($items) use ($now): void {
                foreach ($items as $item) {
                    $rows = DB::table('aksic_amortizations')
                        ->where('aksic_id', $item->aksic_id)
                        ->whereNull('deleted_at')
                        ->whereDate('due_date', '>=', $item->period_from)
                        ->whereDate('due_date', '<=', $item->period_to)
                        ->get(['id', 'installment_no', 'due_date', 'total_interest'])
                        ->map(fn ($row): array => [
                            'aksic_claim_item_id' => $item->id,
                            'aksic_id' => $item->aksic_id,
                            'aksic_amortization_id' => $row->id,
                            'installment_no' => $row->installment_no,
                            'due_date' => $row->due_date,
                            'markup_amount' => $row->total_interest,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ])
                        ->all();

                    if ($rows) {
                        DB::table('aksic_claim_installments')->insert($rows);
                    }
                }
            });
    }

    /**
     * Whoever can create AKSIC cases (branch data entry) may record repayments.
     */
    private function seedPermission(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        Permission::firstOrCreate(['name' => self::PERMISSION, 'guard_name' => 'web']);

        foreach (Role::all() as $role) {
            if ($role->name === 'super-admin' || $role->permissions->contains('name', 'create aksics')) {
                $role->givePermissionTo(self::PERMISSION);
            }
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
