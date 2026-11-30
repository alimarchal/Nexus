<?php

namespace App\Models;

use App\Traits\UserTracking;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A customer payment on an AKSIC case (issue #238). The amount is split on
 * entry: principal first, anything beyond the principal balance is customer share.
 */
class AksicRepayment extends Model
{
    use SoftDeletes, UserTracking;

    public const MODES = ['Cash', 'Cheque', 'Account Debit', 'Transfer'];

    protected $fillable = [
        'aksic_id',
        'payment_date',
        'amount',
        'mode',
        'reference',
        'principal_amount',
        'customer_share_amount',
        'remarks',
    ];

    protected function casts(): array
    {
        return [
            'payment_date' => 'date',
            'amount' => 'decimal:2',
            'principal_amount' => 'decimal:2',
            'customer_share_amount' => 'decimal:2',
        ];
    }

    public function aksic(): BelongsTo
    {
        return $this->belongsTo(Aksic::class);
    }
}
