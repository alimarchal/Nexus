<?php

declare(strict_types=1);

namespace App\Observers;

use App\Models\User;
use App\Models\UserProfileChange;
use Illuminate\Support\Facades\Auth;

/**
 * Keeps a history of changes to a user's name, email, designation and office, and (through logRoles) their roles:
 * old value, new value, who changed it and when.
 */
class UserProfileObserver
{
    /** @var array<int, string> */
    public const TRACKED = ['name', 'email', 'designation_id', 'branch_id', 'region_id', 'division_id'];

    public function updated(User $user): void
    {
        foreach (self::TRACKED as $field) {
            if (! $user->wasChanged($field)) {
                continue;
            }

            self::write($user, $field, $user->getOriginal($field), $user->getAttribute($field), Auth::user());
        }
    }

    /**
     * @param  array<int, string>  $before
     * @param  array<int, string>  $after
     */
    public static function logRoles(User $user, array $before, array $after, ?User $by): void
    {
        sort($before);
        sort($after);
        if ($before === $after) {
            return;
        }

        self::write($user, 'roles', implode(', ', $before), implode(', ', $after), $by);
    }

    private static function write(User $user, string $field, mixed $old, mixed $new, mixed $by): void
    {
        UserProfileChange::query()->create([
            'user_id' => $user->id,
            'field' => $field,
            'old_value' => $old === null ? null : (string) $old,
            'new_value' => $new === null ? null : (string) $new,
            'changed_by_id' => $by instanceof User ? $by->id : null,
            'changed_by_name' => $by instanceof User ? $by->name : null,
        ]);
    }
}
