<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Exceptions\AccountOpeningWorkflowException;
use App\Http\Requests\StoreAccountOpeningRequest;
use App\Http\Requests\UpdateAccountOpeningStartDetailsRequest;
use App\Http\Requests\UpdateAccountOpeningStepRequest;
use App\Models\Account;
use App\Models\AccountOpeningRequest;
use App\Models\AccountProduct;
use App\Models\AccountPurpose;
use App\Models\Branch;
use App\Models\BusinessNature;
use App\Models\CardType;
use App\Models\ControllingPersonType;
use App\Models\CounterPartyType;
use App\Models\Country;
use App\Models\CrsEntityClassification;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\CustomerCategory;
use App\Models\CustomerDueDiligence;
use App\Models\DocumentRequirement;
use App\Models\EducationLevel;
use App\Models\Gender;
use App\Models\IdentificationDocumentType;
use App\Models\IncomeSource;
use App\Models\MaritalStatus;
use App\Models\OperatingInstruction;
use App\Models\Profession;
use App\Models\Region;
use App\Models\Relationship;
use App\Models\SpecialCategory;
use App\Models\StatementDeliveryMode;
use App\Models\StatementFrequency;
use App\Models\TransactionMode;
use App\Models\User;
use App\Models\WealthSource;
use App\Models\WorkflowInstance;
use App\Models\ZakatExemptionReason;
use App\Services\AccountOpeningWorkflow;
use App\Services\Workflow\ActorResolver;
use App\Services\Workflow\ObservationService;
use App\Support\AccountOpeningCompleteness;
use App\Support\AccountOpeningFiles;
use App\Support\AccountOpeningForms;
use App\Support\AccountOpeningSteps;
use App\Support\AccountOpeningTurnaround;
use App\Support\BankTime;
use App\Support\PaperForm\PaperFormSchema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\AllowedSort;
use Spatie\QueryBuilder\QueryBuilder;

/**
 * BAJK Account Opening Form (AOF) module.
 *
 * One wizard serves both printed forms:
 *   - BAJK-AOF-Individual/Joint/Sole Proprietor (19-Jan-2026), 15 pages
 *   - BAJK-AOF-Government/Partnership/Company/NGO (28-Jan-2026), 17 pages
 *
 * The form type is stored on the request and drives which reference options and
 * which wizard fields are shown, so there is a single schema and a single UI.
 */
class AccountOpeningController extends Controller implements HasMiddleware
{
    /**
     * Wizard steps in the order the printed form is filled in.
     *
     * @var array<string, string>
     */
    public const STEPS = [
        'cif' => 'Customer Information (CIF)',
        'identification' => 'Identification, Address & Contact',
        'compliance' => 'FATCA / CRS & Tax Residency',
        'account' => 'Account, Products & Services',
        'holders' => 'Applicants & Signatures',
        'cdd' => 'Due Diligence & Documents',
    ];

    public function __construct(private readonly AccountOpeningWorkflow $workflow) {}

    public static function middleware(): array
    {
        return [
            new Middleware('role_or_permission:view account openings', only: ['index', 'show', 'print', 'recordPrint']),
            new Middleware('role_or_permission:make account openings', only: ['create', 'store', 'editStep', 'updateStep', 'submit', 'searchCustomers', 'destroy']),
        ];
    }

    /** Rows-per-page choices on the list. */
    public const PER_PAGE = [10, 25, 50, 100];

    /**
     * "Where is it" tabs on the list, in workflow order: who has the request now, by its workflow stage.
     *
     * @var array<string, array{label: string, stages: list<string>}>
     */
    public const LIST_PLACES = [
        'inputter' => ['label' => 'With inputter', 'stages' => ['maker', 'maker_correction']],
        'checker' => ['label' => 'With branch checker', 'stages' => ['branch_check', 'branch_observation']],
        'desk' => ['label' => 'With Regional Officer', 'stages' => ['desk_review']],
        'compliance' => ['label' => 'With Compliance', 'stages' => ['compliance_review']],
        'manager' => ['label' => 'With Operations Manager', 'stages' => ['manager_confirm']],
        'core_banking' => ['label' => 'Core banking', 'stages' => ['core_banking']],
        'completed' => ['label' => 'Completed', 'stages' => ['completed']],
        'declined' => ['label' => 'Declined', 'stages' => ['declined']],
    ];

    public function index(Request $request): View
    {
        $perPage = in_array((int) $request->query('per_page'), self::PER_PAGE, true) ? (int) $request->query('per_page') : 25;

        $accountOpeningRequests = $this->listQuery($request, $request->user())
            ->with(['workflowInstance.stage', 'lastReturnEvent', 'lastDeclineEvent', 'rejecter:id,name', 'branch', 'paperForm', 'customer.individual', 'customer.organization', 'customer.customerCategory', 'customer.identifications', 'account.product', 'account.holders.customer.identifications'])
            ->paginate($perPage)
            ->withQueryString();

        return view('account-openings.index', [
            'accountOpeningRequests' => $accountOpeningRequests,
            'branches' => $visibleBranches = Branch::query()
                ->when(AccountOpeningRequest::branchIdsVisibleTo($request->user()) !== null, fn ($query) => $query->whereIn('id', AccountOpeningRequest::branchIdsVisibleTo($request->user())))
                ->orderBy('name')
                ->get(),
            'regions' => Region::query()->whereIn('id', $visibleBranches->pluck('region_id')->filter()->unique())->orderBy('name')->get(),
            'stats' => $this->listStats($request),
            'places' => self::LIST_PLACES,
            'quickViews' => $this->quickViews($request->user()),
            'perPage' => $perPage,
        ]);
    }

    /**
     * Filters, sort and branch visibility for the list.
     */
    private function listQuery(Request $request, ?User $user, bool $withSort = true): QueryBuilder
    {
        $query = QueryBuilder::for(AccountOpeningRequest::query()->visibleTo($user), $request)
            ->allowedFilters([
                AllowedFilter::callback('search', function ($query, $value): void {
                    $term = trim((string) (is_array($value) ? implode(' ', $value) : $value));

                    $query->where(function ($inner) use ($term): void {
                        $inner->whereLike('request_number', "%{$term}%")
                            ->orWhereHas('customer', fn ($q) => $q->whereLike('cif_number', "%{$term}%"))
                            ->orWhereHas('customer.individual', fn ($q) => $q->whereLike('full_name', "%{$term}%"))
                            ->orWhereHas('customer.organization', fn ($q) => $q->whereLike('business_name', "%{$term}%"))
                            ->orWhereHas('customer.identifications', fn ($q) => $q->whereLike('document_number', "%{$term}%"))
                            ->orWhereHas('account', fn ($q) => $q->whereLike('account_number', "%{$term}%"))
                            // An old request not yet approved has no customer or account: search what its paper form holds (CNIC, account no.).
                            ->orWhereHas('paperForm', fn ($q) => $q->whereLike('display_name', "%{$term}%")->orWhereLike('data', "%{$term}%"));
                    });
                }),
                AllowedFilter::partial('request_number'),
                AllowedFilter::exact('aof_form_type'),
                AllowedFilter::exact('form_edition'),
                AllowedFilter::exact('status'),
                // Where is it: the request's current workflow stage, grouped by who has it (LIST_PLACES).
                AllowedFilter::callback('where', function ($query, $value): void {
                    $stages = self::LIST_PLACES[(string) $value]['stages'] ?? null;
                    if ($stages !== null) {
                        $query->whereHas('workflowInstance.stage', fn ($stage) => $stage->whereIn('key', $stages));
                    }
                }),
                AllowedFilter::callback('mine', fn ($query) => $query->where('created_by', $user?->id)),
                // Kept for links from the dashboard and analytics.
                AllowedFilter::callback('queue', function ($query, $value): void {
                    match ((string) $value) {
                        'maker' => $query->inStage(['maker', 'maker_correction']),
                        'checker' => $query->inStage(['branch_check', 'branch_observation']),
                        'desk' => $query->inStage(['desk_review', 'compliance_review', 'manager_confirm']),
                        'core_banking' => $query->inStage(['core_banking']),
                        'locked' => $query->whereNotNull('locked_at'),
                        default => null,
                    };
                }),
                // SBP turnaround (#325): running requests past their due date, or due today.
                AllowedFilter::callback('tat', function ($query, $value): void {
                    match ((string) $value) {
                        'overdue' => $query->overdue(),
                        'due_today' => $query->dueToday(),
                        default => null,
                    };
                }),
                AllowedFilter::callback('region_id', fn ($query, $value) => $query->whereIn('branch_id', Branch::query()->where('region_id', $value)->select('id'))),
                AllowedFilter::callback('cbs_status', fn ($query, $value) => $value === 'none' ? $query->whereNull('cbs_status') : $query->where('cbs_status', $value)),
                // "resubmitted" is the rule of the Resubmitted tag (issue #309); any other value: returned at least once.
                AllowedFilter::callback('returned', fn ($query, $value) => $value === 'resubmitted' ? $query->resubmitted() : $query->where('return_count', '>', 0)),
                AllowedFilter::scope('branch_id'),
                AllowedFilter::scope('request_date_from', 'requestDateFrom'),
                AllowedFilter::scope('request_date_to', 'requestDateTo'),
                AllowedFilter::callback('customer', function ($query, $value): void {
                    $query->where(function ($inner) use ($value): void {
                        $inner->whereHas('customer', fn ($q) => $q->whereLike('cif_number', "%{$value}%"))
                            ->orWhereHas('customer.individual', fn ($q) => $q->whereLike('full_name', "%{$value}%"))
                            ->orWhereHas('customer.organization', fn ($q) => $q->whereLike('business_name', "%{$value}%"))
                            ->orWhereHas('customer.identifications', fn ($q) => $q->whereLike('document_number', "%{$value}%"))
                            ->orWhereHas('paperForm', fn ($q) => $q->whereLike('display_name', "%{$value}%"));
                    });
                }),
            ]);

        if ($withSort) {
            // Ties (many requests share a date) follow the chosen direction, so flipping a sort always reorders the list.
            $tieBreakDirection = str_starts_with((string) $request->query('sort', '-request_date'), '-') ? 'desc' : 'asc';

            $query->allowedSorts([
                'request_date', 'request_number', 'status', 'created_at',
                AllowedSort::callback('due_on', fn ($query, bool $descending) => $this->sortByDueDate($query, $descending)),
                AllowedSort::callback('customer', fn ($query, bool $descending) => $this->sortByCustomerName($query, $descending)),
                AllowedSort::callback('account_class', fn ($query, bool $descending) => $this->sortByAccountClass($query, $descending)),
            ])
                ->defaultSort('-request_date')
                ->orderBy('created_at', $tieBreakDirection)
                ->orderBy('id', $tieBreakDirection);
        }

        return $query;
    }

    /**
     * Due date sort: requests whose turnaround clock runs come first, by due date; the rest (drafts, back with the
     * inputter, decided) follow in either direction.
     */
    private function sortByDueDate(Builder $query, bool $descending): void
    {
        $running = AccountOpeningTurnaround::RUNNING_STATUSES;
        $placeholders = implode(', ', array_fill(0, count($running), '?'));

        $query->orderByRaw("case when account_opening_requests.due_on is not null and account_opening_requests.status in ({$placeholders}) then 0 else 1 end", $running)
            ->orderBy('account_opening_requests.due_on', $descending ? 'desc' : 'asc');
    }

    /**
     * Customer sort: by the name the list shows (the individual, the business or the old paper form); requests
     * with no name yet go last in either direction.
     */
    private function sortByCustomerName(Builder $query, bool $descending): void
    {
        $name = 'coalesce(
            (select full_name from customer_individuals where customer_individuals.customer_id = account_opening_requests.customer_id limit 1),
            (select business_name from customer_organizations where customer_organizations.customer_id = account_opening_requests.customer_id limit 1),
            (select display_name from account_opening_paper_forms where account_opening_paper_forms.account_opening_request_id = account_opening_requests.id limit 1)
        )';

        $query->orderByRaw("{$name} is null")
            ->orderByRaw("{$name} ".($descending ? 'desc' : 'asc'));
    }

    /**
     * Account type sort: by the opened account's class (current, saving, term); requests with no account yet go
     * last in either direction.
     */
    private function sortByAccountClass(Builder $query, bool $descending): void
    {
        $accountClass = '(select account_class from accounts where accounts.id = account_opening_requests.account_id)';

        $query->orderByRaw("{$accountClass} is null")
            ->orderByRaw("{$accountClass} ".($descending ? 'desc' : 'asc'));
    }

    /**
     * Headline numbers for the list: the total and how many sit in each "Where is it" tab. They follow the other
     * filters (search, branch, dates ...) but not the tab itself.
     *
     * @return array{total: int, by_place: array<string, int>}
     */
    private function listStats(Request $request): array
    {
        $filters = array_filter((array) $request->input('filter', []), fn ($v) => $v !== null && $v !== '');
        unset($filters['where']);

        $base = $this->listQuery(new Request(['filter' => $filters]), $request->user(), false)->getEloquentBuilder()->reorder();
        $byStage = WorkflowInstance::query()
            ->whereIn('workflow_instances.id', (clone $base)->select('workflow_instance_id'))
            ->join('workflow_stages', 'workflow_stages.id', '=', 'workflow_instances.current_stage_id')
            ->selectRaw('workflow_stages.key as stage_key, COUNT(*) as aggregate')
            ->groupBy('workflow_stages.key')
            ->pluck('aggregate', 'stage_key');

        return [
            'total' => (clone $base)->count(),
            'by_place' => collect(self::LIST_PLACES)->map(fn (array $place) => (int) collect($place['stages'])->sum(fn (string $stage) => $byStage[$stage] ?? 0))->all(),
        ];
    }

    /**
     * One-click views on the list for the work this user does, with how many requests each holds now. A view sets its
     * own filters and drops the others. A super admin gets the bank-wide ones.
     *
     * @return list<array{key: string, label: string, filter: array<string, string>, count: int}>
     */
    private function quickViews(User $user): array
    {
        $views = [];
        $isSuperAdmin = $user->hasRole('super-admin');
        // Direct and role permissions, not the super admin's blanket "yes" (Gate::before), so they get their own set.
        $permissions = $isSuperAdmin ? collect() : $user->getAllPermissions()->pluck('name');
        $has = fn (string $permission): bool => $permissions->contains($permission);

        if ($has('make account openings')) {
            $views['my_drafts'] = ['My drafts', ['where' => 'inputter', 'mine' => '1']];
            $views['to_correct'] = ['Returned, to correct', ['where' => 'inputter', 'returned' => '1']];
        }
        if ($has('check account openings')) {
            $views['to_check'] = ['To check', ['where' => 'checker']];
            $views['resubmitted'] = ['Resubmitted, to check', ['where' => 'checker', 'returned' => 'resubmitted']];
        }
        if ($has('work account opening desk')) {
            $views['to_review'] = ['To review', ['where' => 'desk']];
        }
        if ($has('review account opening compliance')) {
            $views['compliance'] = ['With Compliance', ['where' => 'compliance']];
        }
        if ($has('manage account opening desk')) {
            $views['to_confirm'] = ['To confirm', ['where' => 'manager']];
        }
        if ($isSuperAdmin) {
            $views['resubmitted_all'] = ['Resubmitted', ['returned' => 'resubmitted']];
        }
        // Turnaround is watched by the desk, the Operations Manager and whoever only views the list (head office).
        if ($isSuperAdmin || $views === [] || $has('work account opening desk') || $has('manage account opening desk')) {
            $views['overdue'] = ['Overdue', ['tat' => 'overdue']];
            $views['due_today'] = ['Due today', ['tat' => 'due_today']];
        }
        if ($isSuperAdmin || $has('manage account opening desk')) {
            $views['cbs_failed'] = ['Core banking failed', ['cbs_status' => 'failed']];
        }

        return collect($views)->map(fn (array $view, string $key): array => [
            'key' => $key,
            'label' => $view[0],
            'filter' => $view[1],
            'count' => $this->listQuery(new Request(['filter' => $view[1]]), $user, false)->count(),
        ])->values()->all();
    }

    public function create(Request $request): View|RedirectResponse
    {
        $edition = $request->query('edition') === AccountOpeningRequest::EDITION_OLD ? AccountOpeningRequest::EDITION_OLD : AccountOpeningRequest::EDITION_NEW;

        if (! AccountOpeningForms::isEnabled($edition)) {
            $other = AccountOpeningForms::enabled()[0] ?? null;

            return $other === null
                ? to_route('account-openings.index')->with('error', 'Starting a new account opening is switched off in Settings > Account opening forms.')
                : to_route('account-openings.create', $other === AccountOpeningRequest::EDITION_OLD ? ['edition' => 'old'] : [])
                    ->with('error', 'The '.AccountOpeningForms::nameInSentence($edition).' is switched off. Use the '.AccountOpeningForms::nameInSentence($other).'.');
        }

        return view('account-openings.create', [
            'formEdition' => $edition,
            'branches' => Branch::orderBy('name')
                ->when(AccountOpeningRequest::branchIdsStartableBy(auth()->user()) !== null, fn ($query) => $query->whereIn('id', AccountOpeningRequest::branchIdsStartableBy(auth()->user())))
                ->get(),
            'defaultBranchId' => auth()->user()->branch_id,
            'categories' => CustomerCategory::active()->ordered()->get(),
        ]);
    }

    /**
     * Start a new AOF: creates the request container and its primary CIF record.
     */
    public function store(StoreAccountOpeningRequest $request): RedirectResponse
    {
        if ($request->input('form_edition') === AccountOpeningRequest::EDITION_OLD) {
            return $this->storeOldEdition($request);
        }

        $category = CustomerCategory::findOrFail($request->customer_category_id);
        $branch = Branch::findOrFail($request->branch_id);

        try {
            $accountOpeningRequest = DB::transaction(function () use ($request, $category, $branch): AccountOpeningRequest {
                $customer = Customer::create([
                    'cif_number' => generateUniqueIdWithPrefix($branch->code, 'customers', 'cif_number'),
                    'branch_id' => $branch->id,
                    'cif_date' => $request->request_date,
                    'customer_type' => $category->resolvedCustomerType(),
                    'aof_form_type' => $request->aof_form_type,
                    'customer_category_id' => $category->id,
                    'customer_category_other' => $category->is_other ? $request->customer_category_other : null,
                    'category_code_description' => $request->category_code_description,
                    'economic_sector_code' => $request->aof_form_type === AccountOpeningRequest::FORM_ENTITY ? $request->economic_sector_code : null,
                    'status' => 'draft',
                ]);

                $accountOpeningRequest = AccountOpeningRequest::create([
                    'request_number' => generateUniqueIdWithPrefix($branch->code, 'account_opening_requests', 'request_number'),
                    'aof_form_type' => $request->aof_form_type,
                    'form_edition' => $request->input('form_edition', AccountOpeningRequest::EDITION_NEW),
                    'aof_version' => $request->aof_form_type === AccountOpeningRequest::FORM_ENTITY
                        ? 'BAJK-AOF-Govt-Public-Private-28-Jan-2026'
                        : 'BAJK-AOF-Individual-19-Jan-2026',
                    'branch_id' => $branch->id,
                    'customer_id' => $customer->id,
                    'request_date' => $request->request_date,
                    'status' => 'draft',
                    'created_by' => $request->user()->id,
                ]);
                $this->workflow->start($accountOpeningRequest, $request->user());

                return $accountOpeningRequest;
            });
        } catch (AccountOpeningWorkflowException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        $this->workflow->record($accountOpeningRequest, 'created', $request->user(), note: 'Request started for '.$branch->code.' '.$branch->name.'.');

        return redirect()
            ->route('account-openings.steps.edit', [$accountOpeningRequest, 'cif'])
            ->with('success', "Account opening request {$accountOpeningRequest->request_number} started. CIF: {$accountOpeningRequest->customer->cif_number}");
    }

    /**
     * Start an old (paper form) request. It has no CIF or account of its own: the paper form is all it holds.
     */
    private function storeOldEdition(StoreAccountOpeningRequest $request): RedirectResponse
    {
        $branch = Branch::findOrFail($request->branch_id);

        try {
            $accountOpeningRequest = DB::transaction(function () use ($request, $branch): AccountOpeningRequest {
                $accountOpeningRequest = AccountOpeningRequest::create([
                    'request_number' => generateUniqueIdWithPrefix($branch->code, 'account_opening_requests', 'request_number'),
                    'aof_form_type' => AccountOpeningRequest::FORM_INDIVIDUAL,
                    'form_edition' => AccountOpeningRequest::EDITION_OLD,
                    'aof_version' => 'BAJK-AOF-Old-Paper-Form',
                    'branch_id' => $branch->id,
                    'request_date' => $request->request_date,
                    'status' => 'draft',
                    'created_by' => $request->user()->id,
                ]);
                $accountOpeningRequest->paperForm()->create(['data' => []]);
                $this->workflow->start($accountOpeningRequest, $request->user());

                return $accountOpeningRequest;
            });
        } catch (AccountOpeningWorkflowException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        $this->workflow->record($accountOpeningRequest, 'created', $request->user(), note: 'Old account opening form started for '.$branch->code.' '.$branch->name.'.');

        return redirect()
            ->route('account-openings.paper.edit', $accountOpeningRequest)
            ->with('success', "Old account opening request {$accountOpeningRequest->request_number} started.");
    }

    public function show(AccountOpeningRequest $accountOpeningRequest): View
    {
        $this->authorizeVisibility($accountOpeningRequest);

        if ($accountOpeningRequest->isOldEdition()) {
            return $this->showOldEdition($accountOpeningRequest);
        }

        $accountOpeningRequest->load([
            'branch',
            'customer.customerCategory', 'customer.individual', 'customer.organization',
            'customer.nationalities.country', 'customer.addresses.country', 'customer.contacts',
            'customer.identifications.documentType', 'customer.nextOfKin.relationship',
            'customer.taxResidencies.country', 'customer.fatcaDetail.crsClassification',
            'customer.controllingPersons.controllingPersonType', 'customer.specialCategories',
            'account.product', 'account.currency', 'account.operatingInstruction',
            'account.holders.customer.individual', 'account.holders.specimenSignatures',
            'account.chequeBooks', 'account.debitCards.cardType',
            'account.dueDiligences.incomeSources', 'account.dueDiligences.wealthSources',
            'account.dueDiligences.transactionModes', 'account.dueDiligences.accountPurposes',
            'account.dueDiligences.counterPartyTypes', 'account.ultimateBeneficialOwners.relationship',
            'documents.documentType', 'documents.versions.uploader:id,name',
        ]);

        $accountOpeningRequest->load(['histories.user', 'submitter', 'verifier', 'approver', 'rejecter', 'unlocker', 'creator', 'lastPrinter', 'cbsTransmissions.user']);
        $user = auth()->user();

        return view('account-openings.show', [
            'accountOpeningRequest' => $accountOpeningRequest,
            'progress' => $this->progress($accountOpeningRequest),
            'missingItems' => $accountOpeningRequest->isEditable() ? AccountOpeningCompleteness::missing($accountOpeningRequest) : [],
            'workflow' => $this->workflow,
            'nextStep' => AccountOpeningSteps::next($this->progress($accountOpeningRequest)),
            ...$this->workflowView($accountOpeningRequest, $user),
        ]);
    }

    private function showOldEdition(AccountOpeningRequest $accountOpeningRequest): View
    {
        $accountOpeningRequest->load(['branch', 'paperForm', 'histories.user', 'submitter', 'verifier', 'approver', 'rejecter', 'unlocker', 'creator', 'lastPrinter', 'cbsTransmissions.user', 'customer', 'account.holders.customer.individual', 'account.holders.customer.organization']);
        $user = auth()->user();
        $values = $accountOpeningRequest->paperForm?->values() ?? [];

        return view('account-openings.paper.show', [
            'accountOpeningRequest' => $accountOpeningRequest,
            'values' => $values,
            'missing' => PaperFormSchema::missingRequired($values),
            'workflow' => $this->workflow,
            ...$this->workflowView($accountOpeningRequest, $user),
        ]);
    }

    /**
     * A print-ready copy of the completed form, laid out in the same order as
     * the printed AOF so a branch can file it alongside the paper original.
     * Opening it is not a print: the print is recorded by recordPrint() when the print window is opened (issue #301).
     */
    public function print(AccountOpeningRequest $accountOpeningRequest): View
    {
        $this->authorizeVisibility($accountOpeningRequest);

        if ($accountOpeningRequest->isOldEdition()) {
            return view('account-openings.paper.print', [
                'accountOpeningRequest' => $accountOpeningRequest->load(['branch', 'paperForm']),
                'values' => $accountOpeningRequest->paperForm?->values() ?? [],
            ]);
        }

        $accountOpeningRequest->load([
            'branch',
            'customer.customerCategory', 'customer.economicSector',
            'customer.individual.gender', 'customer.individual.maritalStatus',
            'customer.individual.educationLevel', 'customer.individual.profession',
            'customer.individual.parentageRelationship', 'customer.individual.birthCountry',
            'customer.individual.residenceCountry',
            'customer.organization.businessNature', 'customer.organization.incorporationCountry',
            'customer.nationalities.country', 'customer.addresses.country', 'customer.contacts',
            'customer.identifications.documentType', 'customer.nextOfKin.relationship',
            'customer.nextOfKin.country', 'customer.taxResidencies.country',
            'customer.fatcaDetail.crsClassification', 'customer.fatcaDetail.incorporationCountry',
            'customer.controllingPersons.controllingPersonType', 'customer.specialCategories',
            'customer.zakatExemptionReason',
            'account.product', 'account.currency', 'account.operatingInstruction',
            'account.statementDeliveryMode', 'account.statementFrequency',
            'account.holders.customer.individual', 'account.holders.customer.organization',
            'account.holders.relationship', 'account.holders.specimenSignatures',
            'account.chequeBooks', 'account.debitCards.cardType',
            'account.dueDiligences.incomeSources', 'account.dueDiligences.wealthSources',
            'account.dueDiligences.transactionModes', 'account.dueDiligences.accountPurposes',
            'account.dueDiligences.counterPartyTypes', 'account.dueDiligences.homeRemittanceCountry',
            'account.dueDiligences.fundProviderRelationship',
            'account.ultimateBeneficialOwners.relationship', 'account.ultimateBeneficialOwners.documentType',
            'documents.documentType',
        ]);

        return view('account-openings.print', [
            'accountOpeningRequest' => $accountOpeningRequest,
        ]);
    }

    /**
     * Record that the browser's print window was opened for the print copy, and count it. Browsers do not say whether
     * Print or Cancel was then pressed, so this is the closest record of a print there is (issue #301).
     */
    public function recordPrint(AccountOpeningRequest $accountOpeningRequest): JsonResponse
    {
        $this->authorizeVisibility($accountOpeningRequest);

        $this->workflow->recordPrint($accountOpeningRequest, auth()->user());

        $count = (int) $accountOpeningRequest->print_count;

        return response()->json([
            'print_count' => $count,
            'print_count_label' => $count.' '.Str::plural('time', $count),
        ]);
    }

    public function editStep(AccountOpeningRequest $accountOpeningRequest, string $step): View|RedirectResponse
    {
        $this->authorizeVisibility($accountOpeningRequest);

        if ($accountOpeningRequest->isOldEdition()) {
            return redirect()->route('account-openings.paper.edit', $accountOpeningRequest);
        }

        // "Continue form" from the list: the first step that is not complete yet.
        if ($step === 'next') {
            return redirect()->route('account-openings.steps.edit', [
                $accountOpeningRequest,
                AccountOpeningSteps::next($this->progress($accountOpeningRequest)),
            ]);
        }
        abort_unless(array_key_exists($step, self::STEPS), 404);

        if ($blocked = $this->blockedFromEditing($accountOpeningRequest) ?? $this->blockedOutsideCorrection($accountOpeningRequest, $step) ?? $this->blockedByEarlierStep($accountOpeningRequest, $step)) {
            return $blocked;
        }

        $accountOpeningRequest->load([
            'customer.individual', 'customer.organization', 'customer.nationalities',
            'customer.addresses', 'customer.contacts', 'customer.identifications',
            'customer.nextOfKin', 'customer.taxResidencies', 'customer.fatcaDetail',
            'customer.controllingPersons', 'customer.specialCategories',
            'account.holders', 'account.chequeBooks', 'account.debitCards',
            'account.dueDiligences', 'account.ultimateBeneficialOwners', 'documents',
        ]);

        return view("account-openings.steps.{$step}", [
            'accountOpeningRequest' => $accountOpeningRequest,
            'customer' => $accountOpeningRequest->customer,
            'account' => $accountOpeningRequest->account,
            'step' => $step,
            'progress' => $this->progress($accountOpeningRequest),
            ...$this->referenceOptions($accountOpeningRequest),
        ]);
    }

    public function updateStep(UpdateAccountOpeningStepRequest $request, AccountOpeningRequest $accountOpeningRequest, string $step): RedirectResponse
    {
        $this->authorizeVisibility($accountOpeningRequest);

        if ($accountOpeningRequest->isOldEdition()) {
            return redirect()->route('account-openings.paper.edit', $accountOpeningRequest);
        }
        abort_unless(array_key_exists($step, self::STEPS), 404);

        if ($blocked = $this->blockedFromEditing($accountOpeningRequest) ?? $this->blockedOutsideCorrection($accountOpeningRequest, $step) ?? $this->blockedByEarlierStep($accountOpeningRequest, $step)) {
            return $blocked;
        }

        DB::transaction(function () use ($request, $accountOpeningRequest, $step): void {
            $this->workflow->trackStep($accountOpeningRequest, $step, $request->user(), function () use ($request, $accountOpeningRequest, $step): void {
                match ($step) {
                    'cif' => $this->saveCif($request, $accountOpeningRequest),
                    'identification' => $this->saveIdentification($request, $accountOpeningRequest),
                    'compliance' => $this->saveCompliance($request, $accountOpeningRequest),
                    'account' => $this->saveAccount($request, $accountOpeningRequest),
                    'holders' => $this->saveHolders($request, $accountOpeningRequest),
                    'cdd' => $this->saveDueDiligence($request, $accountOpeningRequest),
                };
            });
        });

        // Ctrl+S: save and stay on the same step.
        if ($request->boolean('save_and_stay')) {
            return redirect()
                ->route('account-openings.steps.edit', [$accountOpeningRequest, $step])
                ->with('success', self::STEPS[$step].' saved.');
        }

        $next = $this->nextStep($step);

        // Step-wise: moving on needs this step to be complete (Save & exit still keeps the draft).
        if ($next !== null && ! $request->boolean('save_and_exit') && AccountOpeningSteps::strict()
            && ! ($this->progress($accountOpeningRequest->fresh())[$step]['complete'] ?? false)) {
            return redirect()
                ->route('account-openings.steps.edit', [$accountOpeningRequest, $step])
                ->with('error', 'Your changes are saved, but “'.self::STEPS[$step].'” is not complete yet. Fill in the required details to continue to the next step.');
        }

        // Saved, but a field marked * (or the Terms, a signature) is still empty: stay here and name it (issue #332).
        $missingHere = Arr::only(AccountOpeningCompleteness::missing($accountOpeningRequest->fresh()), [$step]);
        if ($next !== null && ! $request->boolean('save_and_exit') && AccountOpeningSteps::strict() && $missingHere !== []) {
            return redirect()
                ->route('account-openings.steps.edit', [$accountOpeningRequest, $step])
                ->with('error', 'Your changes are saved, but this step is not complete yet. Still missing: '.implode(', ', $missingHere[$step]).'.');
        }

        if ($request->boolean('save_and_exit') || $next === null) {
            return redirect()
                ->route('account-openings.show', $accountOpeningRequest)
                ->with('success', self::STEPS[$step].' saved successfully.');
        }

        return redirect()
            ->route('account-openings.steps.edit', [$accountOpeningRequest, $next])
            ->with('success', self::STEPS[$step].' saved successfully.');
    }

    /**
     * "Edit start details": the one place to correct the start page answers that step 1 shows read-only (#324).
     * Allowed only while the form can be edited, i.e. a draft or a form returned for correction.
     */
    public function updateStartDetails(UpdateAccountOpeningStartDetailsRequest $request, AccountOpeningRequest $accountOpeningRequest): RedirectResponse
    {
        $this->authorizeVisibility($accountOpeningRequest);

        if ($accountOpeningRequest->isOldEdition()) {
            return redirect()->route('account-openings.paper.edit', $accountOpeningRequest);
        }

        if ($blocked = $this->blockedFromEditing($accountOpeningRequest) ?? $this->blockedOutsideCorrection($accountOpeningRequest, 'cif')) {
            return $blocked;
        }

        DB::transaction(function () use ($request, $accountOpeningRequest): void {
            $this->workflow->trackStep($accountOpeningRequest, 'cif', $request->user(), function () use ($request, $accountOpeningRequest): void {
                $accountOpeningRequest->customer->update([
                    'category_code_description' => $request->validated('category_code_description'),
                    'customer_category_other' => $request->categoryIsOther() ? $request->validated('customer_category_other') : null,
                    'economic_sector_code' => $request->isEntityForm() ? $request->validated('economic_sector_code') : null,
                ]);
            });
        });

        return redirect()
            ->route('account-openings.steps.edit', [$accountOpeningRequest, 'cif'])
            ->with('success', 'Start details updated.');
    }

    public function submit(Request $request, AccountOpeningRequest $accountOpeningRequest): RedirectResponse
    {
        $this->authorizeVisibility($accountOpeningRequest);

        // A resubmission carries the inputter's remarks, required when the workflow says so (issue #329).
        $remarks = $request->validate([
            'remarks' => [$this->workflow->resubmissionNeedsRemarks($accountOpeningRequest) ? 'required' : 'nullable', 'string', 'max:2000'],
        ], ['remarks.required' => 'Write your remarks: what you corrected, for the branch checker.'])['remarks'] ?? null;

        if ($accountOpeningRequest->isOldEdition()) {
            $missing = PaperFormSchema::missingRequired($accountOpeningRequest->paperForm?->values() ?? []);

            if ($missing !== []) {
                return back()->with('error', 'Fill in the mandatory fields before submitting: '.implode(', ', $missing));
            }

            return $this->runWorkflow($accountOpeningRequest, $this->submittedMessage($accountOpeningRequest), function () use ($accountOpeningRequest, $remarks): void {
                $this->workflow->submit($accountOpeningRequest, auth()->user(), $remarks);
            });
        }

        $missing = collect($this->progress($accountOpeningRequest))
            ->reject(fn (array $s): bool => $s['complete'])
            ->keys();

        if ($missing->isNotEmpty()) {
            return back()->with('error', 'Complete every step before submitting: '.$missing->map(fn ($k) => self::STEPS[$k])->implode(', '));
        }

        // Every step was saved, but "Save & Exit" lets an unfinished step through, so check what is in them (issue #332).
        $missingItems = AccountOpeningCompleteness::missing($accountOpeningRequest);

        if ($missingItems !== []) {
            return back()->with('error', 'Not submitted. Still missing: '.AccountOpeningCompleteness::describe($missingItems, self::STEPS));
        }

        return $this->runWorkflow($accountOpeningRequest, $this->submittedMessage($accountOpeningRequest), function () use ($accountOpeningRequest, $remarks): void {
            $this->workflow->submit($accountOpeningRequest, auth()->user(), $remarks);
        });
    }

    /**
     * The success message after a submit. It warns when no other branch checker could take the request.
     */
    private function submittedMessage(AccountOpeningRequest $accountOpeningRequest): string
    {
        $message = 'Submitted to the branch checker. The form is locked until it is sent back to the inputter.';
        $stage = $this->workflow->instance($accountOpeningRequest)?->version?->stage('branch_check');
        $checkers = $stage === null ? 0 : app(ActorResolver::class)->eligibleUsers($stage, (int) $accountOpeningRequest->branch_id)->whereKeyNot(auth()->id())->count();

        if ($checkers === 0) {
            $message .= ' Warning: no other user at this branch is a branch checker. Ask an administrator to give the branch manager the "aof-branch-checker" role, otherwise it will wait for ever.';
        }

        return $message;
    }

    /**
     * What the request page needs to show the workflow: the case, the actions this user can take, and whether they can
     * edit, pick, reassign, set the risk category or reopen.
     *
     * @return array<string, mixed>
     */
    private function workflowView(AccountOpeningRequest $accountOpeningRequest, User $user): array
    {
        $instance = $this->workflow->instance($accountOpeningRequest);
        $stage = $instance?->stage;
        $resolver = app(ActorResolver::class);
        $observationService = app(ObservationService::class);
        $observations = $instance === null ? collect() : $observationService->visibleTo($instance, $user)->load('replies.media');
        $reassignStage = $instance === null ? null : $this->workflow->engine()->reassignStage($instance);

        return [
            'instance' => $instance,
            'observations' => $observations,
            'canRaiseObservation' => $observationService->canRaise($instance, $user),
            'canReplyObservation' => $observationService->canReply($instance, $user),
            'closableObservations' => $observations->filter(fn ($observation) => ! $observation->isDraft() && $observationService->canClose($observation, $user))->modelKeys(),
            'actions' => $this->workflow->availableActions($accountOpeningRequest, $user),
            'canEdit' => $this->workflow->canEdit($accountOpeningRequest, $user),
            'canPick' => $instance !== null && $instance->isActive() && $stage?->needsPick() && $instance->assigned_user_id === null && $resolver->canActInStage($instance, $user, $stage),
            'canReassign' => $reassignStage !== null && $user->can('manage account opening desk'),
            'reassignStage' => $reassignStage,
            'canSetRisk' => $instance !== null && $stage?->key === 'desk_review' && (int) $instance->assigned_user_id === (int) $user->id,
            'canReopen' => $instance?->status === 'declined' && $this->workflow->isSuperAdmin($user),
        ];
    }

    public function destroy(AccountOpeningRequest $accountOpeningRequest): RedirectResponse
    {
        $this->authorizeVisibility($accountOpeningRequest);

        $stage = $this->workflow->reviewStage($accountOpeningRequest);
        if ($accountOpeningRequest->status !== 'draft' || ! in_array($stage, ['maker', null], true) || $accountOpeningRequest->return_count > 0) {
            return redirect()->route('account-openings.show', $accountOpeningRequest)
                ->with('error', 'Only a draft that was never submitted can be deleted. This one is in the workflow and keeps its audit trail.');
        }

        if ($stage !== null && ! $this->workflow->canEdit($accountOpeningRequest, auth()->user())) {
            return redirect()->route('account-openings.show', $accountOpeningRequest)
                ->with('error', 'Only an inputter of this branch can delete this draft.');
        }

        $number = $accountOpeningRequest->request_number;

        DB::transaction(function () use ($accountOpeningRequest): void {
            $account = $accountOpeningRequest->account;
            $customer = $accountOpeningRequest->customer;

            $accountOpeningRequest->delete();

            if ($account && ! AccountOpeningRequest::where('account_id', $account->id)->exists()) {
                $account->delete();
            }

            $customerInUse = $customer
                && (AccountOpeningRequest::where('customer_id', $customer->id)->exists()
                    || $customer->accounts()->whereNull('accounts.deleted_at')->exists());

            if ($customer && ! $customerInUse) {
                $customer->delete();
            }
        });

        return redirect()
            ->route('account-openings.index')
            ->with('success', "Account opening request {$number} deleted.");
    }

    /**
     * Run one maker-checker action and turn a rule violation into a message on the show page.
     */
    private function runWorkflow(AccountOpeningRequest $accountOpeningRequest, string $success, \Closure $action): RedirectResponse
    {
        try {
            $action();
        } catch (AccountOpeningWorkflowException $exception) {
            return redirect()->route('account-openings.show', $accountOpeningRequest)->with('error', $exception->getMessage());
        }

        return redirect()->route('account-openings.show', $accountOpeningRequest)->with('success', $success);
    }

    /**
     * Step-wise rule: a step opens only after the steps before it are complete.
     */
    private function blockedByEarlierStep(AccountOpeningRequest $accountOpeningRequest, string $step): ?RedirectResponse
    {
        $blocker = AccountOpeningSteps::blockedBy($this->progress($accountOpeningRequest), $step);

        if ($blocker === null) {
            return null;
        }

        return redirect()
            ->route('account-openings.steps.edit', [$accountOpeningRequest, $blocker])
            ->with('error', 'Complete “'.self::STEPS[$blocker].'” before opening “'.self::STEPS[$step].'”.');
    }

    /**
     * A locked or submitted request cannot be edited; send the user back to the request with the reason.
     */
    private function blockedFromEditing(AccountOpeningRequest $accountOpeningRequest): ?RedirectResponse
    {
        try {
            $this->workflow->assertEditable($accountOpeningRequest, auth()->user());
        } catch (AccountOpeningWorkflowException $exception) {
            return redirect()->route('account-openings.show', $accountOpeningRequest)->with('error', $exception->getMessage());
        }

        return null;
    }

    /**
     * During an Inputter correction only the steps the open observations are about can be opened or saved (#335).
     */
    private function blockedOutsideCorrection(AccountOpeningRequest $accountOpeningRequest, string $step): ?RedirectResponse
    {
        try {
            $this->workflow->assertStepEditable($accountOpeningRequest, $step);
        } catch (AccountOpeningWorkflowException $exception) {
            return redirect()->route('account-openings.show', $accountOpeningRequest)->with('error', $exception->getMessage());
        }

        return null;
    }

    /* ------------------------------------------------------------------ */
    /* Wizard plumbing */
    /* ------------------------------------------------------------------ */

    private function authorizeVisibility(AccountOpeningRequest $accountOpeningRequest): void
    {
        abort_unless(
            AccountOpeningRequest::visibleTo(auth()->user())->whereKey($accountOpeningRequest->id)->exists(),
            404
        );
    }

    /**
     * Derive wizard progress from the data itself, so no extra state column is
     * needed and the form can be completed in any order.
     *
     * @return array<string, array{label: string, complete: bool}>
     */
    private function progress(AccountOpeningRequest $accountOpeningRequest): array
    {
        $customer = $accountOpeningRequest->customer;
        $account = $accountOpeningRequest->account;

        $completed = [
            'cif' => (bool) ($customer?->individual || $customer?->organization),
            // The entity AOF has no Identification block of its own (identity
            // documents there belong to the authorized signatories), so that
            // step is complete on address and contact alone.
            'identification' => $customer?->needsIndividualProfile()
                ? ((bool) $customer->identifications()->exists() && (bool) $customer->addresses()->exists())
                : (bool) $customer?->addresses()->exists(),
            'compliance' => (bool) $customer?->fatcaDetail,
            'account' => (bool) $account,
            'holders' => (bool) $account?->holders()->exists(),
            'cdd' => (bool) $account?->dueDiligences()->exists(),
        ];

        return collect(self::STEPS)
            ->map(fn (string $label, string $key): array => [
                'label' => $label,
                'complete' => $completed[$key],
            ])
            ->all();
    }

    private function nextStep(string $step): ?string
    {
        $keys = array_keys(self::STEPS);
        $index = array_search($step, $keys, true);

        return $keys[$index + 1] ?? null;
    }

    /**
     * Reference lists for the wizard, already narrowed to the form type in use
     * so an Individual AOF never shows Entity-only options and vice versa.
     *
     * @return array<string, mixed>
     */
    private function referenceOptions(AccountOpeningRequest $accountOpeningRequest): array
    {
        $formType = $accountOpeningRequest->aof_form_type === AccountOpeningRequest::FORM_ENTITY ? 'entity' : 'individual';

        return [
            'formType' => $formType,
            'countries' => Country::active()->ordered()->get(),
            'currencies' => Currency::active()->ordered()->get(),
            'genders' => Gender::active()->ordered()->get(),
            'maritalStatuses' => MaritalStatus::active()->ordered()->get(),
            'educationLevels' => EducationLevel::active()->ordered()->get(),
            'professions' => Profession::active()->ordered()->get(),
            'businessNatures' => BusinessNature::active()->ordered()->get(),
            'specialCategories' => SpecialCategory::active()->ordered()->get(),
            'relationships' => Relationship::active()->ordered()->get(),
            'identificationDocumentTypes' => IdentificationDocumentType::active()->ordered()->get(),
            'zakatExemptionReasons' => ZakatExemptionReason::active()->ordered()->get(),
            'crsClassifications' => CrsEntityClassification::active()->ordered()->get(),
            'controllingPersonTypes' => ControllingPersonType::active()->ordered()->get(),
            'accountProducts' => AccountProduct::active()->availableFor($formType)->ordered()->get(),
            'operatingInstructions' => OperatingInstruction::active()->ordered()->get(),
            'statementDeliveryModes' => StatementDeliveryMode::active()->availableFor($formType)->ordered()->get(),
            'statementFrequencies' => StatementFrequency::active()->availableFor($formType)->ordered()->get(),
            'cardTypes' => CardType::active()->availableFor($formType)->ordered()->get(),
            'incomeSources' => IncomeSource::active()->forForm($formType)->ordered()->get(),
            'wealthSources' => WealthSource::active()->ordered()->get(),
            'transactionModes' => TransactionMode::active()->ordered()->get(),
            'accountPurposes' => AccountPurpose::active()->forForm($formType)->ordered()->get(),
            'counterPartyTypes' => CounterPartyType::active()->ordered()->get(),
            'documentRequirements' => DocumentRequirement::with('documentType')
                ->where('customer_category_id', $accountOpeningRequest->customer?->customer_category_id)
                ->orderBy('sort_order')
                ->get(),
            'holderCustomers' => $this->holderCustomers($accountOpeningRequest),
        ];
    }

    /**
     * The customers already chosen on the Applicants step (saved holders, the request's own CIF and any
     * unsaved selection after a validation error). Everyone else is found by the search box, not listed.
     *
     * @return Collection<string, Customer>
     */
    private function holderCustomers(AccountOpeningRequest $accountOpeningRequest): Collection
    {
        $ids = collect([$accountOpeningRequest->customer_id])
            ->merge($accountOpeningRequest->account?->holders()->pluck('customer_id') ?? [])
            ->merge(collect(old('holders', []))->pluck('customer_id'))
            ->filter()
            ->unique();

        return Customer::with(['individual', 'organization'])->whereIn('id', $ids)->get()->keyBy('id');
    }

    /**
     * Find any customer the user may see by name, CIF number or CNIC / identification number (for the holder box).
     */
    public function searchCustomers(Request $request): JsonResponse
    {
        $term = trim((string) $request->query('q', ''));

        $customers = Customer::visibleTo($request->user())
            ->with(['individual', 'organization'])
            ->when($term !== '', function ($query) use ($term): void {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';

                $query->where(function ($inner) use ($like): void {
                    $inner->whereLike('cif_number', $like)
                        ->orWhereHas('individual', fn ($q) => $q->whereLike('full_name', $like))
                        ->orWhereHas('organization', fn ($q) => $q->whereLike('business_name', $like))
                        ->orWhereHas('identifications', fn ($q) => $q->whereLike('document_number', $like));
                });
            })
            ->orderBy('cif_number')
            ->limit(30)
            ->get();

        return response()->json([
            'results' => $customers->map(fn (Customer $customer): array => [
                'id' => $customer->id,
                'text' => $customer->cif_number.' - '.($customer->displayName() ?? '-'),
            ])->values(),
        ]);
    }

    /* ------------------------------------------------------------------ */
    /* Step 1 -- Customer Information Form (AOF sections #03 to #06) */
    /* ------------------------------------------------------------------ */

    private function saveCif(UpdateAccountOpeningStepRequest $request, AccountOpeningRequest $accountOpeningRequest): void
    {
        // Category Code & Desc., "Others" and Economic Sector Code are start page answers: step 1 shows them
        // read-only and does not save them; "Edit start details" (updateStartDetails) corrects them (#324).
        $customer = $accountOpeningRequest->customer;

        if ($customer->needsIndividualProfile()) {
            // An image chosen now, or one held from a save of this step that failed validation (#330).
            $identityFolder = "account-openings/{$customer->id}/identity";
            $image = fn (string $field): ?string => ($file = $request->file($field))
                ? AccountOpeningFiles::store($file, $identityFolder)
                : AccountOpeningFiles::claimHeld($accountOpeningRequest, $request->input("{$field}_held"), $identityFolder);

            $customer->individual()->updateOrCreate([], $request->safe()->only([
                'title', 'full_name', 'full_name_ur', 'parentage_relationship_id', 'parent_or_spouse_name',
                'mother_maiden_name', 'gender_id', 'marital_status_id', 'marital_status_other',
                'education_level_id', 'education_other', 'date_of_birth', 'birth_country_id', 'birth_city',
                'residence_country_id', 'profession_id', 'profession_other', 'designation', 'ntn',
                'guardian_name', 'guardian_relationship_id',
                'employer_institution_name', 'employer_institution_address',
                'mnp_new_provider', 'witness_name', 'witness_relation', 'witness_cnic',
            ]) + array_filter([
                'is_minor' => $request->boolean('is_minor'),
                'has_availed_mnp' => $request->boolean('has_availed_mnp'),
                'requires_witness' => $request->boolean('requires_witness'),
                'thumb_impression_taken' => $request->boolean('thumb_impression_taken'),
                // Photo Account / shaky signature images (AOF Important Notes c & e).
                'photograph_path' => $image('photograph'),
                'witness_signature_path' => $image('witness_signature'),
            ], fn ($value): bool => $value !== null));

            AccountOpeningFiles::clearHeld($accountOpeningRequest);
        }

        if ($customer->needsOrganizationProfile()) {
            $organisation = $request->safe()->only([
                'business_name', 'business_name_ur', 'other_business_of_proprietor',
                'business_nature_id', 'business_nature_other',
                'business_registration_number', 'issued_date', 'expiry_date',
                'business_commencement_date', 'business_incorporation_date', 'years_in_business',
                'incorporation_country_id', 'sales_tax_registration_number',
                'chamber_membership_number', 'parent_company_name', 'group_companies',
                'main_geographic_area', 'outside_pakistan_country', 'outside_pakistan_province',
                'number_of_employees',
            ]);

            // The business NTN is a separate input so it never clashes with the
            // individual NTN on a Sole Proprietor form, where both blocks show.
            $organisation['ntn'] = $request->input('business_ntn');
            $organisation['tax_exempt_on_cash_withdrawal'] = $request->boolean('tax_exempt_on_cash_withdrawal');
            $organisation['tax_exempt_on_profit'] = $request->boolean('tax_exempt_on_profit');
            $organisation['is_dnfbp'] = $request->boolean('is_dnfbp');

            $customer->organization()->updateOrCreate([], $organisation);
        }

        $this->syncNationalities($customer, $request->input('nationalities', []));
        $this->syncSpecialCategory($customer, $request->input('special_category_id'), $request->input('special_category_value'), $request->input('special_category_other'));
    }

    /**
     * @param  array<int, string>  $countryIds
     */
    private function syncNationalities(Customer $customer, array $countryIds): void
    {
        $customer->nationalities()->delete();

        foreach (array_values(array_filter($countryIds)) as $index => $countryId) {
            $customer->nationalities()->create([
                'country_id' => $countryId,
                'is_primary' => $index === 0,
                'sequence' => $index + 1,
            ]);
        }
    }

    /**
     * An account has at most one special category. Its detail (years abroad for
     * Non-Resident) or its "please specify" text (Others) is kept only when the
     * chosen category asks for it.
     */
    private function syncSpecialCategory(Customer $customer, ?string $categoryId, ?string $value, ?string $otherDescription): void
    {
        $category = filled($categoryId) ? SpecialCategory::find($categoryId) : null;

        if ($category === null) {
            $customer->specialCategories()->sync([]);

            return;
        }

        $customer->specialCategories()->sync([
            $category->id => [
                'extra_value' => $category->requires_extra_value ? $value : null,
                'other_description' => $category->is_other ? $otherDescription : null,
            ],
        ]);
    }

    /* ------------------------------------------------------------------ */
    /* Step 2 -- Identification, addresses, contacts, zakat, next of kin */
    /* ------------------------------------------------------------------ */

    private function saveIdentification(UpdateAccountOpeningStepRequest $request, AccountOpeningRequest $accountOpeningRequest): void
    {
        $customer = $accountOpeningRequest->customer;

        $customer->update([
            'is_zakat_exempt' => $request->boolean('is_zakat_exempt'),
            'zakat_exemption_reason_id' => $request->input('zakat_exemption_reason_id'),
            'zakat_exemption_other' => $request->input('zakat_exemption_other'),
            'cz50_submitted_on' => $request->input('cz50_submitted_on'),
        ]);

        $customer->identifications()->delete();
        foreach ($request->input('identifications', []) as $index => $row) {
            if (blank($row['document_number'] ?? null)) {
                continue;
            }

            $customer->identifications()->create([
                'identification_document_type_id' => $row['identification_document_type_id'],
                'document_number' => $row['document_number'],
                'issue_date' => $row['issue_date'] ?? null,
                'expiry_date' => $row['expiry_date'] ?? null,
                'place_of_issuance' => $row['place_of_issuance'] ?? null,
                'is_primary' => $index === 0,
                'is_expired_accepted' => (bool) ($row['is_expired_accepted'] ?? false),
                'nadra_token_number' => $row['nadra_token_number'] ?? null,
                'verisys_verified' => (bool) ($row['verisys_verified'] ?? false),
                'is_attested' => (bool) ($row['is_attested'] ?? false),
            ]);
        }

        foreach ($request->input('addresses', []) as $type => $row) {
            if (blank($row['city'] ?? null) && blank($row['street_area'] ?? null)) {
                $customer->addresses()->where('address_type', $type)->delete();

                continue;
            }

            $customer->addresses()->updateOrCreate(
                ['address_type' => $type],
                [
                    'house_office_no' => $row['house_office_no'] ?? null,
                    'street_area' => $row['street_area'] ?? null,
                    'tehsil_district' => $row['tehsil_district'] ?? null,
                    'nearest_landmark' => $row['nearest_landmark'] ?? null,
                    'city' => $row['city'] ?? null,
                    'country_id' => $row['country_id'] ?? null,
                    'postal_code' => $row['postal_code'] ?? null,
                    'is_primary' => in_array($type, ['permanent_residential', 'registered_business'], true),
                ]
            );
        }

        // The printed form numbers its telephone boxes (1) and (2), so each contact
        // is stored against its own sequence rather than one row per type.
        foreach ($request->input('contacts', []) as $type => $rows) {
            foreach ($rows as $sequence => $row) {
                $sequence = (int) $sequence;

                if (blank($row['value'] ?? null)) {
                    $customer->contacts()
                        ->where('contact_type', $type)
                        ->where('sequence', $sequence)
                        ->delete();

                    continue;
                }

                $customer->contacts()->updateOrCreate(
                    ['contact_type' => $type, 'sequence' => $sequence],
                    [
                        'country_code' => $row['country_code'] ?? null,
                        'value' => $row['value'],
                        'is_primary' => $sequence === 1,
                        'is_registered_for_mobile_banking' => $type === 'mobile' && $sequence === 1,
                        'is_registered_for_estatement' => $type === 'email_personal_office' && $sequence === 1,
                        'is_contact_center_registered' => $type === 'mobile' && $sequence === 1,
                    ]
                );
            }
        }

        $customer->nextOfKin()->delete();
        foreach ($request->input('next_of_kin', []) as $row) {
            if (blank($row['name'] ?? null)) {
                continue;
            }

            $customer->nextOfKin()->create([
                'name' => $row['name'],
                'relationship_id' => $row['relationship_id'] ?? null,
                'identification_document_type_id' => $row['identification_document_type_id'] ?? null,
                'identification_number' => $row['identification_number'] ?? null,
                'address' => $row['address'] ?? null,
                'tehsil_district' => $row['tehsil_district'] ?? null,
                'nearest_landmark' => $row['nearest_landmark'] ?? null,
                'city' => $row['city'] ?? null,
                'country_id' => $row['country_id'] ?? null,
                'postal_code' => $row['postal_code'] ?? null,
                'telephone' => $row['telephone'] ?? null,
                'email' => $row['email'] ?? null,
            ]);
        }
    }

    /* ------------------------------------------------------------------ */
    /* Step 3 -- FATCA / CRS, tax residency, controlling persons, PEP */
    /* ------------------------------------------------------------------ */

    private function saveCompliance(UpdateAccountOpeningStepRequest $request, AccountOpeningRequest $accountOpeningRequest): void
    {
        $customer = $accountOpeningRequest->customer;

        $customer->update([
            'is_pep' => $request->boolean('is_pep'),
            'pep_form_attached' => $request->boolean('pep_form_attached'),
        ]);

        $customer->fatcaDetail()->updateOrCreate([], [
            'q1_is_us_person' => $request->boolean('q1_is_us_person'),
            'q2_country_of_birth_us' => $request->boolean('q2_country_of_birth_us'),
            'q3_has_us_address_or_phone' => $request->boolean('q3_has_us_address_or_phone'),
            'q4_has_us_mandate_or_links' => $request->boolean('q4_has_us_mandate_or_links'),
            'form_w9_signed' => $request->boolean('form_w9_signed'),
            'form_w8_ben_signed' => $request->boolean('form_w8_ben_signed'),
            'us_nationality_revoked' => $request->boolean('us_nationality_revoked'),
            'entity_incorporated_in_us' => $request->boolean('entity_incorporated_in_us'),
            'incorporation_country_id' => $request->input('incorporation_country_id'),
            'nfe_type' => $request->input('nfe_type'),
            'form_w8_ben_e_signed' => $request->boolean('form_w8_ben_e_signed'),
            'crs_entity_classification_id' => $request->input('crs_entity_classification_id'),
            'giin' => $request->input('giin'),
            'listed_stock_exchange' => $request->input('listed_stock_exchange'),
            'is_tax_resident_other_country' => $request->boolean('is_tax_resident_other_country'),
            'self_certification_date' => $request->input('self_certification_date'),
        ]);

        // The tax residency rows only apply when the customer is tax resident elsewhere;
        // otherwise any previously saved rows are cleared.
        $customer->taxResidencies()->delete();
        $residencies = $request->boolean('is_tax_resident_other_country') ? $request->input('tax_residencies', []) : [];
        foreach ($residencies as $index => $row) {
            if (blank($row['country_id'] ?? null)) {
                continue;
            }

            $customer->taxResidencies()->create([
                'country_id' => $row['country_id'],
                'tin' => $row['tin'] ?? null,
                'no_tin_reason' => $row['no_tin_reason'] ?? null,
                'reason_b_explanation' => $row['reason_b_explanation'] ?? null,
                'sequence' => $index + 1,
            ]);
        }

        $customer->controllingPersons()->delete();
        foreach ($request->input('controlling_persons', []) as $index => $row) {
            if (blank($row['person_name'] ?? null)) {
                continue;
            }

            $customer->controllingPersons()->create([
                'declaration_basis' => $row['declaration_basis'] ?? 'fatca_10_percent',
                'sequence' => $index + 1,
                'person_name' => $row['person_name'],
                'designation' => $row['designation'] ?? null,
                'shareholding_percentage' => $row['shareholding_percentage'] ?? null,
                'controlling_person_type_id' => $row['controlling_person_type_id'] ?? null,
            ]);
        }
    }

    /* ------------------------------------------------------------------ */
    /* Step 4 -- Account, products and services (AOF #16 to #25) */
    /* ------------------------------------------------------------------ */

    private function saveAccount(UpdateAccountOpeningStepRequest $request, AccountOpeningRequest $accountOpeningRequest): void
    {
        $product = AccountProduct::findOrFail($request->input('account_product_id'));
        $currency = Currency::findOrFail($request->input('currency_id'));
        $branch = $accountOpeningRequest->branch;

        $account = $accountOpeningRequest->account;

        $payload = [
            'title_of_account' => $request->input('title_of_account'),
            'branch_id' => $accountOpeningRequest->branch_id,
            'profit_center' => $request->input('profit_center'),
            'opening_date' => $request->input('opening_date'),
            'account_product_id' => $product->id,
            'product_other' => $request->input('product_other'),
            'currency_id' => $currency->id,
            'currency_other' => $request->input('currency_other'),
            'account_class' => $product->product_class,
            'is_foreign_currency' => ! $currency->is_local,
            'operating_instruction_id' => $request->input('operating_instruction_id'),
            'operating_instruction_other' => $request->input('operating_instruction_other'),
            'special_instructions' => $request->input('special_instructions'),
            'sms_alerts_subscribed' => $request->boolean('sms_alerts_subscribed'),
            'digital_channels_opted' => $request->boolean('digital_channels_opted'),
            'digital_channels_biometric_verified' => $request->boolean('digital_channels_biometric_verified'),
            'statement_delivery_mode_id' => $request->input('statement_delivery_mode_id'),
            'statement_frequency_id' => $request->input('statement_frequency_id'),
            'initial_deposit' => $request->input('initial_deposit'),
            'zakat_applicable' => $product->is_zakat_applicable && ! $accountOpeningRequest->customer->is_zakat_exempt,
            'aof_version' => $accountOpeningRequest->aof_version,
        ];

        if ($account) {
            $account->update($payload);
        } else {
            $account = Account::create($payload + [
                'account_number' => generateUniqueIdWithPrefix($branch->code, 'accounts', 'account_number'),
                'iban' => $this->buildIban($branch),
                'status' => 'pending',
            ]);

            $accountOpeningRequest->update(['account_id' => $account->id]);
        }

        // The mailing address points at the customer address flagged as "mailing".
        $mailingAddress = $accountOpeningRequest->customer->addresses()->where('address_type', 'mailing')->first();
        $account->update(['mailing_address_id' => $mailingAddress?->id]);

        $account->chequeBooks()->delete();
        if ($request->boolean('cheque_book_required')) {
            $account->chequeBooks()->create([
                'is_required' => true,
                'quantity_required' => $request->input('cheque_book_quantity'),
                'leaves_count' => $request->input('cheque_book_leaves'),
                'leaves_other' => $request->input('cheque_book_leaves_other'),
                'requested_on' => $request->input('opening_date'),
            ]);
        }

        $account->debitCards()->delete();
        if ($request->filled('card_type_id') && $request->filled('name_on_card')) {
            $account->debitCards()->create([
                'card_type_id' => $request->input('card_type_id'),
                'name_on_card' => $request->input('name_on_card'),
                'requested_on' => $request->input('opening_date'),
            ]);
        }

        $accountOpeningRequest->update([
            'terms_and_conditions_accepted' => $request->boolean('terms_and_conditions_accepted'),
            'indemnity_undertaking_accepted' => $request->boolean('indemnity_undertaking_accepted'),
            'aof_copy_received_by_customer' => $request->boolean('aof_copy_received_by_customer'),
            'shariah_compliant_investment_authorized' => $request->boolean('shariah_compliant_investment_authorized'),
        ]);

        if ($request->boolean('terms_and_conditions_accepted') && $account->terms_accepted_at === null) {
            $account->update(['terms_accepted_at' => now()]);
        }
    }

    private function buildIban(Branch $branch): string
    {
        return Account::nextIban($branch);
    }

    /* ------------------------------------------------------------------ */
    /* Step 5 -- Applicants / signatories and specimen signatures */
    /* ------------------------------------------------------------------ */

    private function saveHolders(UpdateAccountOpeningStepRequest $request, AccountOpeningRequest $accountOpeningRequest): void
    {
        $account = $accountOpeningRequest->account;
        abort_if($account === null, 422, 'Create the account before adding applicants.');

        $keptHolderIds = [];

        foreach ($request->input('holders', []) as $index => $row) {
            if (blank($row['customer_id'] ?? null)) {
                continue;
            }

            $holder = $account->holders()->updateOrCreate(
                [
                    'customer_id' => $row['customer_id'],
                    'holder_role' => $row['holder_role'],
                ],
                [
                    'applicant_number' => $index + 1,
                    'is_signatory' => (bool) ($row['is_signatory'] ?? false),
                    'signing_order' => $row['signing_order'] ?? null,
                    'relationship_id' => $row['relationship_id'] ?? null,
                    'designation' => $row['designation'] ?? null,
                    'is_active' => true,
                ]
            );

            $keptHolderIds[] = $holder->id;

            // Each image: the file chosen now, else one held from a save that failed validation (issue #330).
            $folder = "account-openings/{$account->id}/signatures";
            $image = fn (string $field): ?string => ($file = $request->file("holders.{$index}.{$field}"))
                ? AccountOpeningFiles::store($file, $folder)
                : AccountOpeningFiles::claimHeld($accountOpeningRequest, $row["{$field}_held"] ?? null, $folder);
            $signature = $image('signature_image');
            $thumb = $image('thumb_image');
            $stamp = $image('stamp_image');

            if ($signature || $thumb || $stamp) {
                // A replacement of one image keeps the others from the specimen it supersedes.
                $previous = $holder->specimenSignatures()->where('is_active', true)->latest('effective_from')->first();
                $holder->specimenSignatures()->update(['is_active' => false]);

                $holder->specimenSignatures()->create([
                    'ss_card_number' => $row['ss_card_number'] ?? $previous?->ss_card_number,
                    'specimen_number' => $holder->specimenSignatures()->count() + 1,
                    'specimen_type' => ($signature || $previous?->signature_image_path) ? 'signature' : 'thumb_impression',
                    'signature_image_path' => $signature ?? $previous?->signature_image_path,
                    'thumb_left_image_path' => $thumb ?? $previous?->thumb_left_image_path,
                    'organization_stamp_path' => $stamp ?? $previous?->organization_stamp_path,
                    'is_active' => true,
                    'effective_from' => BankTime::today(),
                ]);
            }
        }

        $account->holders()->whereNotIn('id', $keptHolderIds)->delete();
        AccountOpeningFiles::clearHeld($accountOpeningRequest);
    }

    /* ------------------------------------------------------------------ */
    /* Step 6 -- Customer Due Diligence, UBO and documentation checklist */
    /* ------------------------------------------------------------------ */

    private function saveDueDiligence(UpdateAccountOpeningStepRequest $request, AccountOpeningRequest $accountOpeningRequest): void
    {
        $account = $accountOpeningRequest->account;
        abort_if($account === null, 422, 'Create the account before recording due diligence.');

        $customer = $accountOpeningRequest->customer;

        $cddType = match ($customer->customer_type) {
            Customer::TYPE_INDIVIDUAL => CustomerDueDiligence::TYPE_INDIVIDUAL,
            Customer::TYPE_SOLE_PROPRIETOR => CustomerDueDiligence::TYPE_SOLE_PROPRIETOR,
            default => CustomerDueDiligence::TYPE_BUSINESS,
        };

        /** @var CustomerDueDiligence $dueDiligence */
        $dueDiligence = $account->dueDiligences()->updateOrCreate(
            ['customer_id' => $customer->id, 'cdd_type' => $cddType],
            $request->safe()->only([
                'customer_source', 'referred_by', 'employer_name', 'employer_designation', 'employer_address',
                'fund_provider_employer', 'fund_provider_id_number', 'fund_provider_relationship_id',
                'business_name', 'business_nature_text', 'business_address', 'type_of_channels',
                'type_of_counterparties', 'geographies_involved', 'nature_of_work',
                'home_remittance_country_id', 'home_remittance_relationship',
                'monthly_income', 'monthly_net_income', 'number_of_employees',
                'source_of_income_other', 'source_of_wealth_other', 'purpose_of_account_other',
                'credit_mode_other', 'debit_mode_other', 'counter_party_other',
                'initial_deposit', 'expected_monthly_credit_amount', 'expected_monthly_credit_count',
                'expected_monthly_debit_amount', 'expected_monthly_debit_count',
                'expected_iftt_amount', 'expected_oftt_amount', 'currency_symbol',
            ]) + [
                'physical_verification_conducted' => $request->boolean('physical_verification_conducted'),
                'proscribed_list_cleared' => $request->boolean('proscribed_list_cleared'),
                'is_dnfbp' => $request->boolean('is_dnfbp'),
            ]
        );

        $dueDiligence->incomeSources()->sync($request->input('income_sources', []));
        $dueDiligence->wealthSources()->sync($request->input('wealth_sources', []));
        $dueDiligence->accountPurposes()->sync($request->input('account_purposes', []));
        $dueDiligence->counterPartyTypes()->sync($request->input('counter_party_types', []));

        // Credit and debit use the same option list, so the pivot carries a direction.
        $dueDiligence->transactionModes()->detach();
        foreach (['credit', 'debit'] as $direction) {
            foreach ($request->input("{$direction}_modes", []) as $modeId) {
                $dueDiligence->transactionModes()->attach($modeId, ['direction' => $direction]);
            }
        }

        $account->ultimateBeneficialOwners()->delete();
        foreach ($request->input('ubos', []) as $row) {
            if (blank($row['name'] ?? null)) {
                continue;
            }

            $account->ultimateBeneficialOwners()->create([
                'customer_due_diligence_id' => $dueDiligence->id,
                'name' => $row['name'],
                'relationship_id' => $row['relationship_id'] ?? null,
                'identification_document_type_id' => $row['identification_document_type_id'] ?? null,
                'identification_number' => $row['identification_number'] ?? null,
                'declaration_form_received' => (bool) ($row['declaration_form_received'] ?? false),
            ]);
        }

        /*
        | Drop checklist placeholders that the current customer category no longer
        | requires. Anything already received (a file, or a status other than
        | pending) is captured evidence and is kept.
        */
        $requiredTypeIds = array_keys($request->input('documents', []));

        $accountOpeningRequest->documents()
            ->when($requiredTypeIds !== [], fn ($query) => $query->whereNotIn('document_type_id', $requiredTypeIds))
            ->whereNull('file_path')
            ->where('status', 'pending')
            ->delete();

        foreach ($request->input('documents', []) as $documentTypeId => $row) {
            $file = $request->file("documents.{$documentTypeId}.file");
            $folder = "account-openings/{$accountOpeningRequest->id}/documents";
            // A file chosen now, or one held from a save of this step that failed validation (#330).
            $path = $file
                ? AccountOpeningFiles::store($file, $folder)
                : AccountOpeningFiles::claimHeld($accountOpeningRequest, $row['file_held'] ?? null, $folder);
            $name = $file?->getClientOriginalName() ?? ($path !== null ? ($row['file_held_name'] ?? null) : null);

            $document = $accountOpeningRequest->documents()->updateOrCreate(
                ['document_type_id' => $documentTypeId],
                array_filter([
                    'customer_id' => $customer->id,
                    'account_id' => $account->id,
                    'status' => $row['status'] ?? 'pending',
                    'is_attested' => (bool) ($row['is_attested'] ?? false),
                    'remarks' => $row['remarks'] ?? null,
                    'file_path' => $path,
                    'file_name' => $name,
                ], fn ($value): bool => $value !== null)
            );

            // A replaced file stays on record as an earlier version (issue #342).
            if ($path !== null) {
                $document->versions()->create(['file_path' => $path, 'file_name' => $name, 'uploaded_by' => $request->user()->id, 'uploaded_at' => now()]);
            }
        }

        AccountOpeningFiles::clearHeld($accountOpeningRequest);

        $accountOpeningRequest->update($request->safe()->only([
            'sales_staff_name_1', 'sales_staff_employee_no_1',
            'sales_staff_name_2', 'sales_staff_employee_no_2',
        ]));
    }
}
