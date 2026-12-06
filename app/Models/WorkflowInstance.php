<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * One case running through a workflow: its current stage, who holds it, its flags, events, observations and the
 * people who took part.
 */
class WorkflowInstance extends Model
{
    public const STATUS_ACTIVE = 'active';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'flags' => 'array',
            'assigned_at' => 'datetime',
            'stage_entered_at' => 'datetime',
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function definition(): BelongsTo
    {
        return $this->belongsTo(WorkflowDefinition::class, 'definition_id');
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(WorkflowVersion::class, 'version_id');
    }

    public function stage(): BelongsTo
    {
        return $this->belongsTo(WorkflowStage::class, 'current_stage_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(WorkflowEvent::class, 'instance_id')->orderBy('created_at')->orderBy('id');
    }

    public function observations(): HasMany
    {
        return $this->hasMany(WorkflowObservation::class, 'instance_id')->orderBy('id');
    }

    public function participants(): HasMany
    {
        return $this->hasMany(WorkflowParticipant::class, 'instance_id');
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function flag(string $name): mixed
    {
        return ($this->flags ?? [])[$name] ?? null;
    }

    public function stageKey(): ?string
    {
        return $this->stage?->key;
    }
}
