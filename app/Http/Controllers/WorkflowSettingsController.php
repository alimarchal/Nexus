<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Exceptions\WorkflowException;
use App\Models\WorkflowDefinition;
use App\Models\WorkflowStage;
use App\Models\WorkflowTransition;
use App\Models\WorkflowVersion;
use App\Services\Workflow\ConditionEvaluator;
use App\Services\Workflow\SubjectRegistry;
use App\Services\Workflow\VersionPublisher;
use App\Services\Workflow\WorkflowChart;
use App\Services\Workflow\WorkflowValidator;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Spatie\Permission\Models\Permission;

/**
 * Settings > Workflows. A published version is read-only; changes are made in a draft copy (stages, routes and their
 * conditions), checked by the validator, and published with a change note. Publishing moves every running case to
 * the new version (stages that no longer exist are mapped on the publish form).
 */
class WorkflowSettingsController extends Controller implements HasMiddleware
{
    /** @var array<string, string> */
    public const OBSERVATION_RULES = ['none' => 'No rule', 'has_open' => 'Has open observations', 'none_open' => 'No open observations', 'all_closed' => 'All observations closed'];

    /** @var array<string, string> */
    public const STYLES = ['primary' => 'Primary (green)', 'secondary' => 'Secondary (outline)', 'danger' => 'Danger (red)'];

    public function __construct(
        private readonly VersionPublisher $publisher,
        private readonly WorkflowValidator $validator,
        private readonly SubjectRegistry $subjects,
    ) {}

    public static function middleware(): array
    {
        return [new Middleware('permission:manage account opening workflows')];
    }

    public function index(): View
    {
        return view('settings.workflows.index', [
            'definitions' => WorkflowDefinition::query()->with(['versions' => fn ($q) => $q->orderByDesc('number'), 'versions.publisher:id,name'])->orderBy('name')->get(),
        ]);
    }

    public function show(WorkflowVersion $version, WorkflowChart $chart): View
    {
        $version->load('definition');
        $stages = $version->stages()->orderBy('sort')->orderBy('id')->get();

        return view('settings.workflows.show', [
            'version' => $version,
            'stages' => $stages,
            'transitions' => $version->transitions()->with(['from', 'to'])->get()->sortBy(fn (WorkflowTransition $t) => [$t->from?->sort, $t->action, $t->priority])->values(),
            'chart' => $chart->svg($version),
            'check' => $this->validator->validate($version, forPublish: false),
            'removedInUse' => $version->isDraft() ? $this->publisher->removedStagesInUse($version) : [],
            'permissions' => Permission::query()->orderBy('name')->pluck('name'),
            'fields' => $this->conditionFields($version),
            'operators' => ConditionEvaluator::OPERATORS,
            'actions' => WorkflowTransition::ACTIONS,
            'observationRules' => self::OBSERVATION_RULES,
            'styles' => self::STYLES,
        ]);
    }

    /** Opens a draft copy of the published version (one draft at a time). */
    public function draft(Request $request, WorkflowDefinition $definition): RedirectResponse
    {
        $existing = $definition->draftVersion();
        if ($existing !== null) {
            return redirect()->route('settings.workflows.show', $existing)->with('success', 'The draft is already open.');
        }

        $published = $definition->activeVersion ?? abort(404);

        try {
            $draft = $this->publisher->draftFrom($published, $request->user());
        } catch (WorkflowException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()->route('settings.workflows.show', $draft)->with('success', "Draft version {$draft->number} opened. The published version keeps running until you publish.");
    }

    public function destroyDraft(WorkflowVersion $version): RedirectResponse
    {
        if (! $version->isDraft()) {
            return back()->with('error', 'Only a draft can be deleted. Published and retired versions are kept for the record.');
        }

        DB::transaction(function () use ($version): void {
            $version->transitions()->delete();
            $version->stages()->delete();
            $version->delete();
        });

        return redirect()->route('settings.workflows.index')->with('success', 'Draft deleted.');
    }

    public function storeStage(Request $request, WorkflowVersion $version): RedirectResponse
    {
        return $this->onDraft($version, function () use ($request, $version): string {
            $version->stages()->create($this->stageData($request, $version));

            return 'Stage added.';
        });
    }

    public function updateStage(Request $request, WorkflowVersion $version, WorkflowStage $stage): RedirectResponse
    {
        abort_unless((int) $stage->version_id === (int) $version->id, 404);

        return $this->onDraft($version, function () use ($request, $version, $stage): string {
            $stage->update($this->stageData($request, $version, $stage));

            return 'Stage saved.';
        });
    }

    public function destroyStage(WorkflowVersion $version, WorkflowStage $stage): RedirectResponse
    {
        abort_unless((int) $stage->version_id === (int) $version->id, 404);

        return $this->onDraft($version, function () use ($version, $stage): string {
            $routes = $version->transitions()->where(fn ($q) => $q->where('from_stage_id', $stage->id)->orWhere('to_stage_id', $stage->id))->count();
            $stage->delete();

            return "Stage {$stage->name} deleted".($routes ? " with its {$routes} ".str('route')->plural($routes) : '').'.';
        });
    }

    public function storeTransition(Request $request, WorkflowVersion $version): RedirectResponse
    {
        return $this->onDraft($version, function () use ($request, $version): string {
            WorkflowTransition::query()->create(['version_id' => $version->id, ...$this->transitionData($request, $version)]);

            return 'Route added.';
        });
    }

    public function updateTransition(Request $request, WorkflowVersion $version, WorkflowTransition $transition): RedirectResponse
    {
        abort_unless((int) $transition->version_id === (int) $version->id, 404);

        return $this->onDraft($version, function () use ($request, $version, $transition): string {
            $transition->update($this->transitionData($request, $version));

            return 'Route saved.';
        });
    }

    public function destroyTransition(WorkflowVersion $version, WorkflowTransition $transition): RedirectResponse
    {
        abort_unless((int) $transition->version_id === (int) $version->id, 404);

        return $this->onDraft($version, function () use ($transition): string {
            $transition->delete();

            return 'Route deleted.';
        });
    }

    /** Runs the publish checks on the draft and lists what they find. */
    public function check(WorkflowVersion $version): RedirectResponse
    {
        $result = $this->validator->validate($version, forPublish: true);

        return back()
            ->with($result['errors'] === [] ? 'success' : 'error', $result['errors'] === [] ? 'No problems found: the draft can be published.' : count($result['errors']).' '.str('problem')->plural(count($result['errors'])).' must be fixed before publishing.')
            ->with('workflow_check', $result);
    }

    public function publish(Request $request, WorkflowVersion $version): RedirectResponse
    {
        $data = $request->validate([
            'note' => ['nullable', 'string', 'max:2000'],
            'stage_map' => ['nullable', 'array'],
            'stage_map.*' => ['nullable', 'string', 'max:60'],
        ]);

        try {
            $this->publisher->publish($version, $request->user(), (string) ($data['note'] ?? ''), array_filter($data['stage_map'] ?? []));
        } catch (WorkflowException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()->route('settings.workflows.show', $version)->with('success', "Version {$version->number} published. Running cases moved to it; new cases start on it.");
    }

    private function onDraft(WorkflowVersion $version, Closure $change): RedirectResponse
    {
        if (! $version->isDraft()) {
            return back()->with('error', 'A published or retired version cannot be changed. Open a draft to make changes.');
        }

        return back()->with('success', $change());
    }

    /**
     * @return array<string, mixed>
     */
    private function stageData(Request $request, WorkflowVersion $version, ?WorkflowStage $stage = null): array
    {
        $data = $request->validate([
            'key' => ['required', 'string', 'regex:/^[a-z][a-z0-9_]{1,59}$/', Rule::unique('workflow_stages', 'key')->where('version_id', $version->id)->ignore($stage?->id)],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'kind' => ['required', Rule::in(WorkflowStage::KINDS)],
            'actor_permission' => ['nullable', 'string', Rule::exists('permissions', 'name')],
            'scope' => ['required', 'string', 'max:60', 'regex:/^(own_branch|region_desk|all|system|queue:[a-z0-9:_-]{2,50})$/'],
            'queue_mode' => ['required', Rule::in(WorkflowStage::QUEUE_MODES)],
            'form_editable' => ['nullable', 'boolean'],
            'terminal_outcome' => ['nullable', 'required_if:kind,terminal', Rule::in(WorkflowStage::OUTCOMES)],
            'sort' => ['required', 'integer', 'min:0', 'max:1000'],
        ], [
            'key.regex' => 'The key is lower case letters, digits and underscores, starting with a letter (e.g. audit_review).',
            'key.unique' => 'This version already has a stage with that key.',
            'scope.regex' => 'Choose a scope: own_branch, region_desk, all, system or queue:<name>.',
        ]);

        $terminal = $data['kind'] === WorkflowStage::KIND_TERMINAL;

        return [
            ...$data,
            'form_editable' => (bool) ($data['form_editable'] ?? false),
            'terminal_outcome' => $terminal ? $data['terminal_outcome'] : null,
            'actor_permission' => $terminal || $data['kind'] === WorkflowStage::KIND_SYSTEM ? null : ($data['actor_permission'] ?? null),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function transitionData(Request $request, WorkflowVersion $version): array
    {
        $inVersion = Rule::exists('workflow_stages', 'id')->where('version_id', $version->id);
        $fields = $this->conditionFields($version);
        $data = $request->validate([
            'from_stage_id' => ['required', 'integer', $inVersion],
            'to_stage_id' => ['required', 'integer', $inVersion],
            'action' => ['required', Rule::in(array_keys(WorkflowTransition::ACTIONS))],
            'label' => ['required', 'string', 'max:120'],
            'requires_reason' => ['nullable', 'boolean'],
            'requires_observations' => ['required', Rule::in(array_keys(self::OBSERVATION_RULES))],
            'requires_fields' => ['nullable', 'string', 'max:500'],
            'condition' => ['nullable', 'string', 'max:5000', function (string $attribute, mixed $value, Closure $fail) use ($fields): void {
                $problem = $this->conditionProblem($value, array_keys($fields));
                if ($problem !== null) {
                    $fail($problem);
                }
            }],
            'priority' => ['required', 'integer', 'min:0', 'max:1000'],
            'exclude_actors' => ['nullable', 'string', 'max:500', 'regex:/^\s*([a-z][a-z0-9_]*(:[a-z_]+)?\s*(,\s*|$))*$/'],
            'style' => ['required', Rule::in(array_keys(self::STYLES))],
        ], ['exclude_actors.regex' => 'Write the excluded stages or steps as stage_key or stage_key:action, separated by commas (e.g. maker, desk_review:approve).']);

        $list = fn (?string $value): ?array => ($items = array_values(array_filter(array_map('trim', explode(',', (string) $value))))) === [] ? null : $items;
        $requiredFields = $list($data['requires_fields'] ?? null);
        foreach ($requiredFields ?? [] as $field) {
            if (! array_key_exists($field, $fields)) {
                throw ValidationException::withMessages(['requires_fields' => "\"{$field}\" is not a field of this workflow."]);
            }
        }
        $condition = trim((string) ($data['condition'] ?? ''));

        return [
            ...$data,
            'requires_reason' => (bool) ($data['requires_reason'] ?? false),
            'requires_fields' => $requiredFields,
            'condition' => $condition === '' ? null : json_decode($condition, true),
            'exclude_actors' => $list($data['exclude_actors'] ?? null),
        ];
    }

    /**
     * Why a condition is not valid, or null: a tree of all/any groups and {field, op, value} clauses on offered fields.
     *
     * @param  list<string>  $fields
     */
    private function conditionProblem(mixed $value, array $fields): ?string
    {
        $text = trim((string) $value);
        if ($text === '') {
            return null;
        }

        $tree = json_decode($text, true);
        if (! is_array($tree)) {
            return 'The condition could not be read. Build it again with the rows.';
        }

        $check = function (array $node) use (&$check, $fields): ?string {
            foreach (['all', 'any'] as $group) {
                if (array_key_exists($group, $node)) {
                    if (! is_array($node[$group]) || $node[$group] === []) {
                        return 'A condition group needs at least one row.';
                    }
                    foreach ($node[$group] as $child) {
                        if (! is_array($child) || ($problem = $check($child)) !== null) {
                            return $problem ?? 'The condition could not be read.';
                        }
                    }

                    return null;
                }
            }

            $field = (string) ($node['field'] ?? '');
            if (! in_array($field, $fields, true) && ! str_starts_with($field, 'flags.')) {
                return "The condition field \"{$field}\" is not offered by this workflow.";
            }
            if (! array_key_exists((string) ($node['op'] ?? ''), ConditionEvaluator::OPERATORS)) {
                return 'Choose an operator for "'.$field.'".';
            }

            return null;
        };

        return $check($tree);
    }

    /**
     * The fields a condition may use: the subject's, plus the engine's own.
     *
     * @return array<string, array<string, mixed>>
     */
    private function conditionFields(WorkflowVersion $version): array
    {
        $key = $version->definition?->key;
        $fields = $key === null ? [] : rescue(fn () => $this->subjects->for($key)->conditionFields(), [], false);

        return $fields + [
            'previous_stage' => ['label' => 'Stage the case came from', 'type' => 'stage'],
            'last_action' => ['label' => 'Last action', 'type' => 'text'],
        ];
    }
}
