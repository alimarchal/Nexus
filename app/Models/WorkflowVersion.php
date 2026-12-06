<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One version of a workflow: its stages and transitions. Draft versions are edited in Settings; publishing one
 * retires the previous version and moves running cases onto it.
 */
class WorkflowVersion extends Model
{
    public const STATUS_DRAFT = 'draft';

    public const STATUS_PUBLISHED = 'published';

    public const STATUS_RETIRED = 'retired';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['published_at' => 'datetime'];
    }

    public function definition(): BelongsTo
    {
        return $this->belongsTo(WorkflowDefinition::class, 'definition_id');
    }

    public function stages(): HasMany
    {
        return $this->hasMany(WorkflowStage::class, 'version_id')->orderBy('sort')->orderBy('id');
    }

    public function transitions(): HasMany
    {
        return $this->hasMany(WorkflowTransition::class, 'version_id')->orderBy('priority')->orderBy('id');
    }

    public function stage(string $key): ?WorkflowStage
    {
        return $this->stages->firstWhere('key', $key);
    }

    public function startStage(): ?WorkflowStage
    {
        return $this->stages->firstWhere('kind', WorkflowStage::KIND_START);
    }

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }
}
