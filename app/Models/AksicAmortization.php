<?php

namespace App\Models;

use App\Traits\UserTracking;
use Database\Factories\AksicAmortizationFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Query\Builder as QueryBuilder;

class AksicAmortization extends Model
{
    /** @use HasFactory<AksicAmortizationFactory> */
    use HasFactory, SoftDeletes, UserTracking;

    protected $fillable = [
        'aksic_id',
        'installment_no',
        'period_start_date',
        'due_date',
        'days',
        'principal_amount_os',
        'installment_per_month',
        'product',
        'interest_rate_per_month',
        'total_interest',
        'total_rate',
        'total_installment',
        'principal_balance_after_installment',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'period_start_date' => 'date',
            'due_date' => 'date',
            'days' => 'integer',
            'principal_amount_os' => 'decimal:6',
            'installment_per_month' => 'decimal:6',
            'product' => 'decimal:6',
            'interest_rate_per_month' => 'decimal:6',
            'total_interest' => 'decimal:6',
            'total_rate' => 'decimal:6',
            'total_installment' => 'decimal:6',
            'principal_balance_after_installment' => 'decimal:6',
        ];
    }

    public function aksic(): BelongsTo
    {
        return $this->belongsTo(Aksic::class);
    }

    /**
     * Instalments not sitting in a live claim (lodged or settled, not deleted).
     * An instalment in a rejected or deleted claim is claimable again.
     */
    #[Scope]
    protected function unclaimed(Builder $query): void
    {
        $query->whereNotExists(fn (QueryBuilder $sub) => $sub->selectRaw('1')
            ->from('aksic_claim_installments')
            ->join('aksic_claim_items', 'aksic_claim_items.id', '=', 'aksic_claim_installments.aksic_claim_item_id')
            ->join('aksic_claims', 'aksic_claims.id', '=', 'aksic_claim_items.aksic_claim_id')
            ->whereColumn('aksic_claim_installments.aksic_id', 'aksic_amortizations.aksic_id')
            ->whereColumn('aksic_claim_installments.installment_no', 'aksic_amortizations.installment_no')
            ->where('aksic_claims.status', '!=', 'Rejected')
            ->whereNull('aksic_claims.deleted_at'));
    }
}
