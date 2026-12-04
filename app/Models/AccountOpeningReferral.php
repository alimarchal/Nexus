<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An account opening request sent to another division or a named person for review (Compliance, Risk, Operations ...).
 *
 * While a referral is open the request is on hold: nobody edits it, moves it through the workflow or sends it to
 * core banking. The recipient may only comment (field by field), then return it to the sender or forward it on.
 *
 * @property string $status open, returned, forwarded, recalled
 */
class AccountOpeningReferral extends Model
{
    public const STATUS_OPEN = 'open';

    public const STATUS_RETURNED = 'returned';

    public const STATUS_FORWARDED = 'forwarded';

    public const STATUS_RECALLED = 'recalled';

    /** @var array<int, string> */
    public const PRIORITIES = ['normal', 'high', 'urgent'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'responded_at' => 'datetime',
            'due_at' => 'datetime',
        ];
    }

    public function accountOpeningRequest(): BelongsTo
    {
        return $this->belongsTo(AccountOpeningRequest::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function fromUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'from_user_id');
    }

    public function fromDivision(): BelongsTo
    {
        return $this->belongsTo(Division::class, 'from_division_id');
    }

    public function toUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'to_user_id');
    }

    public function toDivision(): BelongsTo
    {
        return $this->belongsTo(Division::class, 'to_division_id');
    }

    public function responder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responded_by');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(AccountOpeningComment::class, 'referral_id');
    }

    public function isOpen(): bool
    {
        return $this->status === self::STATUS_OPEN;
    }

    /** The named reviewer, or anyone in the division when no one is named. */
    public function isRecipient(User $user): bool
    {
        if ($this->to_user_id !== null) {
            return (int) $this->to_user_id === (int) $user->id;
        }

        return $this->to_division_id !== null && (int) $this->to_division_id === (int) $user->division_id;
    }

    public function isSender(User $user): bool
    {
        return (int) $this->from_user_id === (int) $user->id;
    }

    public function recipientName(): string
    {
        $division = $this->toDivision?->short_name ?: $this->toDivision?->name;

        return match (true) {
            $this->toUser !== null && $division !== null => "{$this->toUser->name} ({$division})",
            $this->toUser !== null => $this->toUser->name,
            $division !== null => $division,
            default => 'the reviewer',
        };
    }

    public function senderName(): string
    {
        $division = $this->fromDivision?->short_name ?: $this->fromDivision?->name;

        return trim(($this->fromUser?->name ?? 'System').($division ? " ({$division})" : ''));
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_OPEN => 'With reviewer',
            self::STATUS_RETURNED => 'Returned',
            self::STATUS_FORWARDED => 'Forwarded',
            self::STATUS_RECALLED => 'Recalled',
            default => ucfirst((string) $this->status),
        };
    }
}
