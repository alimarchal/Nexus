<?php

declare(strict_types=1);

namespace App\Services\Workflow;

use App\Events\WorkflowEventRecorded;
use App\Exceptions\WorkflowException;
use App\Models\User;
use App\Models\WorkflowDefinition;
use App\Models\WorkflowEvent;
use App\Models\WorkflowInstance;
use App\Models\WorkflowObservation;
use App\Models\WorkflowParticipant;
use App\Models\WorkflowStage;
use App\Models\WorkflowTransition;
use App\Services\Workflow\Contracts\WorkflowSubjectAdapter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Runs cases through a published workflow version: start, the actions open to a user, perform, pick and reassign.
 * Every change runs in a transaction with the instance row locked, and writes an audit event with the actor as they
 * were at that moment.
 *
 * Instance flags kept by the engine:
 *   creator_id        the user who started the case (creator stages go back to them)
 *   previous_stage    the stage the case came from (routes a Compliance decline recommendation back to whoever sent the case)
 *   last_action       the action that moved the case last
 *   stage_assignees   per shared-pick stage, who held it last (a case coming back goes to the same person)
 */
final class WorkflowEngine
{
    public function __construct(
        private readonly SubjectRegistry $subjects,
        private readonly ActorResolver $actors,
        private readonly ConditionEvaluator $conditions,
    ) {}

    public function start(Model $subject, User $user): WorkflowInstance
    {
        $definition = WorkflowDefinition::query()->where('subject_type', $subject->getMorphClass())->first()
            ?? throw new WorkflowException('No workflow is set up for this kind of record.');
        $version = $definition->activeVersion
            ?? throw new WorkflowException("The {$definition->name} workflow has no published version.");
        $stage = $version->startStage()
            ?? throw new WorkflowException("The {$definition->name} workflow has no start stage.");

        return DB::transaction(function () use ($subject, $user, $definition, $version, $stage): WorkflowInstance {
            if ($this->instanceFor($subject) !== null) {
                throw new WorkflowException('This record is already in the workflow.');
            }

            $instance = new WorkflowInstance([
                'subject_type' => $subject->getMorphClass(),
                'subject_id' => (string) $subject->getKey(),
                'definition_id' => $definition->id,
                'version_id' => $version->id,
                'current_stage_id' => $stage->id,
                'status' => WorkflowInstance::STATUS_ACTIVE,
                'flags' => ['creator_id' => $user->id],
            ]);
            $instance->setRelation('subject', $subject);

            if (! $this->actors->canActInStage($instance, $user, $stage)) {
                throw new WorkflowException("You cannot start a case in \"{$stage->name}\".");
            }

            $instance->forceFill(['started_at' => now()])->save();
            $this->enter($instance, $stage);
            $instance->save();

            $this->record($instance, 'started', $user, ['to_stage_key' => $stage->key]);
            $this->involve($instance, $user, 'acted');
            $this->adapter($instance)->onEnterStage($subject, $instance, $stage, $user);

            return $instance->fresh();
        });
    }

    /**
     * Puts a record that existed before the engine straight into a stage of the published version, with no permission
     * check (a data migration, not a person's action). The record's creator holds a creator stage, as on start.
     */
    public function adopt(Model $subject, string $stageKey, ?User $creator, string $note): WorkflowInstance
    {
        $definition = WorkflowDefinition::query()->where('subject_type', $subject->getMorphClass())->first()
            ?? throw new WorkflowException('No workflow is set up for this kind of record.');
        $version = $definition->activeVersion
            ?? throw new WorkflowException("The {$definition->name} workflow has no published version.");
        $stage = $version->stage($stageKey)
            ?? throw new WorkflowException("The {$definition->name} workflow has no stage \"{$stageKey}\".");

        return DB::transaction(function () use ($subject, $creator, $definition, $version, $stage, $note): WorkflowInstance {
            $instance = new WorkflowInstance([
                'subject_type' => $subject->getMorphClass(),
                'subject_id' => (string) $subject->getKey(),
                'definition_id' => $definition->id,
                'version_id' => $version->id,
                'current_stage_id' => $stage->id,
                'status' => WorkflowInstance::STATUS_ACTIVE,
                'flags' => ['creator_id' => $creator?->id],
            ]);
            $instance->setRelation('subject', $subject);
            $instance->forceFill(['started_at' => $subject->getAttribute('created_at') ?? now()])->save();
            $this->enter($instance, $stage);
            $instance->save();

            $this->record($instance, 'started', null, ['to_stage_key' => $stage->key, 'note' => $note]);
            if ($creator !== null) {
                $this->involve($instance, $creator, 'acted');
            }
            $this->adapter($instance)->onEnterStage($subject, $instance, $stage, null);

            return $instance->fresh();
        });
    }

    public function instanceFor(Model $subject): ?WorkflowInstance
    {
        return WorkflowInstance::query()
            ->where('subject_type', $subject->getMorphClass())
            ->where('subject_id', (string) $subject->getKey())
            ->first();
    }

    /**
     * The actions this user can take now: one transition per action (the first whose condition matches, by priority).
     *
     * @return Collection<int, WorkflowTransition>
     */
    public function availableActions(WorkflowInstance $instance, User $user): Collection
    {
        if (! $instance->isActive() || $instance->subject === null || $this->adapter($instance)->blockedReason($instance->subject) !== null) {
            return collect();
        }

        return $this->resolvedTransitions($instance)
            ->reject(fn (WorkflowTransition $transition) => $transition->action === WorkflowTransition::REASSIGN)
            ->filter(fn (WorkflowTransition $transition) => $this->actors->canPerform($instance, $user, $transition))
            ->values();
    }

    /**
     * The stage a case can be reassigned in: the desk queue it waits in, or the queue its "reassign" transition leads to
     * (the Operations Manager sends a case waiting for them to a chosen Regional Officer, #343). Null when it cannot be.
     */
    public function reassignStage(WorkflowInstance $instance): ?WorkflowStage
    {
        $stage = $instance->stage;
        if (! $instance->isActive() || $stage === null) {
            return null;
        }

        if ($stage->needsPick()) {
            return $stage;
        }

        $target = $this->resolve($instance, WorkflowTransition::REASSIGN)?->to;

        return $target?->needsPick() ? $target : null;
    }

    /**
     * @param  array{reason?: string|null, note?: string|null}  $input
     */
    public function perform(WorkflowInstance $instance, int $transitionId, User $user, array $input = []): WorkflowInstance
    {
        return DB::transaction(function () use ($instance, $transitionId, $user, $input): WorkflowInstance {
            $locked = $this->lock($instance);
            $chosen = WorkflowTransition::query()->find($transitionId);
            if ($chosen === null || (int) $chosen->from_stage_id !== (int) $locked->current_stage_id) {
                throw new WorkflowException('This action is no longer available: the case has moved on.');
            }

            $blocked = $this->adapter($locked)->blockedReason($locked->subject);
            if ($blocked !== null) {
                throw new WorkflowException($blocked);
            }

            if ($chosen->action === WorkflowTransition::REASSIGN) {
                throw new WorkflowException('Use Reassign: it asks which officer gets the case.');
            }

            $transition = $this->resolve($locked, $chosen->action)
                ?? throw new WorkflowException('This action is not available for this case.');
            if (! $this->actors->canPerform($locked, $user, $transition)) {
                throw new WorkflowException('You cannot take this action on this case.');
            }

            $this->publishDrafts($locked, $user);
            $this->move($locked, $transition, $user, $input);

            return $locked->fresh();
        });
    }

    /** Performs the current stage's transition for an action on behalf of the system, without actor checks. */
    public function systemPerform(WorkflowInstance $instance, string $action, ?User $user = null): void
    {
        DB::transaction(function () use ($instance, $action, $user): void {
            $locked = $this->lock($instance);
            $transition = $this->resolve($locked, $action)
                ?? throw new WorkflowException("The case cannot \"{$action}\" from \"{$locked->stage?->name}\".");
            $this->move($locked, $transition, $user, []);
        });
    }

    /**
     * Puts a closed case back into a stage (a super admin reopening a declined case). The caller checks who may.
     */
    public function reopen(WorkflowInstance $instance, string $stageKey, User $user, string $reason): void
    {
        DB::transaction(function () use ($instance, $stageKey, $user, $reason): void {
            $locked = $this->lock($instance);
            $from = $locked->stage;
            $to = $locked->version->stage($stageKey) ?? throw new WorkflowException("The workflow has no \"{$stageKey}\" stage.");

            $locked->flags = [...($locked->flags ?? []), 'previous_stage' => $from?->key, 'last_action' => 'reopen'];
            $locked->forceFill(['status' => WorkflowInstance::STATUS_ACTIVE, 'ended_at' => null]);
            $this->enter($locked, $to);
            $locked->save();

            $this->record($locked, 'transition', $user, ['action' => 'reopen', 'from_stage_key' => $from?->key, 'to_stage_key' => $to->key, 'reason' => trim($reason)]);
            $this->involve($locked, $user, 'acted');
            $this->adapter($locked)->onEnterStage($locked->subject, $locked, $to, $user);
        });
    }

    public function pick(WorkflowInstance $instance, User $user): void
    {
        DB::transaction(function () use ($instance, $user): void {
            $locked = $this->lock($instance);
            $stage = $locked->stage;
            if (! $stage?->needsPick()) {
                throw new WorkflowException('This case is not waiting in a queue.');
            }

            if ($locked->assigned_user_id !== null) {
                if ((int) $locked->assigned_user_id === (int) $user->id) {
                    return;
                }

                throw new WorkflowException('Already picked by '.($locked->assignee?->name ?? 'someone else').'.');
            }

            if (! $this->actors->canActInStage($locked, $user, $stage)) {
                throw new WorkflowException('You are not on the queue for this case.');
            }

            $this->assign($locked, $stage, $user);
            $locked->save();
            $this->record($locked, 'picked', $user, ['from_stage_key' => $stage->key, 'to_stage_key' => $stage->key]);
            $this->involve($locked, $user, 'assigned');
        });
    }

    /**
     * The Operations Manager moves a queued case to another eligible member, or back to the open queue ($to null). A case
     * waiting at a stage nobody picks from (the Operations Manager's own) goes along its "reassign" transition (#343).
     */
    public function reassign(WorkflowInstance $instance, User $by, ?User $to, string $reason): void
    {
        DB::transaction(function () use ($instance, $by, $to, $reason): void {
            $locked = $this->lock($instance);
            $stage = $locked->stage;
            if (! $by->can($this->adapter($locked)->managerPermission())) {
                throw new WorkflowException('Only the Operations Manager can reassign cases.');
            }

            $leavesStage = $locked->isActive() && $stage !== null && ! $stage->needsPick() && $this->resolve($locked, WorkflowTransition::REASSIGN) !== null;
            if (! $leavesStage && (! $locked->isActive() || ! $stage?->needsPick())) {
                throw new WorkflowException('Only a case waiting at a desk can be reassigned.');
            }

            if (trim($reason) === '') {
                throw new WorkflowException('A reason is required to reassign a case.');
            }

            if ($leavesStage) {
                $this->reassignOut($locked, $by, $to, trim($reason));

                return;
            }

            if ($to !== null && ! $this->actors->canTakeReassignment($locked, $to, $stage)) {
                throw new WorkflowException("{$to->name} cannot work cases in \"{$stage->name}\".");
            }

            $from = $locked->assignee;
            if ($to === null) {
                $locked->forceFill(['assigned_user_id' => null, 'assigned_at' => null]);
            } else {
                $this->assign($locked, $stage, $to);
            }
            $locked->save();

            $this->record($locked, 'reassigned', $by, [
                'from_stage_key' => $stage->key,
                'to_stage_key' => $stage->key,
                'reason' => trim($reason),
                'payload' => ['from' => $from?->name ?? 'Open queue', 'from_user_id' => $from?->id, 'to' => $to?->name ?? 'Open queue', 'to_user_id' => $to?->id],
            ]);
            $this->involve($locked, $by, 'acted');
            if ($from !== null) {
                $this->involve($locked, $from, 'reassigned_away');
            }
            if ($to !== null) {
                $this->involve($locked, $to, 'assigned');
            }
        });
    }

    /**
     * Moves a case along its "reassign" transition to the desk queue it leads to, and gives it to the chosen officer (or
     * leaves it in that queue). The transition event carries the reason and who it went to, for the timeline.
     */
    private function reassignOut(WorkflowInstance $instance, User $by, ?User $to, string $reason): void
    {
        $transition = $this->resolve($instance, WorkflowTransition::REASSIGN);
        $target = $transition?->to;
        if ($transition === null || $target === null || ! $target->needsPick()) {
            throw new WorkflowException('Only a case waiting at a desk can be reassigned.');
        }

        $blocked = $this->adapter($instance)->blockedReason($instance->subject);
        if ($blocked !== null) {
            throw new WorkflowException($blocked);
        }

        if (! $this->actors->canPerform($instance, $by, $transition)) {
            throw new WorkflowException('You cannot reassign this case.');
        }

        if ($to !== null && ! $this->actors->canTakeReassignment($instance, $to, $target)) {
            throw new WorkflowException("{$to->name} cannot work cases in \"{$target->name}\".");
        }

        $this->move($instance, $transition, $by, ['reason' => $reason, 'note' => 'Reassigned to '.($to?->name ?? 'the open queue').'.']);

        if ($to === null) {
            $instance->forceFill(['assigned_user_id' => null, 'assigned_at' => null]);
        } else {
            $this->assign($instance, $target, $to);
        }
        $instance->save();

        if ($to !== null) {
            $this->involve($instance, $to, 'assigned');
        }
    }

    /**
     * Appends one audit event with the actor's snapshot, IP address and browser.
     *
     * @param  array{action?: string|null, transition_id?: int|null, from_stage_key?: string|null, to_stage_key?: string|null, reason?: string|null, note?: string|null, step?: string|null, changes?: array<string, mixed>|null, payload?: array<string, mixed>|null}  $data
     */
    public function record(WorkflowInstance $instance, string $event, ?User $user, array $data = []): WorkflowEvent
    {
        $request = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();

        $recorded = WorkflowEvent::query()->create([
            ...array_intersect_key($data, array_flip(['action', 'transition_id', 'from_stage_key', 'to_stage_key', 'reason', 'note', 'step', 'changes', 'payload'])),
            ...ActorSnapshot::of($user),
            'instance_id' => $instance->id,
            'version_id' => $instance->version_id,
            'event' => $event,
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent() === null ? null : mb_substr((string) $request->userAgent(), 0, 255),
            'created_at' => now(),
        ]);

        // Notifications (issue #287) go out once the action's transaction commits.
        WorkflowEventRecorded::dispatch((int) $recorded->id);

        return $recorded;
    }

    /** Adds a user to the case's participants (they keep read access to it and its history). */
    public function involve(WorkflowInstance $instance, User $user, string $reason): void
    {
        WorkflowParticipant::query()->firstOrCreate(
            ['instance_id' => $instance->id, 'user_id' => $user->id],
            ['reason' => $reason, 'first_involved_at' => now()],
        );
    }

    /**
     * Reads a condition field: engine flags ("flags.x", "previous_stage", "last_action") or the subject adapter's.
     */
    public function fieldValue(WorkflowInstance $instance, string $field): mixed
    {
        return match (true) {
            str_starts_with($field, 'flags.') => $instance->flag(substr($field, 6)),
            in_array($field, ['previous_stage', 'last_action'], true) => $instance->flag($field),
            default => $instance->subject === null ? null : $this->adapter($instance)->conditionValue($instance->subject, $instance, $field),
        };
    }

    public function adapter(WorkflowInstance $instance): WorkflowSubjectAdapter
    {
        return $this->subjects->forInstance($instance);
    }

    /**
     * One transition per action out of the current stage: the first by priority whose condition matches.
     *
     * @return Collection<int, WorkflowTransition>
     */
    private function resolvedTransitions(WorkflowInstance $instance): Collection
    {
        return WorkflowTransition::query()
            ->with(['from', 'to'])
            ->where('from_stage_id', $instance->current_stage_id)
            ->orderBy('priority')->orderBy('id')
            ->get()
            ->groupBy('action')
            ->map(fn (Collection $candidates) => $candidates->first(fn (WorkflowTransition $t) => $this->conditions->passes($t->condition, fn (string $field) => $this->fieldValue($instance, $field))))
            ->filter()
            ->values();
    }

    private function resolve(WorkflowInstance $instance, string $action): ?WorkflowTransition
    {
        return $this->resolvedTransitions($instance)->firstWhere('action', $action);
    }

    private function lock(WorkflowInstance $instance): WorkflowInstance
    {
        $locked = WorkflowInstance::query()->lockForUpdate()->findOrFail($instance->id);
        if ($instance->relationLoaded('subject')) {
            $locked->setRelation('subject', $instance->subject);
        }

        return $locked;
    }

    /**
     * @param  array{reason?: string|null, note?: string|null}  $input
     */
    private function move(WorkflowInstance $instance, WorkflowTransition $transition, ?User $user, array $input): void
    {
        if (! $instance->isActive()) {
            throw new WorkflowException('This case is closed.');
        }

        $reason = trim((string) ($input['reason'] ?? ''));
        if ($transition->requires_reason && $reason === '') {
            throw new WorkflowException("A reason is required to {$transition->label}.");
        }

        $this->checkFields($instance, $transition);
        $this->checkObservations($instance, $transition, $user);
        $refusal = $instance->subject === null ? null : $this->adapter($instance)->refusalReason($instance->subject, $instance, $transition);
        if ($refusal !== null) {
            throw new WorkflowException($refusal);
        }

        $from = $instance->stage;
        $to = $transition->to;
        $flags = $instance->flags ?? [];
        if ($from?->needsPick() && $instance->assigned_user_id !== null) {
            $flags['stage_assignees'][$from->key] = $instance->assigned_user_id;
        }
        $flags['previous_stage'] = $from?->key;
        $flags['last_action'] = $transition->action;
        $instance->flags = $flags;

        $this->enter($instance, $to);
        $instance->save();

        $note = trim((string) ($input['note'] ?? ''));
        $this->record($instance, 'transition', $user, [
            'action' => $transition->action,
            'transition_id' => $transition->id,
            'from_stage_key' => $from?->key,
            'to_stage_key' => $to->key,
            'reason' => $reason === '' ? null : $reason,
            'note' => $note === '' ? null : $note,
        ]);
        if ($user !== null) {
            $this->involve($instance, $user, 'acted');
        }

        $adapter = $this->adapter($instance);
        $adapter->onEnterStage($instance->subject, $instance, $to, $user);

        if ($to->isSystem()) {
            $next = $adapter->runSystemStage($instance->subject, $instance, $user);
            if ($next !== null) {
                $follow = $this->resolve($instance->fresh(), $next)
                    ?? throw new WorkflowException("The system answered \"{$next}\" but \"{$to->name}\" has no such action.");
                $fresh = $instance->fresh();
                $fresh->setRelation('subject', $instance->subject);
                $this->move($fresh, $follow, null, []);
            }
        }
    }

    /** Puts the case in a stage: who holds it, which queue, and whether the case has ended. */
    private function enter(WorkflowInstance $instance, WorkflowStage $stage): void
    {
        $instance->forceFill(['current_stage_id' => $stage->id, 'stage_entered_at' => now(), 'queue_key' => null, 'assigned_user_id' => null, 'assigned_at' => null]);
        $instance->setRelation('stage', $stage);

        if ($stage->isTerminal()) {
            $instance->forceFill(['status' => $stage->terminal_outcome ?? 'completed', 'ended_at' => now()]);

            return;
        }

        if ($stage->queue_mode === 'creator') {
            $creator = User::query()->find($instance->flag('creator_id'));
            if ($creator !== null) {
                $this->assign($instance, $stage, $creator);
            }

            return;
        }

        if (! $stage->needsPick()) {
            return;
        }

        $instance->queue_key = match (true) {
            $stage->scope === 'region_desk' => $this->actors->regionQueueOf($this->actors->branchIdOf($instance)),
            $stage->namedQueue() !== null => $stage->namedQueue(),
            default => $stage->key,
        };

        $previous = User::query()->find(($instance->flag('stage_assignees') ?? [])[$stage->key] ?? null);
        if ($previous !== null && $this->actors->canActInStage($instance, $previous, $stage)) {
            $this->assign($instance, $stage, $previous);
        }
    }

    private function assign(WorkflowInstance $instance, WorkflowStage $stage, User $user): void
    {
        $instance->forceFill(['assigned_user_id' => $user->id, 'assigned_at' => now()]);
        $instance->setRelation('assignee', $user);
    }

    private function checkFields(WorkflowInstance $instance, WorkflowTransition $transition): void
    {
        $labels = $instance->subject === null ? [] : $this->adapter($instance)->conditionFields();
        foreach ((array) $transition->requires_fields as $field) {
            $value = $this->fieldValue($instance, (string) $field);
            if ($value === null || $value === '' || $value === []) {
                $label = $labels[$field]['label'] ?? str_replace(['_', '.'], ' ', (string) $field);

                throw new WorkflowException("Set {$label} first.");
            }
        }
    }

    /** Drafts count only for their author: another holder's unsent drafts are invisible to the actor and never reached anyone. */
    private function checkObservations(WorkflowInstance $instance, WorkflowTransition $transition, ?User $user): void
    {
        $sent = WorkflowObservation::query()->where('instance_id', $instance->id)->where('status', '!=', 'draft');

        match ($transition->requires_observations) {
            'has_open' => (clone $sent)->where('status', 'open')->exists()
                ?: throw new WorkflowException('Raise at least one observation first.'),
            'none_open' => (clone $sent)->where('status', 'open')->exists()
                ? throw new WorkflowException('Answer every observation first.') : null,
            'all_closed' => (clone $sent)->where('status', '!=', 'closed')->exists()
                    || ($user !== null && WorkflowObservation::query()->where('instance_id', $instance->id)->where('status', 'draft')->where('raised_by', $user->id)->exists())
                ? throw new WorkflowException('Close every observation first.') : null,
            default => null,
        };
    }

    /** The actor's draft observations go out with whatever action they take. */
    private function publishDrafts(WorkflowInstance $instance, User $user): void
    {
        WorkflowObservation::query()
            ->where('instance_id', $instance->id)
            ->where('raised_by', $user->id)
            ->where('status', 'draft')
            ->update(['status' => 'open', 'sent_at' => now(), 'updated_at' => now()]);
    }
}
