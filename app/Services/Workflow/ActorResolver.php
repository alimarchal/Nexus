<?php

declare(strict_types=1);

namespace App\Services\Workflow;

use App\Models\Branch;
use App\Models\User;
use App\Models\WorkflowEvent;
use App\Models\WorkflowInstance;
use App\Models\WorkflowQueueMember;
use App\Models\WorkflowStage;
use App\Models\WorkflowTransition;
use Illuminate\Database\Eloquent\Builder;

/**
 * Decides who may act on a case in a stage: the stage's permission, its scope (own branch, the region desk queue of
 * the case's branch, a named queue, or anyone), a pick on shared-pick stages, and maker-checker exclusions.
 * A super admin passes the permission and scope checks but not the exclusions.
 */
final class ActorResolver
{
    public function __construct(private readonly SubjectRegistry $subjects) {}

    public function canActInStage(WorkflowInstance $instance, User $user, WorkflowStage $stage): bool
    {
        if ($stage->isSystem() || $stage->isTerminal() || $user->is_active === 'No') {
            return false;
        }

        if ($user->hasRole('super-admin')) {
            return true;
        }

        if ($stage->actor_permission === null || ! $user->can($stage->actor_permission)) {
            return false;
        }

        $branchId = $this->branchIdOf($instance);

        return match (true) {
            $stage->scope === 'all' => true,
            $stage->scope === 'own_branch' => $branchId !== null && (int) $user->branch_id === $branchId,
            // An officer of another region works the case only when the Operations Manager reassigned it to them.
            $stage->scope === 'region_desk' => (($queue = $this->regionQueueOf($branchId)) !== null && $this->isMember($user, $queue))
                || ((int) $instance->assigned_user_id === (int) $user->id && $this->isRegionDeskMember($user)),
            $stage->namedQueue() !== null => $this->isMember($user, (string) $stage->namedQueue()),
            default => false,
        };
    }

    /**
     * Whether the Operations Manager may hand this case to the user: anyone who can work the stage for the case, and at a
     * region desk also an officer of another region (covering for leave); they then see and work that case only.
     */
    public function canTakeReassignment(WorkflowInstance $instance, User $user, WorkflowStage $stage): bool
    {
        if ($this->canActInStage($instance, $user, $stage)) {
            return true;
        }

        return $stage->scope === 'region_desk' && $user->is_active !== 'No' && $stage->actor_permission !== null
            && $user->can($stage->actor_permission) && $this->isRegionDeskMember($user);
    }

    /**
     * Who the Operations Manager can hand a case to: the stage's own eligible people, and at a region desk every active
     * member of any region desk who holds the stage's permission.
     *
     * @return Builder<User>
     */
    public function reassignableUsers(WorkflowStage $stage, ?int $branchId): Builder
    {
        if ($stage->scope !== 'region_desk') {
            return $this->eligibleUsers($stage, $branchId);
        }

        return $this->eligibleUsers(new WorkflowStage([...$stage->getAttributes(), 'scope' => 'all']), null)
            ->whereIn('id', WorkflowQueueMember::query()->where('queue_key', 'like', 'desk:region:%')->where('is_active', true)->select('user_id'));
    }

    public function canPerform(WorkflowInstance $instance, User $user, WorkflowTransition $transition): bool
    {
        $stage = $transition->from;
        if ($stage === null || (int) $instance->current_stage_id !== (int) $stage->id) {
            return false;
        }

        if ($stage->isSystem()) {
            // A waiting system stage (a failed core banking hand-off) can be retried by the Operations Manager.
            return ! $transition->isSystemAction() && $instance->isActive() && $user->is_active !== 'No'
                && ($user->hasRole('super-admin') || $user->can($this->subjects->forInstance($instance)->managerPermission()))
                && $instance->subject !== null && $this->subjects->forInstance($instance)->allowsAtSystemStage($instance->subject, $instance, $transition)
                && ! $this->isExcluded($instance, $user, $transition);
        }

        if (! $this->canActInStage($instance, $user, $stage)) {
            return false;
        }

        if ($stage->needsPick() && (int) $instance->assigned_user_id !== (int) $user->id) {
            return false;
        }

        return ! $this->isExcluded($instance, $user, $transition);
    }

    /** Whoever did one of the transition's excluded "stage_key:action" steps earlier on this case cannot do this one. */
    public function isExcluded(WorkflowInstance $instance, User $user, WorkflowTransition $transition): bool
    {
        foreach ((array) $transition->exclude_actors as $rule) {
            [$stageKey, $action] = array_pad(explode(':', (string) $rule, 2), 2, null);
            $done = WorkflowEvent::query()
                ->where('instance_id', $instance->id)
                ->where('actor_user_id', $user->id)
                ->where('from_stage_key', $stageKey)
                ->when($action !== null && $action !== '', fn (Builder $query) => $query->where('action', $action))
                ->exists();
            if ($done) {
                return true;
            }
        }

        return false;
    }

    /**
     * Active users who could work a stage for a case of this branch (super admins are left out).
     *
     * @return Builder<User>
     */
    public function eligibleUsers(WorkflowStage $stage, ?int $branchId): Builder
    {
        $query = User::query()->where('is_active', 'Yes')->whereDoesntHave('roles', fn (Builder $roles) => $roles->where('name', 'super-admin'));

        if ($stage->isSystem() || $stage->isTerminal() || $stage->actor_permission === null) {
            return $query->whereRaw('1 = 0');
        }

        $permission = $stage->actor_permission;
        $query->where(fn (Builder $holders) => $holders
            ->whereHas('permissions', fn (Builder $p) => $p->where('name', $permission))
            ->orWhereHas('roles.permissions', fn (Builder $p) => $p->where('name', $permission)))
            ->whereDoesntHave('deniedPermissions', fn (Builder $p) => $p->where('name', $permission));

        $queue = match (true) {
            $stage->scope === 'region_desk' => $this->regionQueueOf($branchId) ?? '',
            $stage->namedQueue() !== null => (string) $stage->namedQueue(),
            default => null,
        };

        return match (true) {
            $stage->scope === 'all' => $query,
            $stage->scope === 'own_branch' => $branchId === null ? $query->whereRaw('1 = 0') : $query->where('branch_id', $branchId),
            $queue !== null => $query->whereIn('id', WorkflowQueueMember::query()->where('queue_key', $queue)->where('is_active', true)->select('user_id')),
            default => $query->whereRaw('1 = 0'),
        };
    }

    /**
     * Whether someone can still work a desk queue: an active member whose own account is active and who holds the
     * permission. A queue whose members are all off the desk, or all suspended, is not staffed (#353).
     */
    public function queueIsStaffed(string $queue, string $permission): bool
    {
        return $this->eligibleUsers(new WorkflowStage(['kind' => WorkflowStage::KIND_WORK, 'actor_permission' => $permission, 'scope' => 'all']), null)
            ->whereIn('id', WorkflowQueueMember::query()->where('queue_key', $queue)->where('is_active', true)->select('user_id'))
            ->exists();
    }

    /** The case waits in a desk queue, held by nobody, and nobody can pick it from there (#353). */
    public function waitsAtUnstaffedDesk(WorkflowInstance $instance): bool
    {
        $stage = $instance->stage;

        return $instance->isActive() && $stage !== null && $stage->needsPick() && $instance->assigned_user_id === null
            && ! $this->eligibleUsers($stage, $this->branchIdOf($instance))->exists();
    }

    /** The permission of whoever manages the case's desk (reassigns, retries core banking). */
    public function managerPermissionFor(WorkflowInstance $instance): string
    {
        return $this->subjects->forInstance($instance)->managerPermission();
    }

    /**
     * Active users who manage the case's desk (super admins are left out).
     *
     * @return Builder<User>
     */
    public function managers(WorkflowInstance $instance): Builder
    {
        $permission = $this->managerPermissionFor($instance);

        return User::query()->where('is_active', 'Yes')
            ->whereDoesntHave('roles', fn (Builder $roles) => $roles->where('name', 'super-admin'))
            ->where(fn (Builder $holders) => $holders
                ->whereHas('permissions', fn (Builder $p) => $p->where('name', $permission))
                ->orWhereHas('roles.permissions', fn (Builder $p) => $p->where('name', $permission)))
            ->whereDoesntHave('deniedPermissions', fn (Builder $p) => $p->where('name', $permission));
    }

    public function branchIdOf(WorkflowInstance $instance): ?int
    {
        $subject = $instance->subject;

        return $subject === null ? null : $this->subjects->forInstance($instance)->branchId($subject);
    }

    public function regionQueueOf(?int $branchId): ?string
    {
        $regionId = $branchId === null ? null : Branch::query()->whereKey($branchId)->value('region_id');

        return $regionId === null ? null : WorkflowQueueMember::regionQueue((int) $regionId);
    }

    private function isRegionDeskMember(User $user): bool
    {
        return WorkflowQueueMember::query()->where('queue_key', 'like', 'desk:region:%')->where('user_id', $user->id)->where('is_active', true)->exists();
    }

    private function isMember(User $user, string $queue): bool
    {
        return WorkflowQueueMember::query()->where('queue_key', $queue)->where('user_id', $user->id)->where('is_active', true)->exists();
    }
}
