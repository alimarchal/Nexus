<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A workflow, e.g. "account_opening": its versions, of which one is published (active).
 */
class WorkflowDefinition extends Model
{
    protected $guarded = ['id'];

    public static function forKey(string $key): self
    {
        return self::query()->where('key', $key)->firstOrFail();
    }

    public function versions(): HasMany
    {
        return $this->hasMany(WorkflowVersion::class, 'definition_id')->orderByDesc('number');
    }

    public function activeVersion(): BelongsTo
    {
        return $this->belongsTo(WorkflowVersion::class, 'active_version_id');
    }

    public function draftVersion(): ?WorkflowVersion
    {
        return $this->versions()->where('status', WorkflowVersion::STATUS_DRAFT)->first();
    }
}
