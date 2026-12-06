<?php

declare(strict_types=1);

namespace App\Services\Workflow;

use App\Exceptions\WorkflowException;
use App\Models\User;
use App\Models\WorkflowInstance;
use App\Models\WorkflowTransition;
use App\Models\WorkflowVersion;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Makes a draft from the published version and publishes it: the old version retires and every running case moves to
 * the new one, stage by stage key, or to the stage chosen for a key the draft no longer has. Each moved case gets a
 * "version_moved" event; its holder keeps it only if they may still act in the new stage.
 */
final class VersionPublisher
{
    public function __construct(
        private readonly WorkflowValidator $validator,
        private readonly ActorResolver $actors,
        private readonly WorkflowEngine $engine,
    ) {}

    /** A draft copy (stages and transitions) of a version, numbered after the last one. One draft at a time. */
    public function draftFrom(WorkflowVersion $published, User $by): WorkflowVersion
    {
        $definition = $published->definition;
        if ($definition->draftVersion() !== null) {
            throw new WorkflowException('A draft of this workflow already exists. Open it, or delete it first.');
        }

        return DB::transaction(function () use ($published, $definition, $by): WorkflowVersion {
            $draft = $definition->versions()->create([
                'number' => (int) $definition->versions()->max('number') + 1,
                'status' => WorkflowVersion::STATUS_DRAFT,
                'created_by' => $by->id,
            ]);

            $ids = [];
            foreach ($published->stages()->get() as $stage) {
                $ids[$stage->id] = $draft->stages()->create(collect($stage->attributesToArray())->except(['id', 'version_id', 'created_at', 'updated_at'])->all())->id;
            }

            foreach ($published->transitions()->get() as $transition) {
                WorkflowTransition::query()->create([
                    ...collect($transition->attributesToArray())->except(['id', 'version_id', 'from_stage_id', 'to_stage_id', 'created_at', 'updated_at'])->all(),
                    'version_id' => $draft->id,
                    'from_stage_id' => $ids[$transition->from_stage_id],
                    'to_stage_id' => $ids[$transition->to_stage_id],
                ]);
            }

            return $draft->fresh();
        });
    }

    /**
     * Stage keys the draft no longer has that running cases sit in, with how many cases are there.
     *
     * @return array<string, int>
     */
    public function removedStagesInUse(WorkflowVersion $draft): array
    {
        $keys = $draft->stages()->pluck('key')->all();

        return $this->running($draft)
            ->map(fn (WorkflowInstance $instance) => $instance->stage?->key)
            ->filter(fn (?string $key) => $key !== null && ! in_array($key, $keys, true))
            ->countBy()
            ->sortKeys()
            ->all();
    }

    /**
     * Publishes the draft and moves every running case to it.
     *
     * @param  array<string, string>  $stageMap  removed stage key => stage key of the draft
     */
    public function publish(WorkflowVersion $draft, User $by, string $note, array $stageMap): void
    {
        if (! $draft->isDraft()) {
            throw new WorkflowException('Only a draft can be published.');
        }
        if (trim($note) === '') {
            throw new WorkflowException('Write a change note: what changed and why.');
        }

        $errors = $this->validator->validate($draft, forPublish: true)['errors'];
        if ($errors !== []) {
            throw new WorkflowException('The draft cannot be published yet: '.implode(' ', $errors));
        }

        DB::transaction(function () use ($draft, $by, $note, $stageMap): void {
            $draft = WorkflowVersion::query()->whereKey($draft->id)->lockForUpdate()->firstOrFail();
            $stages = $draft->stages()->get()->keyBy('key');

            foreach ($this->removedStagesInUse($draft) as $key => $count) {
                $target = $stages->get($stageMap[$key] ?? '');
                if ($target === null || $target->isTerminal() || $target->isSystem()) {
                    $name = $this->running($draft)->first(fn (WorkflowInstance $instance) => $instance->stage?->key === $key)?->stage?->name ?? $key;
                    throw new WorkflowException("Choose where the cases at {$name} go: the new version has no such stage ({$count} running). Pick a stage where people work, not a closing or automatic one.");
                }
            }

            $definition = $draft->definition;
            $definition->versions()->where('status', WorkflowVersion::STATUS_PUBLISHED)->update(['status' => WorkflowVersion::STATUS_RETIRED]);
            $draft->update(['status' => WorkflowVersion::STATUS_PUBLISHED, 'change_note' => trim($note), 'published_by' => $by->id, 'published_at' => now()]);
            $definition->update(['active_version_id' => $draft->id]);

            foreach ($this->running($draft) as $instance) {
                $instance = WorkflowInstance::query()->whereKey($instance->id)->lockForUpdate()->firstOrFail();
                $from = $instance->stage;
                $fromVersion = $instance->version?->number;
                $to = $stages->get($from?->key) ?? $stages->get($stageMap[$from?->key] ?? '');
                if ($to === null) {
                    continue;
                }

                $instance->forceFill(['version_id' => $draft->id, 'current_stage_id' => $to->id])->setRelation('stage', $to)->setRelation('version', $draft);
                $holder = $instance->assignee;
                if ($holder !== null && ! $this->actors->canActInStage($instance, $holder, $to)) {
                    $instance->assigned_user_id = null;
                }
                $instance->save();

                $this->engine->record($instance, 'version_moved', $by, [
                    'from_stage_key' => $from?->key,
                    'to_stage_key' => $to->key,
                    'payload' => ['from_version' => $fromVersion, 'to_version' => $draft->number],
                ]);
            }
        });
    }

    /**
     * Running cases of the draft's workflow that are on an older version.
     *
     * @return Collection<int, WorkflowInstance>
     */
    private function running(WorkflowVersion $draft): Collection
    {
        return WorkflowInstance::query()
            ->where('status', WorkflowInstance::STATUS_ACTIVE)
            ->where('version_id', '!=', $draft->id)
            ->whereIn('version_id', WorkflowVersion::query()->where('definition_id', $draft->definition_id)->select('id'))
            ->with(['stage', 'version', 'assignee'])
            ->orderBy('id')
            ->get();
    }
}
