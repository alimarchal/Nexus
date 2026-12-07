<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An observation on a field (or on the case as a whole) raised by the Regional Officer, by Compliance or by the desk
 * manager. It travels down to the branch and comes back answered; the desk closes it.
 *
 *   draft -> open (sent with the next action) -> answered (branch reply) -> closed (desk)   closed/answered -> open (reopen)
 */
class WorkflowObservation extends Model
{
    public const STATUSES = ['draft', 'open', 'answered', 'closed'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime', 'closed_at' => 'datetime'];
    }

    public function instance(): BelongsTo
    {
        return $this->belongsTo(WorkflowInstance::class, 'instance_id');
    }

    public function raiser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'raised_by');
    }

    public function replies(): HasMany
    {
        return $this->hasMany(WorkflowObservationReply::class, 'observation_id')->orderBy('id');
    }

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }
}
