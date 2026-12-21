<?php

namespace App\Models;

use Database\Factories\AksicImportFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AksicImport extends Model
{
    /** @use HasFactory<AksicImportFactory> */
    use HasFactory;

    public const QUEUED = 'queued';

    public const PROCESSING = 'processing';

    public const COMPLETED = 'completed';

    public const FAILED = 'failed';

    /** Row errors kept on the run (a full 5,000-row file with every row bad still fits). */
    public const MAX_ERRORS = 5000;

    protected $fillable = [
        'user_id',
        'original_name',
        'file_path',
        'status',
        'total_rows',
        'last_row',
        'processed_rows',
        'imported',
        'skipped',
        'errors',
        'allowed_branch_ids',
        'approve_after',
        'approved',
        'approve_cursor',
        'message',
        'attempts',
        'started_at',
        'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'errors' => 'array',
            'allowed_branch_ids' => 'array',
            'total_rows' => 'integer',
            'last_row' => 'integer',
            'processed_rows' => 'integer',
            'imported' => 'integer',
            'skipped' => 'integer',
            'approved' => 'integer',
            'approve_after' => 'boolean',
            'attempts' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isFinished(): bool
    {
        return in_array($this->status, [self::COMPLETED, self::FAILED], true);
    }

    public function percent(): int
    {
        if (! $this->total_rows) {
            return $this->status === self::COMPLETED ? 100 : 0;
        }

        return (int) min(100, floor($this->processed_rows / $this->total_rows * 100));
    }
}
