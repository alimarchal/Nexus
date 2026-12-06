<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A user who took part in a case (acted, was assigned, reassigned away, observed, referred). They keep read access
 * to the case and its history.
 */
class WorkflowParticipant extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['first_involved_at' => 'datetime'];
    }

    public function instance(): BelongsTo
    {
        return $this->belongsTo(WorkflowInstance::class, 'instance_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
