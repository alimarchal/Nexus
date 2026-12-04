<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A reviewer's observation or objection on one field of an account opening request ("general" for the whole form).
 *
 * Drafts are saved as the reviewer types and only the author sees them; "Submit comments" publishes them all at once
 * (one timeline entry). A maker, checker or the sender resolves a submitted comment with a note.
 */
class AccountOpeningComment extends Model
{
    public const KINDS = ['observation', 'objection'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'submitted_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    public function accountOpeningRequest(): BelongsTo
    {
        return $this->belongsTo(AccountOpeningRequest::class);
    }

    public function referral(): BelongsTo
    {
        return $this->belongsTo(AccountOpeningReferral::class, 'referral_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    /** Submitted and resolved comments, plus this user's own drafts. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $query->where(fn (Builder $q) => $q->where('status', '!=', 'draft')->orWhere('user_id', $user->id));
    }

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }
}
