<?php

declare(strict_types=1);

namespace App\Services\Workflow;

use App\Models\AccountOpeningRequest;
use App\Models\Branch;
use App\Models\User;
use App\Models\WorkflowInstance;
use App\Models\WorkflowObservation;
use App\Models\WorkflowParticipant;
use App\Models\WorkflowQueueMember;
use App\Models\WorkflowStage;
use Illuminate\Database\Eloquent\Builder;

/**
 * The account opening cases a user works on, by tab: the queue (waiting for them, or for anyone in their desk queue to
 * pick), the cases they hold, the cases with open observations they must answer or raised, and every case they took
 * part in. Built from the same rules as ActorResolver: the stage permission, the branch, region desk or named queue.
 */
final class WorkflowInbox
{
    /** @var array<string, string> */
    public const TABS = ['queue' => 'Queue', 'mine' => 'Mine', 'observations' => 'Observations', 'participated' => 'Participated'];

    /**
     * @return Builder<AccountOpeningRequest>
     */
    public function tab(string $tab, User $user): Builder
    {
        $query = AccountOpeningRequest::query()->visibleTo($user);

        return match ($tab) {
            'mine' => $this->mine($query, $user),
            'observations' => $this->observations($query, $user),
            'participated' => $query->whereIn('workflow_instance_id', WorkflowParticipant::query()->where('user_id', $user->id)->select('instance_id')),
            default => $this->queue($query, $user),
        };
    }

    /**
     * Active cases in a stage this user may work and nobody holds: a branch stage of their branch, their region desk
     * queue, a named queue they sit on, or a stage open to all who hold its permission.
     *
     * @param  Builder<AccountOpeningRequest>  $query
     * @return Builder<AccountOpeningRequest>
     */
    public function queue(Builder $query, User $user): Builder
    {
        if ($user->is_active === 'No') {
            return $query->whereRaw('1 = 0');
        }

        $superAdmin = $user->hasRole('super-admin');
        $queues = WorkflowQueueMember::query()->where('user_id', $user->id)->where('is_active', true)->pluck('queue_key')->all();
        $regionIds = collect($queues)
            ->filter(fn (string $key) => str_starts_with($key, 'desk:region:'))
            ->map(fn (string $key) => (int) substr($key, strlen('desk:region:')))
            ->all();
        $stages = WorkflowStage::query()->whereIn('kind', [WorkflowStage::KIND_START, WorkflowStage::KIND_WORK])->get();

        return $query->where(function (Builder $any) use ($stages, $user, $superAdmin, $queues, $regionIds): void {
            $any->whereRaw('1 = 0');

            foreach ($stages as $stage) {
                if (! $superAdmin && ($stage->actor_permission === null || ! $user->can($stage->actor_permission))) {
                    continue;
                }

                $branches = match (true) {
                    $superAdmin, $stage->scope === 'all' => null,
                    $stage->scope === 'own_branch' => $user->branch_id ? [(int) $user->branch_id] : false,
                    $stage->scope === 'region_desk' => $regionIds !== [] ? Branch::query()->whereIn('region_id', $regionIds)->pluck('id')->all() : false,
                    $stage->namedQueue() !== null => in_array($stage->namedQueue(), $queues, true) ? null : false,
                    default => false,
                };
                if ($branches === false) {
                    continue;
                }

                $any->orWhere(fn (Builder $waiting) => $waiting
                    ->whereIn('workflow_instance_id', WorkflowInstance::query()
                        ->where('status', WorkflowInstance::STATUS_ACTIVE)
                        ->where('current_stage_id', $stage->id)
                        ->when($stage->needsPick(), fn (Builder $open) => $open->whereNull('assigned_user_id'))
                        ->select('id'))
                    ->when($branches !== null, fn (Builder $own) => $own->whereIn('branch_id', $branches)));
            }
        });
    }

    /**
     * @param  Builder<AccountOpeningRequest>  $query
     * @return Builder<AccountOpeningRequest>
     */
    public function mine(Builder $query, User $user): Builder
    {
        return $query->whereIn('workflow_instance_id', WorkflowInstance::query()
            ->where('status', WorkflowInstance::STATUS_ACTIVE)
            ->where('assigned_user_id', $user->id)
            ->select('id'));
    }

    /**
     * Cases with open or answered observations that are waiting for this user, held by them, or raised by them.
     *
     * @param  Builder<AccountOpeningRequest>  $query
     * @return Builder<AccountOpeningRequest>
     */
    public function observations(Builder $query, User $user): Builder
    {
        $open = WorkflowObservation::query()->whereIn('status', ['open', 'answered']);

        return $query
            ->whereIn('workflow_instance_id', (clone $open)->select('instance_id'))
            ->where(fn (Builder $mine) => $mine
                ->whereIn('id', $this->queue(AccountOpeningRequest::query(), $user)->select('id'))
                ->orWhereIn('id', $this->mine(AccountOpeningRequest::query(), $user)->select('id'))
                ->orWhereIn('workflow_instance_id', (clone $open)->where('raised_by', $user->id)->select('instance_id')));
    }
}
