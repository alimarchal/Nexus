<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Markup the Bank received for a claim-file row whose case is not identified yet. It counts in the claim's received
 * total but belongs to no loan, so it carries no district, region or branch.
 */
class AksicClaimUnallocatedReceipt extends Model
{
    use HasUuids;

    protected $fillable = [
        'aksic_claim_id',
        'name',
        'cnic',
        'claim_file_row',
        'amount',
        'remarks',
    ];

    protected function casts(): array
    {
        return [
            'claim_file_row' => 'integer',
            'amount' => 'decimal:2',
        ];
    }

    public function claim(): BelongsTo
    {
        return $this->belongsTo(AksicClaim::class, 'aksic_claim_id');
    }
}
