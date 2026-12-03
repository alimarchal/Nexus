<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One hand-off of an approved account opening request to the core banking system: what was sent (size and hash,
 * not the data itself, which stays in the request's own tables), where, the answer and how long it took.
 */
class AccountOpeningCbsTransmission extends Model
{
    use HasUuids;

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'http_status' => 'integer',
            'payload_bytes' => 'integer',
            'attachments' => 'integer',
            'duration_ms' => 'integer',
        ];
    }

    public function accountOpeningRequest(): BelongsTo
    {
        return $this->belongsTo(AccountOpeningRequest::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
