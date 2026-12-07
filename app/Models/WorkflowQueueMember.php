<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A user's membership of a desk queue: "desk:region:<id>" for a region's Regional Officer, "desk:compliance".
 */
class WorkflowQueueMember extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public static function regionQueue(int $regionId): string
    {
        return 'desk:region:'.$regionId;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
