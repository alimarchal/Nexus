<?php

declare(strict_types=1);

namespace App\Models;

use App\Exceptions\WorkflowException;
use App\Support\Database\WorkflowAuditTriggers;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of the append-only audit trail of a case: a stage move, a pick, a reassignment, a field save, an
 * observation, a print or a core banking hand-off. It keeps who the actor was at that moment (name, designation,
 * branch, region, division and roles), so renaming or transferring the user later never changes old entries.
 * It can never be updated or deleted.
 */
class WorkflowEvent extends Model
{
    public const UPDATED_AT = null;

    /** Microsecond precision keeps entries made within the same second in order. */
    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new WorkflowException(WorkflowAuditTriggers::MESSAGE));
        static::deleting(fn (): never => throw new WorkflowException(WorkflowAuditTriggers::MESSAGE));
    }

    protected function casts(): array
    {
        return [
            'changes' => 'array',
            'payload' => 'array',
            'actor_roles' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function instance(): BelongsTo
    {
        return $this->belongsTo(WorkflowInstance::class, 'instance_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    /** "Name (Designation, 0001 Main Branch)" as the actor was at the time. */
    public function actorLine(): string
    {
        if ($this->actor_name === null) {
            return 'System';
        }

        $office = $this->actor_branch_code
            ? trim($this->actor_branch_code.' '.$this->actor_branch_name)
            : ($this->actor_division_name ?? $this->actor_region_name);

        $details = array_filter([$this->actor_designation, $office]);

        return $this->actor_name.($details !== [] ? ' ('.implode(', ', $details).')' : '');
    }
}
