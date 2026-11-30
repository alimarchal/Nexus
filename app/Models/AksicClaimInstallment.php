<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One schedule instalment covered by a claim line (issue #238).
 */
class AksicClaimInstallment extends Model
{
    protected $fillable = [
        'aksic_claim_item_id',
        'aksic_id',
        'aksic_amortization_id',
        'installment_no',
        'due_date',
        'markup_amount',
    ];

    protected function casts(): array
    {
        return [
            'installment_no' => 'integer',
            'due_date' => 'date',
            'markup_amount' => 'decimal:6',
        ];
    }

    public function claimItem(): BelongsTo
    {
        return $this->belongsTo(AksicClaimItem::class, 'aksic_claim_item_id');
    }

    public function aksic(): BelongsTo
    {
        return $this->belongsTo(Aksic::class);
    }

    public function amortization(): BelongsTo
    {
        return $this->belongsTo(AksicAmortization::class, 'aksic_amortization_id');
    }
}
