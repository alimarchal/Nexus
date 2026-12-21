<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\AccountOpeningRequest;
use App\Models\Branch;
use App\Models\Region;
use App\Models\RiskCategory;
use App\Models\WorkflowInstance;
use App\Models\WorkflowStage;
use App\Services\Workflow\WorkflowInbox;
use App\Support\BankTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * Workflow inbox for account openings: the queue (cases waiting for me or my desk), the cases I hold, cases with open
 * observations, and every case I took part in. Filters: form, region, branch, stage, risk category and dates.
 */
class AccountOpeningInboxController extends Controller implements HasMiddleware
{
    public function __construct(private readonly WorkflowInbox $inbox) {}

    public static function middleware(): array
    {
        return [new Middleware('permission:view account openings')];
    }

    public function index(Request $request): View
    {
        $user = $request->user();
        $tab = array_key_exists((string) $request->query('tab'), WorkflowInbox::TABS) ? (string) $request->query('tab') : 'queue';
        $filters = $request->validate([
            'edition' => ['nullable', 'in:new,old'],
            'region_id' => ['nullable', 'integer'],
            'branch_id' => ['nullable', 'integer'],
            'stage' => ['nullable', 'string', 'max:60'],
            'risk_category_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'search' => ['nullable', 'string', 'max:100'],
            'resubmitted' => ['nullable', 'boolean'],
        ]);

        $requests = $this->filtered($this->inbox->tab($tab, $user), $filters)
            ->with([
                'branch.region', 'riskCategory', 'account:id,account_number,title_of_account', 'customer:id,cif_number',
                'paperForm:id,account_opening_request_id,display_name', 'workflowInstance.stage', 'workflowInstance.assignee:id,name', 'lastReturnEvent', 'rejecter:id,name', 'referrals' => fn ($q) => $q->where('status', 'open')->with(['toUser:id,name', 'toDivision:id,name,short_name']),
            ])
            ->latest('updated_at')
            ->paginate(25)
            ->withQueryString();

        $visibleBranchIds = AccountOpeningRequest::branchIdsVisibleTo($user);
        $branches = Branch::query()->when($visibleBranchIds !== null, fn ($q) => $q->whereIn('id', $visibleBranchIds))->orderBy('code')->get(['id', 'code', 'name', 'region_id']);

        return view('account-openings.inbox', [
            'tab' => $tab,
            'tabs' => WorkflowInbox::TABS,
            'counts' => collect(WorkflowInbox::TABS)->map(fn ($label, $key) => $this->filtered($this->inbox->tab($key, $user), $filters)->count()),
            'requests' => $requests,
            'filters' => $filters,
            'branches' => $branches,
            'regions' => Region::query()->whereIn('id', $branches->pluck('region_id')->filter()->unique())->orderBy('name')->get(['id', 'name']),
            'stages' => WorkflowStage::query()->whereIn('kind', [WorkflowStage::KIND_START, WorkflowStage::KIND_WORK, WorkflowStage::KIND_SYSTEM])->orderBy('sort')->get(['key', 'name'])->unique('key'),
            'riskCategories' => RiskCategory::query()->orderBy('level')->get(['id', 'name']),
        ]);
    }

    /**
     * @param  Builder<AccountOpeningRequest>  $query
     * @param  array<string, mixed>  $filters
     * @return Builder<AccountOpeningRequest>
     */
    private function filtered(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['edition'] ?? null, fn ($q, $v) => $q->where('form_edition', $v))
            ->when($filters['branch_id'] ?? null, fn ($q, $v) => $q->where('branch_id', $v))
            ->when($filters['region_id'] ?? null, fn ($q, $v) => $q->whereIn('branch_id', Branch::query()->where('region_id', $v)->select('id')))
            ->when($filters['risk_category_id'] ?? null, fn ($q, $v) => $q->where('risk_category_id', $v))
            ->when($filters['resubmitted'] ?? false, fn ($q) => $q->resubmitted())
            ->when($filters['stage'] ?? null, fn ($q, $v) => $q->whereIn('workflow_instance_id', WorkflowInstance::query()
                ->whereIn('current_stage_id', WorkflowStage::query()->where('key', $v)->select('id'))->select('id')))
            ->when($filters['from'] ?? null, fn ($q, $v) => $q->where('created_at', '>=', BankTime::startOfDay($v)))
            ->when($filters['to'] ?? null, fn ($q, $v) => $q->where('created_at', '<', BankTime::startOfDay($v)->addDay()))
            ->when(trim((string) ($filters['search'] ?? '')), function ($q, $term): void {
                $q->where(fn ($inner) => $inner->whereLike('request_number', "%{$term}%")
                    ->orWhereHas('account', fn ($a) => $a->whereLike('account_number', "%{$term}%")->orWhereLike('title_of_account', "%{$term}%"))
                    ->orWhereHas('customer', fn ($c) => $c->whereLike('cif_number', "%{$term}%"))
                    ->orWhereHas('paperForm', fn ($p) => $p->whereLike('display_name', "%{$term}%")));
            });
    }
}
