<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A stage of a workflow version: who works in it (permission + scope), how the case is held (shared queue, pick,
 * creator), whether the form can be edited, and for a terminal stage the outcome.
 *
 *   scope       own_branch | region_desk | queue:<key> | all | system
 *   queue_mode  creator | shared | shared_pick
 */
class WorkflowStage extends Model
{
    public const KIND_START = 'start';

    public const KIND_WORK = 'work';

    public const KIND_SYSTEM = 'system';

    public const KIND_TERMINAL = 'terminal';

    public const KINDS = [self::KIND_START, self::KIND_WORK, self::KIND_SYSTEM, self::KIND_TERMINAL];

    public const SCOPES = ['own_branch', 'region_desk', 'all', 'system'];

    public const QUEUE_MODES = ['creator', 'shared', 'shared_pick'];

    public const OUTCOMES = ['completed', 'declined'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['form_editable' => 'boolean', 'sort' => 'integer'];
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(WorkflowVersion::class, 'version_id');
    }

    public function outgoing(): HasMany
    {
        return $this->hasMany(WorkflowTransition::class, 'from_stage_id')->orderBy('priority')->orderBy('id');
    }

    public function isTerminal(): bool
    {
        return $this->kind === self::KIND_TERMINAL;
    }

    public function isSystem(): bool
    {
        return $this->kind === self::KIND_SYSTEM;
    }

    public function needsPick(): bool
    {
        return $this->queue_mode === 'shared_pick';
    }

    /** The named queue of a "queue:<key>" scope, or null. */
    public function namedQueue(): ?string
    {
        return str_starts_with((string) $this->scope, 'queue:') ? substr((string) $this->scope, 6) : null;
    }
}
