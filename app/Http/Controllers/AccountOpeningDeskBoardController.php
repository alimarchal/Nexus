<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Exceptions\AccountOpeningWorkflowException;
use App\Exceptions\WorkflowException;
use App\Models\AccountOpeningRequest;
use App\Models\Branch;
use App\Models\Region;
use App\Models\User;
use App\Models\WorkflowDefinition;
use App\Models\WorkflowInstance;
use App\Models\WorkflowQueueMember;
use App\Models\WorkflowStage;
use App\Services\AccountOpeningWorkflow;
use App\Services\CoreBanking\CoreBankingSettings;
use App\Services\Workflow\ActorResolver;
use App\Support\Workflow\AofStandardRoute;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Operations Manager board: open cases counted per region and stage, each officer's workload, bulk reassignment of desk
 * cases (with a reason), the core banking hand-off of cases waiting at the system stage, and the desk members screen
 * (who serves which region desk and who sits on the Compliance desk).
 */
class AccountOpeningDeskBoardController extends Controller implements HasMiddleware
{
    /** Stages whose cases sit in a desk queue and can be reassigned. */
    private const DESK_STAGES = ['desk_review', 'compliance_review'];

    public function __construct(private readonly AccountOpeningWorkflow $workflow, private readonly ActorResolver $actors) {}

    public static function middleware(): array
    {
        return [
            new Middleware('permission:manage account opening desk'),
            new Middleware('permission:push account openings to core banking', only: ['push']),
        ];
    }

    public function board(Request $request, CoreBankingSettings $settings): View
    {
        $filters = $request->validate([
            'region_id' => ['nullable', 'integer'],
            'stage' => ['nullable', 'string', 'max:60'],
        ]);
        $regions = Region::query()->whereIn('id', Branch::query()->select('region_id'))->orderBy('name')->get(['id', 'name']);
        $stages = $this->workingStages();

        $counts = AccountOpeningRequest::query()
            ->join('workflow_instances as wi', 'wi.id', '=', 'account_opening_requests.workflow_instance_id')
            ->join('workflow_stages as ws', 'ws.id', '=', 'wi.current_stage_id')
            ->join('branches as b', 'b.id', '=', 'account_opening_requests.branch_id')
            ->where('wi.status', WorkflowInstance::STATUS_ACTIVE)
            ->selectRaw('b.region_id as region_id, ws.key as stage_key, count(*) as total')
            ->groupBy('b.region_id', 'ws.key')
            ->get()
            ->mapWithKeys(fn ($row) => [$row->region_id.':'.$row->stage_key => (int) $row->total]);

        $deskStage = $filters['stage'] ?? null;
        $deskCases = AccountOpeningRequest::query()
            ->whereIn('workflow_instance_id', WorkflowInstance::query()
                ->where('status', WorkflowInstance::STATUS_ACTIVE)
                ->whereIn('current_stage_id', WorkflowStage::query()->whereIn('key', $deskStage && in_array($deskStage, self::DESK_STAGES, true) ? [$deskStage] : self::DESK_STAGES)->select('id'))
                ->select('id'))
            ->when($filters['region_id'] ?? null, fn ($q, $v) => $q->whereIn('branch_id', Branch::query()->where('region_id', $v)->select('id')))
            ->with(['branch.region', 'riskCategory', 'account:id,account_number,title_of_account', 'paperForm:id,account_opening_request_id,display_name', 'workflowInstance.stage', 'workflowInstance.assignee:id,name', 'lastReturnEvent', 'rejecter:id,name', 'referrals' => fn ($q) => $q->where('status', 'open')->with(['toUser:id,name', 'toDivision:id,name,short_name'])])
            ->oldest('updated_at')
            ->limit(200)
            ->get();

        $coreBanking = AccountOpeningRequest::query()
            ->whereIn('workflow_instance_id', WorkflowInstance::query()
                ->where('status', WorkflowInstance::STATUS_ACTIVE)
                ->whereIn('current_stage_id', WorkflowStage::query()->where('key', 'core_banking')->select('id'))
                ->select('id'))
            ->with(['branch.region', 'account:id,account_number,title_of_account', 'paperForm:id,account_opening_request_id,display_name'])
            ->oldest('locked_at')
            ->limit(200)
            ->get();

        return view('account-openings.desk-board', [
            'filters' => $filters,
            'regions' => $regions,
            'stages' => $stages,
            'counts' => $counts,
            'unstaffedDesks' => $this->unstaffedDesks($regions, $stages, $counts),
            'workload' => $this->workload($regions),
            'deskCases' => $deskCases,
            'deskMembers' => User::query()->whereIn('id', WorkflowQueueMember::query()->where('is_active', true)->select('user_id'))->where('is_active', 'Yes')->orderBy('name')->get(['id', 'name']),
            'coreBanking' => $coreBanking,
            'systems' => collect(CoreBankingSettings::EDITIONS)->mapWithKeys(fn ($e) => [$e => [
                'label' => $settings->label($e),
                'ready' => $settings->editionEnabled($e) && $settings->endpoint($e) !== null,
                'sandbox' => $settings->usesSandbox($e),
            ]]),
        ]);
    }

    /** Moves the ticked desk cases to one member, or back to the open queue, with a reason. Each is its own event. */
    public function reassign(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:100'],
            'ids.*' => ['string', 'max:64'],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'reason' => ['required', 'string', 'max:2000'],
        ], ['reason.required' => 'Say why the cases are reassigned.', 'ids.required' => 'Tick at least one case.']);

        $to = isset($data['user_id']) ? User::query()->findOrFail($data['user_id']) : null;
        $done = 0;
        $problems = [];
        foreach (AccountOpeningRequest::query()->whereKey($data['ids'])->get() as $accountOpeningRequest) {
            try {
                $instance = $this->workflow->instance($accountOpeningRequest) ?? throw new WorkflowException('It is not in the workflow.');
                $this->workflow->engine()->reassign($instance, $request->user(), $to, $data['reason']);
                $done++;
            } catch (WorkflowException $exception) {
                $problems[] = $accountOpeningRequest->request_number.': '.$exception->getMessage();
            }
        }

        $message = "Reassigned {$done} ".str('case')->plural($done).' to '.($to?->name ?? 'the open queue').'.';

        return back()->with($problems ? 'error' : 'success', $message.($problems ? ' '.implode(' ', array_slice($problems, 0, 5)) : ''));
    }

    /** Sends (or sends again) the ticked cases waiting at the core banking stage, one by one. */
    public function push(Request $request): RedirectResponse
    {
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:50'], 'ids.*' => ['string', 'max:64']], ['ids.required' => 'Tick at least one case.']);

        $result = ['acknowledged' => 0, 'sent' => 0, 'failed' => 0, 'skipped' => 0];
        $problems = [];
        foreach (AccountOpeningRequest::query()->whereKey($data['ids'])->get() as $accountOpeningRequest) {
            try {
                $this->workflow->perform($accountOpeningRequest, $request->user(), 'retry_push');
                $status = (string) $accountOpeningRequest->fresh()->cbs_status;
                $result[array_key_exists($status, $result) ? $status : 'sent']++;
            } catch (AccountOpeningWorkflowException|WorkflowException $exception) {
                $result['skipped']++;
                $problems[] = $accountOpeningRequest->request_number.': '.$exception->getMessage();
            }
        }

        $message = "Accepted {$result['acknowledged']}, awaiting confirmation {$result['sent']}, failed {$result['failed']}, skipped {$result['skipped']}.";

        return back()->with($result['failed'] || $result['skipped'] ? 'error' : 'success', $message.($problems ? ' '.implode(' ', array_slice($problems, 0, 5)) : ''));
    }

    public function members(): View
    {
        $regions = Region::query()->whereIn('id', Branch::query()->select('region_id'))->orderBy('name')->get(['id', 'name']);
        $queues = $regions->mapWithKeys(fn (Region $region) => [WorkflowQueueMember::regionQueue((int) $region->id) => 'Regional Officer · '.$region->name])
            ->put(AofStandardRoute::COMPLIANCE_QUEUE, 'Compliance desk');
        $members = WorkflowQueueMember::query()->whereIn('queue_key', $queues->keys())->with('user:id,name,email,is_active,designation_id', 'user.designation')->get()->groupBy('queue_key');
        $held = WorkflowInstance::query()->where('status', WorkflowInstance::STATUS_ACTIVE)->whereNotNull('assigned_user_id')
            ->selectRaw('assigned_user_id, count(*) as total')->groupBy('assigned_user_id')->pluck('total', 'assigned_user_id');

        return view('account-openings.desk-members', [
            'queues' => $queues,
            'staffed' => $queues->keys()->mapWithKeys(fn (string $queue) => [$queue => $this->actors->queueIsStaffed($queue, $this->permissionOf($queue))]),
            'members' => $members,
            'held' => $held,
            'candidates' => [
                'desk' => $this->holders('work account opening desk'),
                'compliance' => $this->holders('review account opening compliance'),
            ],
        ]);
    }

    public function storeMember(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'queue_key' => ['required', 'string', 'max:60'],
            'user_id' => ['required', 'integer', 'exists:users,id'],
        ]);

        $isCompliance = $data['queue_key'] === AofStandardRoute::COMPLIANCE_QUEUE;
        $regionId = str_starts_with($data['queue_key'], 'desk:region:') ? (int) substr($data['queue_key'], strlen('desk:region:')) : null;
        if (! $isCompliance && ($regionId === null || ! Region::query()->whereKey($regionId)->exists())) {
            return back()->with('error', 'Choose a region desk or the Compliance desk.');
        }

        $user = User::query()->findOrFail($data['user_id']);
        $permission = $isCompliance ? 'review account opening compliance' : 'work account opening desk';
        if ($user->is_active === 'No' || ! $user->can($permission)) {
            return back()->with('error', "{$user->name} cannot sit on this desk: they need the \"{$permission}\" permission (for example the ".($isCompliance ? 'aof-compliance' : 'aof-desk-officer').' role).');
        }

        WorkflowQueueMember::query()->updateOrCreate(['queue_key' => $data['queue_key'], 'user_id' => $user->id], ['is_active' => true]);
        activity()->causedBy($request->user())->performedOn($user)->withProperties(['queue' => $data['queue_key']])->log('desk member added');

        return back()->with('success', "{$user->name} now works this desk.");
    }

    /** Takes a member off the desk for a while (leave), or puts them back. Cases they hold stay with them until reassigned. */
    public function toggleMember(Request $request, WorkflowQueueMember $member): RedirectResponse
    {
        $member->update(['is_active' => ! $member->is_active]);
        activity()->causedBy($request->user())->performedOn($member->user)->withProperties(['queue' => $member->queue_key])->log($member->is_active ? 'desk member resumed' : 'desk member paused');

        $name = $member->user?->name ?? 'The member';
        if ($member->is_active) {
            return back()->with('success', "{$name} is back on this desk.");
        }

        if (! $this->actors->queueIsStaffed($member->queue_key, $this->permissionOf($member->queue_key))) {
            return back()->with('warning', "{$name} is off this desk, and nobody works it now: its new cases wait until someone is added. Reassign the cases they hold from the desk board.");
        }

        return back()->with('success', "{$name} is off this desk. Reassign the cases they hold from the desk board.");
    }

    /**
     * Desks with open cases that nobody can work: every member is off the desk or suspended (#353).
     *
     * @param  Collection<int, Region>  $regions
     * @param  Collection<int, WorkflowStage>  $stages
     * @param  Collection<string, int>  $counts  "region_id:stage_key" => open cases
     * @return list<array{desk: string, open: int}>
     */
    private function unstaffedDesks(Collection $regions, Collection $stages, Collection $counts): array
    {
        $desks = [];
        $deskStage = $stages->firstWhere('key', 'desk_review');
        if ($deskStage?->actor_permission !== null) {
            foreach ($regions as $region) {
                $open = (int) ($counts[$region->id.':desk_review'] ?? 0);
                if ($open > 0 && ! $this->actors->queueIsStaffed(WorkflowQueueMember::regionQueue((int) $region->id), $deskStage->actor_permission)) {
                    $desks[] = ['desk' => "{$deskStage->name} · {$region->name}", 'open' => $open];
                }
            }
        }

        $complianceStage = $stages->firstWhere('key', 'compliance_review');
        $open = (int) $counts->filter(fn (int $total, string $key) => str_ends_with($key, ':compliance_review'))->sum();
        if ($complianceStage?->actor_permission !== null && $open > 0 && ! $this->actors->queueIsStaffed(AofStandardRoute::COMPLIANCE_QUEUE, $complianceStage->actor_permission)) {
            $desks[] = ['desk' => $complianceStage->name, 'open' => $open];
        }

        return $desks;
    }

    private function permissionOf(string $queue): string
    {
        return $queue === AofStandardRoute::COMPLIANCE_QUEUE ? 'review account opening compliance' : 'work account opening desk';
    }

    /**
     * Stages of the published AOF route that hold open cases, in route order.
     *
     * @return Collection<int, WorkflowStage>
     */
    private function workingStages(): Collection
    {
        $versionId = WorkflowDefinition::query()->where('key', AofStandardRoute::KEY)->value('active_version_id');

        return WorkflowStage::query()->where('version_id', $versionId)->whereIn('kind', [WorkflowStage::KIND_START, WorkflowStage::KIND_WORK, WorkflowStage::KIND_SYSTEM])->orderBy('sort')->get();
    }

    /**
     * Every active desk member with their queues, how many cases they hold and since when the oldest.
     *
     * @param  Collection<int, Region>  $regions
     * @return Collection<int, array{user: User, queues: list<string>, held: int, oldest: mixed}>
     */
    private function workload(Collection $regions): Collection
    {
        $regionNames = $regions->pluck('name', 'id');
        $memberships = WorkflowQueueMember::query()->where('is_active', true)->with('user:id,name,is_active')->get()->filter(fn ($m) => $m->user?->is_active !== 'No');
        $held = WorkflowInstance::query()->where('status', WorkflowInstance::STATUS_ACTIVE)->whereNotNull('assigned_user_id')
            ->selectRaw('assigned_user_id, count(*) as total, min(assigned_at) as oldest')->groupBy('assigned_user_id')->get()->keyBy('assigned_user_id');

        return $memberships->groupBy('user_id')->map(function (Collection $rows) use ($regionNames, $held): array {
            $user = $rows->first()->user;

            return [
                'user' => $user,
                'queues' => $rows->map(fn ($row) => $row->queue_key === AofStandardRoute::COMPLIANCE_QUEUE
                    ? 'Compliance'
                    : ($regionNames[(int) substr($row->queue_key, strlen('desk:region:'))] ?? $row->queue_key))->values()->all(),
                'held' => (int) ($held[$user->id]->total ?? 0),
                'oldest' => $held[$user->id]->oldest ?? null,
            ];
        })->sortBy(fn (array $row) => $row['user']->name)->values();
    }

    /**
     * Active users who hold a permission (directly or by role), for the "add a member" lists.
     *
     * @return Collection<int, User>
     */
    private function holders(string $permission): Collection
    {
        return User::query()->where('is_active', 'Yes')
            ->where(fn ($q) => $q->whereHas('permissions', fn ($p) => $p->where('name', $permission))->orWhereHas('roles.permissions', fn ($p) => $p->where('name', $permission)))
            ->orderBy('name')->get(['id', 'name', 'email']);
    }
}
