<?php

declare(strict_types=1);

namespace App\Services\Workflow;

use App\Models\User;

/**
 * Who a user is at this moment (name, email, designation, branch, region, division and roles), keyed exactly as the
 * actor columns of workflow_events. Stored with each audit entry so a later rename or transfer never rewrites history.
 */
final class ActorSnapshot
{
    /**
     * @return array{actor_user_id?: int, actor_name?: string, actor_email?: string|null, actor_designation?: string|null, actor_branch_id?: int|null, actor_branch_code?: string|null, actor_branch_name?: string|null, actor_region_id?: int|null, actor_region_name?: string|null, actor_division_id?: int|null, actor_division_name?: string|null, actor_roles?: array<int, string>}
     */
    public static function of(?User $user): array
    {
        if ($user === null) {
            return [];
        }

        $user->loadMissing(['designation', 'branch.region', 'region', 'division']);
        $region = $user->region ?? $user->branch?->region;

        return [
            'actor_user_id' => $user->id,
            'actor_name' => $user->name,
            'actor_email' => $user->email,
            'actor_designation' => $user->designation?->name,
            'actor_branch_id' => $user->branch?->id,
            'actor_branch_code' => $user->branch?->code,
            'actor_branch_name' => $user->branch?->name,
            'actor_region_id' => $region?->id,
            'actor_region_name' => $region?->name,
            'actor_division_id' => $user->division?->id,
            'actor_division_name' => $user->division?->name,
            'actor_roles' => $user->getRoleNames()->sort()->values()->all(),
        ];
    }

    /**
     * "Name (Designation)" for one-line display.
     */
    public static function label(?User $user): string
    {
        if ($user === null) {
            return 'System';
        }

        $designation = $user->designation?->name;

        return $user->name.($designation ? " ({$designation})" : '');
    }
}
