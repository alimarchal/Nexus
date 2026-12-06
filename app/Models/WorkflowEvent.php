<?php

declare(strict_types=1);

namespace App\Models;

use App\Exceptions\WorkflowException;
use App\Support\Database\WorkflowAuditTriggers;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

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

    /** What each kind of entry is called on the timeline and the print. Stage moves are named by their action. */
    public const LABELS = [
        'started' => 'Started',
        'created' => 'Started',
        'step_saved' => 'Saved',
        'picked' => 'Picked from the queue',
        'reassigned' => 'Reassigned',
        'printed' => 'Printed',
        'cbs_sent' => 'Sent to core banking',
        'cbs_failed' => 'Core banking hand-off failed',
        'cbs_acknowledged' => 'Core banking acknowledged',
        'observation_raised' => 'Observation raised',
        'observation_answered' => 'Observation answered',
        'observation_closed' => 'Observation closed',
        'observation_reopened' => 'Observation reopened',
        'version_moved' => 'Moved to a new workflow version',
        'referred' => 'Referred for comments',
        'referral_forwarded' => 'Referral forwarded',
        'referral_returned' => 'Referral returned',
        'referral_recalled' => 'Referral recalled',
        'comments_submitted' => 'Comments submitted',
        'comment_resolved' => 'Comment resolved',
    ];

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

    /** "Approve", "Picked from the queue", "Risk category: High". */
    public function label(): string
    {
        return match ($this->event) {
            'transition' => WorkflowTransition::ACTIONS[$this->action] ?? Str::headline((string) $this->action),
            'category_set' => 'Risk category: '.($this->getAttribute('changes')['risk_category']['new'] ?? '—'),
            default => self::LABELS[$this->event] ?? Str::headline($this->event),
        };
    }

    /** A short line of what the payload says: who a case was reassigned to, which field an observation is on. */
    public function detail(): ?string
    {
        $payload = $this->payload ?? [];

        return match (true) {
            $this->event === 'reassigned' => ($payload['from'] ?? '—').' → '.($payload['to'] ?? '—'),
            $this->event === 'version_moved' => 'Version '.($payload['from_version'] ?? '?').' → '.($payload['to_version'] ?? '?'),
            str_starts_with($this->event, 'observation_') => 'On: '.($payload['field_label'] ?? 'the whole form'),
            default => null,
        };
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
