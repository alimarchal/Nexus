<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * The branch's answer to an observation, with optional attachments (private: opened only through the case page).
 */
class WorkflowObservationReply extends Model implements HasMedia
{
    use HasUuids, InteractsWithMedia;

    public const COLLECTION = 'attachments';

    protected $guarded = ['id'];

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(self::COLLECTION)->useDisk((string) config('account_opening.paper_uploads_disk', 'local'));
    }

    public function observation(): BelongsTo
    {
        return $this->belongsTo(WorkflowObservation::class, 'observation_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
