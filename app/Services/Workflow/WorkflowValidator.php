<?php

declare(strict_types=1);

namespace App\Services\Workflow;

use App\Models\Branch;
use App\Models\Region;
use App\Models\WorkflowQueueMember;
use App\Models\WorkflowStage;
use App\Models\WorkflowTransition;
use App\Models\WorkflowVersion;
use Illuminate\Support\Collection;
use Spatie\Permission\Models\Permission;

/**
 * Checks a workflow version before it is saved or published: one start, an end for each outcome, every stage reachable
 * and able to finish, a way out of every stage, a catch-all in every conditional group, real permissions, known
 * condition fields and operators, somebody to act in every stage, and maker-checker exclusions at branch stages.
 */
final class WorkflowValidator
{
    /** Condition fields the engine itself offers, on top of the subject adapter's. */
    private const ENGINE_FIELDS = ['previous_stage', 'last_action'];

    /** Actions that sign a case off: at a branch stage they need a maker-checker exclusion. */
    private const APPROVE_ACTIONS = ['approve', 'push_core_banking', 'clear'];

    public function __construct(private readonly SubjectRegistry $subjects, private readonly ActorResolver $actors) {}

    /**
     * "Nobody can act" and "an empty region queue" are warnings on a draft and errors when publishing.
     *
     * @return array{errors: list<string>, warnings: list<string>}
     */
    public function validate(WorkflowVersion $version, bool $forPublish): array
    {
        $stages = $version->stages()->get();
        $transitions = $version->transitions()->get();
        $errors = [];
        $warnings = [];
        $staffing = [];

        $this->checkEnds($stages, $errors);
        $this->checkPaths($stages, $transitions, $errors);
        $this->checkConditions($version, $stages, $transitions, $errors);
        $this->checkActors($stages, $transitions, $errors, $staffing, $warnings);

        return [
            'errors' => array_values(array_unique($forPublish ? [...$errors, ...$staffing] : $errors)),
            'warnings' => array_values(array_unique($forPublish ? $warnings : [...$staffing, ...$warnings])),
        ];
    }

    /**
     * @param  Collection<int, WorkflowStage>  $stages
     * @param  list<string>  $errors
     */
    private function checkEnds(Collection $stages, array &$errors): void
    {
        $starts = $stages->where('kind', WorkflowStage::KIND_START)->count();
        if ($starts !== 1) {
            $errors[] = "There must be exactly one start stage (found {$starts}).";
        }

        foreach (WorkflowStage::OUTCOMES as $outcome) {
            if (! $stages->contains(fn (WorkflowStage $stage) => $stage->isTerminal() && $stage->terminal_outcome === $outcome)) {
                $errors[] = "There must be an end stage with the outcome \"{$outcome}\".";
            }
        }
    }

    /**
     * Every stage can be reached from the start, has a way out, and can reach an end stage.
     *
     * @param  Collection<int, WorkflowStage>  $stages
     * @param  Collection<int, WorkflowTransition>  $transitions
     * @param  list<string>  $errors
     */
    private function checkPaths(Collection $stages, Collection $transitions, array &$errors): void
    {
        $forward = [];
        $backward = [];
        foreach ($transitions as $transition) {
            $forward[$transition->from_stage_id][] = $transition->to_stage_id;
            $backward[$transition->to_stage_id][] = $transition->from_stage_id;
        }

        $start = $stages->firstWhere('kind', WorkflowStage::KIND_START);
        $reached = $start === null ? [] : $this->walk([(int) $start->id], $forward);
        $finishing = $this->walk($stages->filter->isTerminal()->pluck('id')->map(fn ($id) => (int) $id)->all(), $backward);

        foreach ($stages as $stage) {
            if ($stage->isTerminal()) {
                if ($start !== null && ! isset($reached[$stage->id])) {
                    $errors[] = "{$stage->name} cannot be reached from the start stage.";
                }

                continue;
            }

            if (empty($forward[$stage->id])) {
                $errors[] = "{$stage->name} has no way out: add at least one action from it.";
            }
            if ($start !== null && ! isset($reached[$stage->id])) {
                $errors[] = "{$stage->name} cannot be reached from the start stage.";
            }
            if (! isset($finishing[$stage->id])) {
                $errors[] = "{$stage->name} cannot reach an end stage.";
            }
        }
    }

    /**
     * @param  list<int>  $from
     * @param  array<int, list<int>>  $edges
     * @return array<int, true>
     */
    private function walk(array $from, array $edges): array
    {
        $seen = array_fill_keys($from, true);
        $queue = $from;
        while ($queue !== []) {
            foreach ($edges[array_shift($queue)] ?? [] as $next) {
                if (! isset($seen[$next])) {
                    $seen[$next] = true;
                    $queue[] = $next;
                }
            }
        }

        return $seen;
    }

    /**
     * A catch-all in every group of same-action routes with conditions, and only known fields and operators.
     *
     * @param  Collection<int, WorkflowStage>  $stages
     * @param  Collection<int, WorkflowTransition>  $transitions
     * @param  list<string>  $errors
     */
    private function checkConditions(WorkflowVersion $version, Collection $stages, Collection $transitions, array &$errors): void
    {
        $key = $version->definition?->key;
        $fields = $key === null ? [] : array_keys(rescue(fn () => $this->subjects->for($key)->conditionFields(), [], false));
        $names = $stages->pluck('name', 'id');

        foreach ($transitions->groupBy(fn (WorkflowTransition $t) => $t->from_stage_id.'|'.$t->action) as $group) {
            /** @var WorkflowTransition $first */
            $first = $group->first();
            $where = ($names[$first->from_stage_id] ?? '?').': "'.$first->label.'"';

            if ($group->contains(fn (WorkflowTransition $t) => ! empty($t->condition)) && ! $group->contains(fn (WorkflowTransition $t) => empty($t->condition))) {
                $errors[] = "{$where} has conditions on every route; add one without a condition (the catch-all).";
            }

            foreach ($group as $transition) {
                foreach ($this->clauses((array) $transition->condition) as $clause) {
                    $field = (string) ($clause['field'] ?? '');
                    if (! in_array($field, $fields, true) && ! in_array($field, self::ENGINE_FIELDS, true) && ! str_starts_with($field, 'flags.')) {
                        $errors[] = "{$where} uses the condition field \"{$field}\", which this workflow does not offer.";
                    }
                    $op = (string) ($clause['op'] ?? '');
                    if (! array_key_exists($op, ConditionEvaluator::OPERATORS)) {
                        $errors[] = "{$where} uses the operator \"{$op}\", which is not allowed.";
                    }
                }
            }
        }
    }

    /**
     * The leaf clauses of a condition tree.
     *
     * @param  array<string, mixed>  $node
     * @return list<array<string, mixed>>
     */
    private function clauses(array $node): array
    {
        if ($node === []) {
            return [];
        }

        foreach (['all', 'any'] as $group) {
            if (array_key_exists($group, $node)) {
                return array_merge([], ...array_map(fn ($child) => $this->clauses((array) $child), (array) $node[$group]));
            }
        }

        return [$node];
    }

    /**
     * Real permissions, somebody to act in every working stage, a member in every desk queue, and maker-checker
     * exclusions on approvals at branch stages.
     *
     * @param  Collection<int, WorkflowStage>  $stages
     * @param  Collection<int, WorkflowTransition>  $transitions
     * @param  list<string>  $errors
     * @param  list<string>  $staffing
     * @param  list<string>  $warnings
     */
    private function checkActors(Collection $stages, Collection $transitions, array &$errors, array &$staffing, array &$warnings): void
    {
        $permissions = Permission::query()->pluck('name')->all();

        foreach ($stages as $stage) {
            if ($stage->isTerminal() || $stage->isSystem()) {
                continue;
            }

            if ($stage->actor_permission === null || ! in_array($stage->actor_permission, $permissions, true)) {
                $errors[] = $stage->actor_permission === null
                    ? "{$stage->name}: choose the permission a user needs to act here."
                    : "{$stage->name}: the permission \"{$stage->actor_permission}\" does not exist.";

                continue;
            }

            if ($stage->scope === 'region_desk') {
                foreach (Region::query()->whereIn('id', Branch::query()->select('region_id'))->orderBy('name')->get() as $region) {
                    $queue = WorkflowQueueMember::regionQueue((int) $region->id);
                    if (! $this->hasActiveMember($stage, $queue)) {
                        $staffing[] = "{$stage->name}: the desk queue of {$region->name} has no active member.";
                    }
                }
            } elseif ($stage->namedQueue() !== null) {
                if (! $this->hasActiveMember($stage, (string) $stage->namedQueue())) {
                    $staffing[] = "{$stage->name}: the queue \"{$stage->namedQueue()}\" has no active member.";
                }
            } else {
                $users = $this->actors->eligibleUsers(new WorkflowStage([...$stage->getAttributes(), 'scope' => 'all']), null);
                if ($stage->scope === 'own_branch') {
                    $users->whereNotNull('branch_id');
                }
                if (! $users->exists()) {
                    $staffing[] = "{$stage->name}: no active user can act in this stage.";
                }
            }

            if ($stage->scope === 'own_branch' && $stage->kind !== WorkflowStage::KIND_START) {
                foreach ($transitions->where('from_stage_id', $stage->id)->whereIn('action', self::APPROVE_ACTIONS) as $transition) {
                    if (empty($transition->exclude_actors)) {
                        $warnings[] = "{$stage->name}: \"{$transition->label}\" has no maker-checker exclusion; the maker could approve their own case.";
                    }
                }
            }
        }
    }

    private function hasActiveMember(WorkflowStage $stage, string $queue): bool
    {
        return $this->actors->eligibleUsers(new WorkflowStage([...$stage->getAttributes(), 'scope' => 'all']), null)
            ->whereIn('id', WorkflowQueueMember::query()->where('queue_key', $queue)->where('is_active', true)->select('user_id'))
            ->exists();
    }
}
