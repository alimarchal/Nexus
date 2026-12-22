<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A move from one stage to another, triggered by one of a fixed set of actions. Several transitions may share an
 * action from one stage: the first (by priority) whose condition matches is taken.
 */
class WorkflowTransition extends Model
{
    public const ACTIONS = [
        'submit' => 'Submit',
        'approve' => 'Approve',
        'return' => 'Return',
        'decline' => 'Decline',
        'observe' => 'Send observations',
        'answer_up' => 'Send answers back',
        'send_to_maker' => 'Send to inputter for changes',
        'resubmit' => 'Resubmit',
        'send_to_compliance' => 'Send to Compliance',
        'clear' => 'Clear',
        'recommend_decline' => 'Recommend decline',
        'push_core_banking' => 'Push to core banking',
        'retry_push' => 'Retry core banking',
        'system_accepted' => 'Accepted by core banking',
        'reopen' => 'Reopen',
        self::REASSIGN => 'Reassign',
    ];

    /** Taken with the Reassign form (it names the officer), never as a plain button (#343). */
    public const REASSIGN = 'reassign';

    public const OBSERVATION_RULES = ['none', 'has_open', 'none_open', 'all_closed'];

    public const STYLES = ['primary', 'secondary', 'danger'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'requires_reason' => 'boolean',
            'requires_fields' => 'array',
            'condition' => 'array',
            'exclude_actors' => 'array',
            'priority' => 'integer',
        ];
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(WorkflowVersion::class, 'version_id');
    }

    public function from(): BelongsTo
    {
        return $this->belongsTo(WorkflowStage::class, 'from_stage_id');
    }

    public function to(): BelongsTo
    {
        return $this->belongsTo(WorkflowStage::class, 'to_stage_id');
    }

    public function isSystemAction(): bool
    {
        return $this->action === 'system_accepted';
    }
}
