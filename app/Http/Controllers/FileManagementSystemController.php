<?php

namespace App\Http\Controllers;

use App\Exceptions\FileManagementWorkflowException;
use App\Http\Requests\DecideFileManagementTransferRequest;
use App\Http\Requests\StoreBoxRequest;
use App\Http\Requests\StoreFileArchivingRequest;
use App\Http\Requests\StoreFileManagementSystemRequest;
use App\Http\Requests\StoreFileManagementTransferRequest;
use App\Http\Requests\UpdateFileManagementSystemRequest;
use App\Models\Box;
use App\Models\Branch;
use App\Models\Division;
use App\Models\FileCategory;
use App\Models\FileManagementSystem;
use App\Models\FileManagementTransfer;
use App\Models\HeadOffice;
use App\Models\Region;
use App\Models\User;
use App\Services\FileManagementExportService;
use App\Services\FileManagementSystemPathGenerator;
use App\Services\FileManagementWorkflow;
use App\Support\Database\Sql;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

class FileManagementSystemController extends Controller implements HasMiddleware
{
    public function __construct(private readonly FileManagementWorkflow $workflow) {}

    public static function middleware(): array
    {
        return [
            new Middleware('role_or_permission:view file management systems', only: ['index', 'show']),
            new Middleware('role_or_permission:export file management systems', only: ['exportCsv', 'exportZip']),
            new Middleware('role_or_permission:create file management systems', only: ['create', 'store']),
            new Middleware('role_or_permission:edit file management systems', only: ['edit', 'update']),
            new Middleware('role_or_permission:transfer file management systems', only: ['transfer', 'storeTransfer']),
            new Middleware('role_or_permission:approve file management transfers', only: ['decideTransfer']),
            new Middleware('role_or_permission:delete file management systems', only: ['destroy']),
            new Middleware('role_or_permission:submit file management systems', only: ['submit']),
            new Middleware('role_or_permission:approve file management systems', only: ['approve', 'reject']),
            new Middleware('role_or_permission:unlock file management systems', only: ['unlock']),
            new Middleware('role_or_permission:view file management systems', only: ['page']),
            new Middleware('role_or_permission:archive file management systems', only: ['archiveForm', 'storeArchive', 'removeFromBox']),
            new Middleware('role_or_permission:create boxes', only: ['createBox', 'storeBox']),
            new Middleware('role_or_permission:manage boxes', only: ['boxesList']),
        ];
    }

    /** Rows-per-page choices on the list. */
    public const PER_PAGE = [10, 25, 50, 100, 300];

    /**
     * File list: /workspace/file-management-systems -- same layout as the AKSIC
     * case list (KPI cards, status tabs, filters with chips, sortable table).
     * Only the user's own office's files are listed (visibleTo).
     */
    public function index(Request $request)
    {
        $user = $request->user();
        $perPage = in_array((int) $request->query('per_page'), self::PER_PAGE, true) ? (int) $request->query('per_page') : 25;

        $fileManagementSystems = $this->listQuery($request)
            ->with(['fileCategory:id,category_name', 'fileable', 'box:id,box_number,location', 'currentCustodian:id,name'])
            ->withCount(['media as pages_count', 'transfers as pending_transfers_count' => fn ($q) => $q->where('status', 'pending')])
            ->paginate($perPage)
            ->withQueryString();

        $request->session()->put('fms.list_url', $request->fullUrl());

        return view('file-management-systems.index', [
            'fileManagementSystems' => $fileManagementSystems,
            'stats' => $this->listStats($request),
            'perPage' => $perPage,
            'officeLabel' => FileManagementSystem::officeLabelFor($user),
            ...$this->formOptions(),
        ]);
    }

    /**
     * The list query (office scope, filters, sort) shared by the screen and
     * the exports, so an export always contains exactly what the list shows.
     */
    private function listQuery(Request $request): QueryBuilder
    {
        return QueryBuilder::for($this->listBaseQuery($request), $request)
            ->allowedFilters($this->listFilters())
            ->allowedSorts(['document_date', 'created_at', 'digital_id', 'file_no', 'title'])
            ->defaultSort('-document_date')
            ->orderByDesc('created_at');
    }

    /**
     * Filtered list (or the ticked rows) as a CSV for Excel.
     */
    public function exportCsv(Request $request, FileManagementExportService $export)
    {
        $query = $this->exportQuery($request);
        $this->logExport($request, 'csv', (clone $query)->count());

        return $export->csv($query, 'file-management-'.now()->format('Ymd-His').'.csv');
    }

    /**
     * Filtered list (or the ticked rows) as a ZIP: one folder per file with
     * all its scanned pages and documents, plus 00-index.csv.
     */
    public function exportZip(Request $request, FileManagementExportService $export)
    {
        abort_unless(class_exists(\ZipArchive::class), 500, 'The PHP zip extension is not installed on the server.');

        $query = $this->exportQuery($request);
        $size = $export->measure($query);
        $back = session('fms.list_url', route('file-management-systems.index'));

        if ($size['files'] === 0) {
            return redirect($back)->with('error', 'Nothing to download: no files match.');
        }
        if ($size['files'] > FileManagementExportService::MAX_ZIP_FILES || $size['bytes'] > FileManagementExportService::MAX_ZIP_BYTES) {
            return redirect($back)->with('error', sprintf(
                'Too much for one ZIP: %s files, %s of pages (limit %s files / %s). Narrow the filter or tick fewer rows.',
                number_format($size['files']), FileManagementExportService::humanBytes($size['bytes']),
                number_format(FileManagementExportService::MAX_ZIP_FILES), FileManagementExportService::humanBytes(FileManagementExportService::MAX_ZIP_BYTES)
            ));
        }

        @set_time_limit(300);
        $label = Str::slug(FileManagementSystem::officeLabelFor($request->user()), '_') ?: 'files';
        $zip = $export->zip($query, $label);
        $this->logExport($request, 'zip', $zip['files'], ['pages' => $zip['pages'], 'missing' => $zip['missing']]);

        return response()->download($zip['path'], $zip['name'], ['Content-Type' => 'application/zip'])->deleteFileAfterSend();
    }

    /**
     * List query plus, when rows were ticked, only those rows (still limited
     * to the user's office by visibleTo).
     */
    private function exportQuery(Request $request): Builder
    {
        $ids = array_values(array_filter((array) $request->input('ids', []), fn ($id) => is_string($id) && Str::isUuid($id)));

        return $this->listQuery($request)
            ->when($ids !== [], fn ($q) => $q->whereIn('file_management_systems.id', $ids))
            ->getEloquentBuilder();
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function logExport(Request $request, string $format, int $count, array $extra = []): void
    {
        activity('file-management')
            ->causedBy($request->user())
            ->event('exported')
            ->withProperties(['format' => $format, 'files' => $count, 'filters' => (array) $request->input('filter', []), 'selected' => count((array) $request->input('ids', []))] + $extra)
            ->log('File list exported as '.strtoupper($format));
    }

    /**
     * @return array<int, AllowedFilter>
     */
    private function listFilters(): array
    {
        return [
            AllowedFilter::exact('file_category_id'),
            AllowedFilter::exact('approval', 'status'),
            AllowedFilter::partial('digital_id'),
            AllowedFilter::partial('file_no'),
            AllowedFilter::partial('title'),
            AllowedFilter::scope('branch_id'),
            AllowedFilter::scope('region_id'),
            AllowedFilter::scope('division_id'),
            AllowedFilter::scope('document_date_from', 'documentDateFrom'),
            AllowedFilter::scope('document_date_to', 'documentDateTo'),
            AllowedFilter::scope('box_number'),
            // One search box: digital id / file no from the start, title anywhere.
            AllowedFilter::callback('search', function ($query, $value): void {
                $value = trim((string) $value);
                if ($value === '') {
                    return;
                }
                $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
                $query->where(fn ($q) => $q
                    ->whereLike('digital_id', $escaped.'%')
                    ->orWhereLike('file_no', $escaped.'%')
                    ->orWhereLike('title', '%'.$escaped.'%'));
            }),
            // Files with a pending transfer to the user's office (the "Incoming transfers" card).
            AllowedFilter::callback('incoming_transfer', function ($query, $value): void {
                if ($value) {
                    $this->wherePendingTransferToMyOffice($query);
                }
            }),
            // Tabs: in circulation / archived in a box.
            AllowedFilter::callback('status', function ($query, $value): void {
                $query->where('is_archived', $value === 'archived');
            }),
        ];
    }

    /**
     * The files the list starts from: the user's own office's files, or, for the
     * "incoming transfers" filter, files owned by other offices that have a
     * transfer waiting for this office (the filter then narrows them to exactly those).
     */
    private function listBaseQuery(Request $request): Builder
    {
        $incoming = filter_var(data_get((array) $request->query('filter', []), 'incoming_transfer'), FILTER_VALIDATE_BOOLEAN);

        return $incoming ? FileManagementSystem::query() : FileManagementSystem::query()->visibleTo($request->user());
    }

    /**
     * Pending transfers addressed to the user's office (any office for a super admin; none for a user without one).
     */
    private function wherePendingTransferToMyOffice(Builder $query): Builder
    {
        $unit = FileManagementSystem::officeUnitOf(auth()->user());

        return $query->whereHas('transfers', fn ($q) => $q->where('status', 'pending')
            ->when(! $this->isSuperAdmin(), fn ($q) => $unit
                ? $q->where('destination_fileable_type', $unit[0])->where('destination_fileable_id', $unit[1])
                : $q->whereRaw('1 = 0')));
    }

    /**
     * Totals for the KPI cards and tabs: same filters as the list except the
     * status tab, so the tab counts always add up.
     *
     * @return array{files: int, archived: int, active: int, pages: int, this_month: int, incoming: int}
     */
    private function listStats(Request $request): array
    {
        $statsRequest = $request->duplicate(['filter' => collect((array) $request->query('filter', []))->except('status')->all()]);
        $scoped = fn () => QueryBuilder::for($this->listBaseQuery($statsRequest), $statsRequest)
            ->allowedFilters($this->listFilters())
            ->getEloquentBuilder();

        $totals = $scoped()->toBase()
            ->selectRaw('count(*) as files, sum(case when '.Sql::isTrue('is_archived').' then 1 else 0 end) as archived')
            ->first();
        $unit = FileManagementSystem::officeUnitOf($request->user());

        return [
            'files' => (int) $totals->files,
            'archived' => (int) $totals->archived,
            'active' => (int) $totals->files - (int) $totals->archived,
            'pages' => Media::query()->where('model_type', (new FileManagementSystem)->getMorphClass())
                ->whereIn('model_id', $scoped()->select('file_management_systems.id'))->count(),
            'this_month' => $scoped()->where('created_at', '>=', now()->startOfMonth())->count(),
            'incoming' => FileManagementTransfer::query()->where('status', 'pending')
                ->when(! $this->isSuperAdmin(), fn ($q) => $unit
                    ? $q->where('destination_fileable_type', $unit[0])->where('destination_fileable_id', $unit[1])
                    : $q->whereRaw('1 = 0'))
                ->count(),
        ];
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        return view('file-management-systems.create', $this->formOptions());
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreFileManagementSystemRequest $request)
    {
        $fileable = $this->resolveFileableFromUser() ?? [
            'type' => $request->fileable_type,
            'id' => $request->fileable_id,
        ];

        $orgUnit = $this->resolveOrgUnit($fileable['type'], $fileable['id']);

        $fileManagementSystem = FileManagementSystem::create([
            ...$request->safe()->except(['pages', 'fileable_type', 'fileable_id']),
            'fileable_type' => $fileable['type'],
            'fileable_id' => $fileable['id'],
            'current_custodian_id' => auth()->id(),
            'status' => $this->workflow->makerCheckerEnabled() ? 'draft' : 'approved',
            'digital_id' => generateUniqueIdWithPrefix($orgUnit->code ?? $fileable['type'], 'file_management_systems', 'digital_id'),
        ]);

        foreach ($request->file('pages', []) as $page) {
            $this->logPageUploaded($fileManagementSystem, $this->addPage($fileManagementSystem, $page));
        }

        return redirect()->route('file-management-systems.show', $fileManagementSystem)->with('success', 'File saved. Digital ID: '.$fileManagementSystem->digital_id);
    }

    /**
     * Display the specified resource.
     */
    public function show(FileManagementSystem $fileManagementSystem)
    {
        // The owning office, or the office a pending transfer is waiting for (it has to open the file to accept or reject it).
        abort_unless(
            FileManagementSystem::visibleTo(auth()->user())->whereKey($fileManagementSystem->id)->exists()
                || $this->wherePendingTransferToMyOffice(FileManagementSystem::query())->whereKey($fileManagementSystem->id)->exists(),
            404
        );

        $this->workflow->recordView($fileManagementSystem, auth()->user());

        $fileManagementSystem->load(['fileCategory', 'fileable', 'creator', 'updater', 'currentCustodian', 'media', 'box', 'transfers.recipient', 'transfers.requester', 'transfers.decider', 'submitter', 'approver', 'rejecter', 'unlocker']);

        return view('file-management-systems.show', [
            'workflow' => $this->workflow,
            'fileManagementSystem' => $fileManagementSystem,
            'activityHistory' => $this->activityHistory($fileManagementSystem),
            'approvableTransferIds' => $this->approvableTransferIds($fileManagementSystem),
            'listUrl' => session('fms.list_url', route('file-management-systems.index')),
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(FileManagementSystem $fileManagementSystem)
    {
        $this->findVisible($fileManagementSystem);

        if ($blocked = $this->blockedFromEditing($fileManagementSystem)) {
            return $blocked;
        }

        $fileManagementSystem->load(['fileCategory', 'fileable', 'creator', 'updater', 'currentCustodian', 'media', 'transfers.recipient', 'transfers.requester', 'transfers.decider']);

        return view('file-management-systems.edit', [
            'fileManagementSystem' => $fileManagementSystem,
            'activityHistory' => $this->activityHistory($fileManagementSystem),
            'approvableTransferIds' => $this->approvableTransferIds($fileManagementSystem),
            ...$this->formOptions(),
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateFileManagementSystemRequest $request, FileManagementSystem $fileManagementSystem)
    {
        $this->findVisible($fileManagementSystem);

        if ($blocked = $this->blockedFromEditing($fileManagementSystem)) {
            return $blocked;
        }

        $fileManagementSystem->update([
            ...$request->safe()->except(['pages']),
        ]);
        $detailsChanged = array_diff_key($fileManagementSystem->getChanges(), ['updated_by' => 1, 'updated_at' => 1]) !== [];

        foreach ($request->file('pages', []) as $page) {
            $this->logPageUploaded($fileManagementSystem, $this->addPage($fileManagementSystem, $page));
        }

        $sentBack = ($detailsChanged || $request->hasFile('pages'))
            && $this->workflow->sendBackForApproval($fileManagementSystem, auth()->user(), $detailsChanged ? 'details' : 'pages');

        return redirect()->route('file-management-systems.index')->with('success', 'Document record updated successfully.'.($sentBack ? ' It was approved before, so it has been sent back for approval.' : ''));
    }

    public function transfer(FileManagementSystem $fileManagementSystem)
    {
        $this->findVisible($fileManagementSystem);

        if ($blocked = $this->blockedFromMoving($fileManagementSystem, 'transferred')) {
            return $blocked;
        }

        if ($archived = $this->blockedWhenArchived($fileManagementSystem)) {
            return $archived;
        }

        return view('file-management-systems.transfer', [
            'fileManagementSystem' => $fileManagementSystem->load(['fileable', 'currentCustodian']),
            ...$this->transferOptions(),
        ]);
    }

    public function storeTransfer(StoreFileManagementTransferRequest $request, FileManagementSystem $fileManagementSystem)
    {
        $fileManagementSystem = $this->findVisible($fileManagementSystem);

        if ($blocked = $this->blockedFromMoving($fileManagementSystem, 'transferred')) {
            return $blocked;
        }

        if ($archived = $this->blockedWhenArchived($fileManagementSystem)) {
            return $archived;
        }

        $destination = $this->resolveOrgUnit($request->string('destination_fileable_type')->toString(), $request->integer('destination_fileable_id'));
        $recipient = User::query()->findOrFail($request->integer('recipient_id'));

        abort_unless($destination, 422);

        if ($request->string('destination_fileable_type')->toString() === $fileManagementSystem->fileable_type && $destination->id === (int) $fileManagementSystem->fileable_id) {
            return back()->withInput()->withErrors(['destination_fileable_id' => 'The file is already held by this office. Choose a different office.']);
        }

        if (! $this->userBelongsToUnit($recipient, $request->string('destination_fileable_type')->toString(), $destination->id)) {
            return back()->withInput()->withErrors(['recipient_id' => 'The selected custodian does not belong to the destination office.']);
        }

        $hasPendingTransfer = $fileManagementSystem->transfers()->where('status', 'pending')->exists();
        abort_if($hasPendingTransfer, 422, 'A pending transfer request already exists for this record.');

        FileManagementTransfer::create([
            'file_management_system_id' => $fileManagementSystem->id,
            'source_fileable_type' => $fileManagementSystem->fileable_type,
            'source_fileable_id' => $fileManagementSystem->fileable_id,
            'destination_fileable_type' => $request->string('destination_fileable_type')->toString(),
            'destination_fileable_id' => $destination->id,
            'recipient_id' => $recipient->id,
            'requested_by' => auth()->id(),
            'reason' => $request->string('reason')->toString(),
        ]);

        return redirect()->route('file-management-systems.show', $fileManagementSystem)->with('success', 'Transfer request submitted for approval.');
    }

    public function decideTransfer(DecideFileManagementTransferRequest $request, FileManagementSystem $fileManagementSystem, FileManagementTransfer $transfer)
    {
        abort_unless($transfer->file_management_system_id === $fileManagementSystem->id, 404);

        if ($this->isTransferMaker($transfer)) {
            return redirect()->route('file-management-systems.show', $fileManagementSystem)->with('error', 'Maker-checker: you requested this transfer, so a different user must approve or reject it.');
        }

        abort_unless($this->canApproveTransfer($transfer), 403);
        abort_unless($transfer->status === 'pending', 422, 'This transfer request has already been decided.');

        if ($request->string('decision')->toString() === 'rejected') {
            $transfer->update([
                'status' => 'rejected',
                'decided_by' => auth()->id(),
                'decision_note' => $request->string('decision_note')->toString(),
            ]);

            return redirect()->route('file-management-systems.show', $fileManagementSystem)->with('success', 'Transfer request rejected.');
        }

        // A file archived after the transfer was requested would end up in a box of an office that no longer holds it.
        if ($archived = $this->blockedWhenArchived($fileManagementSystem->refresh())) {
            return $archived;
        }

        $previousFileable = [
            'type' => $fileManagementSystem->fileable_type,
            'id' => $fileManagementSystem->fileable_id,
        ];

        $movedFolders = [];

        try {
            DB::transaction(function () use ($transfer, $fileManagementSystem, $previousFileable, $request, &$movedFolders): void {
                $fileManagementSystem->update([
                    'fileable_type' => $transfer->destination_fileable_type,
                    'fileable_id' => $transfer->destination_fileable_id,
                    'current_custodian_id' => $transfer->recipient_id,
                ]);
                $fileManagementSystem->load('media');
                $movedFolders = $this->moveMediaForTransfer($fileManagementSystem, $previousFileable);

                $transfer->update([
                    'status' => 'approved',
                    'decided_by' => auth()->id(),
                    'decision_note' => $request->string('decision_note')->toString() ?: null,
                ]);

                activity('file-management')
                    ->performedOn($fileManagementSystem)
                    ->causedBy(auth()->user())
                    ->event('transferred')
                    ->withProperties([
                        'transfer_id' => $transfer->id,
                        'from' => $previousFileable,
                        'to' => ['type' => $transfer->destination_fileable_type, 'id' => $transfer->destination_fileable_id],
                        'reason' => $transfer->reason,
                        'requester_id' => $transfer->requested_by,
                        'recipient_id' => $transfer->recipient_id,
                        'approver_id' => auth()->id(),
                    ])
                    ->log('File management record transferred');
            });
        } catch (\Throwable $exception) {
            // The record is rolled back, so the pages go back to the folder they came from.
            $this->restoreMovedFolders($movedFolders);

            throw $exception;
        }

        return redirect()->route('file-management-systems.show', $fileManagementSystem)->with('success', 'Transfer request approved and record ownership updated.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(FileManagementSystem $fileManagementSystem)
    {
        $this->findVisible($fileManagementSystem);

        if ($blocked = $this->blockedFromEditing($fileManagementSystem)) {
            return $blocked;
        }

        $fileManagementSystem->delete();

        return redirect()->route('file-management-systems.index')->with('success', 'Document record deleted successfully.');
    }

    /**
     * Delete a single uploaded page/media item from a document record.
     */
    public function destroyMedia(FileManagementSystem $fileManagementSystem, int $media)
    {
        abort_unless(auth()->user()->can('edit file management systems'), 403);

        $this->findVisible($fileManagementSystem);

        if ($blocked = $this->blockedFromEditing($fileManagementSystem)) {
            return $blocked;
        }

        $page = Media::query()
            ->whereKey($media)
            ->where('model_type', $fileManagementSystem->getMorphClass())
            ->where('model_id', $fileManagementSystem->getKey())
            ->firstOrFail();

        if ($fileManagementSystem->media()->count() <= 1) {
            return redirect()->back()->withErrors(['pages' => 'A record must keep at least one scanned page. Upload a replacement before removing this one.']);
        }

        activity('file-management')
            ->performedOn($fileManagementSystem)
            ->causedBy(auth()->user())
            ->event('page_removed')
            ->withProperties($this->pageActivityProperties($page))
            ->log('File management page removed');

        $page->delete();

        $sentBack = $this->workflow->sendBackForApproval($fileManagementSystem, auth()->user(), 'page removed');

        return redirect()->back()->with('success', 'Page removed successfully.'.($sentBack ? ' The record was approved before, so it has been sent back for approval.' : ''));
    }

    /**
     * Shared dropdown data for the create/edit forms.
     *
     * @return array<string, mixed>
     */
    private function formOptions(): array
    {
        $isSuperAdmin = $this->isSuperAdmin();

        return [
            'fileCategories' => FileCategory::where('is_active', '1')->orderBy('category_name')->get(),
            'branches' => $isSuperAdmin ? Branch::orderBy('name')->get() : collect(),
            'regions' => $isSuperAdmin ? Region::orderBy('name')->get() : collect(),
            'divisions' => $isSuperAdmin ? Division::orderBy('name')->get() : collect(),
            'headOffices' => $isSuperAdmin ? HeadOffice::orderBy('name')->get() : collect(),
            'autoFileable' => $this->resolveFileableFromUser(),
            'isSuperAdmin' => $isSuperAdmin,
        ];
    }

    /**
     * Resolve the logged-in user's assigned organization unit. Non-super-admins
     * cannot create or move records outside this unit.
     *
     * @return array{type: string, id: int, label: string}|null
     */
    private function resolveFileableFromUser(): ?array
    {
        $user = auth()->user();

        if ($this->isSuperAdmin()) {
            return null;
        }

        $orgUnits = [
            'branch' => $user->branch,
            'region' => $user->region,
            'division' => $user->division,
            'head-office' => $user->headOffice,
        ];

        foreach (['branch', 'region', 'division', 'head-office'] as $type) {
            $orgUnit = $orgUnits[$type];

            if ($user->hasRole($type) && $orgUnit) {
                return [
                    'type' => $type,
                    'id' => $orgUnit->id,
                    'label' => $type === 'division' ? ($orgUnit->short_name ?: $orgUnit->name) : $orgUnit->name,
                ];
            }
        }

        return null;
    }

    /**
     * Resolve the polymorphic org-unit model for digital ID prefix generation.
     */
    private function resolveOrgUnit(string $fileableType, int $fileableId): Branch|Region|Division|HeadOffice|null
    {
        return match ($fileableType) {
            'branch' => Branch::find($fileableId),
            'region' => Region::find($fileableId),
            'division' => Division::find($fileableId),
            'head-office' => HeadOffice::find($fileableId),
            default => null,
        };
    }

    private function isSuperAdmin(): bool
    {
        $user = auth()->user();

        return $user->is_super_admin === 'Yes' || $user->hasRole('super-admin');
    }

    /**
     * @return array<string, mixed>
     */
    private function transferOptions(): array
    {
        return [
            'branches' => Branch::orderBy('name')->get(),
            'regions' => Region::orderBy('name')->get(),
            'divisions' => Division::orderBy('name')->get(),
            'headOffices' => HeadOffice::orderBy('name')->get(),
            'transferRecipients' => User::query()
                ->active()
                ->orderBy('name')
                ->get(['id', 'name', 'branch_id', 'region_id', 'division_id', 'head_office_id']),
        ];
    }

    private function userBelongsToUnit(User $user, string $type, int $id): bool
    {
        return match ($type) {
            'branch' => $user->branch_id === $id,
            'region' => $user->region_id === $id,
            'division' => $user->division_id === $id,
            'head-office' => $user->head_office_id === $id,
            default => false,
        };
    }

    private function canApproveTransfer(FileManagementTransfer $transfer): bool
    {
        $user = auth()->user();

        return $user->can('approve file management transfers')
            && ! $this->isTransferMaker($transfer)
            && ($this->isSuperAdmin() || $user->hasRole('head-office') || $this->userBelongsToUnit($user, $transfer->destination_fileable_type, $transfer->destination_fileable_id));
    }

    /**
     * The user who requested a transfer cannot decide it (maker-checker), unless self-approval is allowed in the settings.
     */
    private function isTransferMaker(FileManagementTransfer $transfer): bool
    {
        return ! $this->workflow->selfApprovalAllowed() && (int) $transfer->requested_by === auth()->id();
    }

    /**
     * @return array<int, string>
     */
    private function approvableTransferIds(FileManagementSystem $fileManagementSystem): array
    {
        return $fileManagementSystem->transfers
            ->filter(fn (FileManagementTransfer $transfer): bool => $transfer->status === 'pending' && $this->canApproveTransfer($transfer))
            ->pluck('id')
            ->all();
    }

    /**
     * A locked or submitted record cannot be changed; send the user back to the record with the reason.
     */
    private function blockedFromEditing(FileManagementSystem $fileManagementSystem): ?RedirectResponse
    {
        try {
            $this->workflow->assertEditable($fileManagementSystem);
        } catch (FileManagementWorkflowException $exception) {
            return redirect()->route('file-management-systems.show', $fileManagementSystem)->with('error', $exception->getMessage());
        }

        return null;
    }

    /**
     * An archived file sits in a box of its office, so it cannot be transferred until it is out of the box.
     */
    private function blockedWhenArchived(FileManagementSystem $fileManagementSystem): ?RedirectResponse
    {
        if (! $fileManagementSystem->isArchived()) {
            return null;
        }

        return redirect()->route('file-management-systems.show', $fileManagementSystem)
            ->with('error', 'This file is archived in '.($fileManagementSystem->archive_location ?? 'a box').', so it cannot be transferred to another office.');
    }

    /**
     * A record that is not approved cannot be transferred or archived; send the user back to the record with the reason.
     */
    private function blockedFromMoving(FileManagementSystem $fileManagementSystem, string $action): ?RedirectResponse
    {
        $reason = $fileManagementSystem->movementBlockedReason($action);

        return $reason ? redirect()->route('file-management-systems.show', $fileManagementSystem)->with('error', $reason) : null;
    }

    public function submit(FileManagementSystem $fileManagementSystem): RedirectResponse
    {
        return $this->runWorkflow($fileManagementSystem, 'Record submitted for approval.', fn () => $this->workflow->submit($fileManagementSystem, auth()->user()));
    }

    public function approve(FileManagementSystem $fileManagementSystem): RedirectResponse
    {
        return $this->runWorkflow($fileManagementSystem, 'Record approved'.(config('file_management.lock_after_approval', true) ? ' and locked.' : '.'), fn () => $this->workflow->approve($fileManagementSystem, auth()->user()));
    }

    public function reject(Request $request, FileManagementSystem $fileManagementSystem): RedirectResponse
    {
        $reason = (string) $request->validate(['reason' => ['required', 'string', 'max:2000']])['reason'];

        return $this->runWorkflow($fileManagementSystem, 'Record rejected and returned to the maker.', fn () => $this->workflow->reject($fileManagementSystem, auth()->user(), $reason));
    }

    public function unlock(Request $request, FileManagementSystem $fileManagementSystem): RedirectResponse
    {
        $reason = (string) $request->validate(['reason' => ['required', 'string', 'max:2000']])['reason'];

        return $this->runWorkflow($fileManagementSystem, 'Record unlocked for changes. It must be submitted and approved again.', fn () => $this->workflow->unlock($fileManagementSystem, auth()->user(), $reason));
    }

    /**
     * Open one scanned page. Pages live on a private disk, so this is the only way to read one: it checks the user can
     * see the record and writes who opened it to the history. A thumbnail preview (?preview=1) on the record page is
     * served through the same checks but is not logged as an opening.
     */
    public function page(Request $request, FileManagementSystem $fileManagementSystem, int $media)
    {
        $this->findVisible($fileManagementSystem);

        $page = Media::query()
            ->whereKey($media)
            ->where('model_type', $fileManagementSystem->getMorphClass())
            ->where('model_id', $fileManagementSystem->getKey())
            ->firstOrFail();

        if (! $request->boolean('preview')) {
            activity('file-management')
                ->performedOn($fileManagementSystem)
                ->causedBy(auth()->user())
                ->event('page_viewed')
                ->withProperties($this->pageActivityProperties($page))
                ->log('Opened a scanned page');
        }

        return Storage::disk($page->disk)->response($page->getPathRelativeToRoot(), $page->getCustomProperty('original_filename', $page->file_name));
    }

    /**
     * Run one maker-checker action and turn a rule violation into a message on the record.
     */
    private function runWorkflow(FileManagementSystem $fileManagementSystem, string $success, \Closure $action): RedirectResponse
    {
        $this->findVisible($fileManagementSystem);

        try {
            $action();
        } catch (FileManagementWorkflowException $exception) {
            return redirect()->route('file-management-systems.show', $fileManagementSystem)->with('error', $exception->getMessage());
        }

        return redirect()->route('file-management-systems.show', $fileManagementSystem)->with('success', $success);
    }

    private function findVisible(FileManagementSystem $fileManagementSystem): FileManagementSystem
    {
        return FileManagementSystem::visibleTo(auth()->user())->findOrFail($fileManagementSystem->id);
    }

    private function addPage(FileManagementSystem $fileManagementSystem, mixed $page): Media
    {
        $originalFilename = $page->getClientOriginalName();

        return $fileManagementSystem->addMedia($page)
            ->usingFileName(Str::uuid().'_'.$originalFilename)
            ->withCustomProperties(['original_filename' => $originalFilename])
            ->toMediaCollection('pages');
    }

    private function logPageUploaded(FileManagementSystem $fileManagementSystem, Media $page): void
    {
        activity('file-management')
            ->performedOn($fileManagementSystem)
            ->causedBy(auth()->user())
            ->event('page_uploaded')
            ->withProperties($this->pageActivityProperties($page))
            ->log('File management page uploaded');
    }

    /**
     * @return array{media_id: int, original_filename: string, stored_filename: string}
     */
    private function pageActivityProperties(Media $page): array
    {
        return [
            'media_id' => $page->id,
            'original_filename' => $page->getCustomProperty('original_filename', $page->file_name),
            'stored_filename' => $page->file_name,
        ];
    }

    private function activityHistory(FileManagementSystem $fileManagementSystem): Collection
    {
        return Activity::query()
            ->where('subject_type', FileManagementSystem::class)
            ->where('subject_id', $fileManagementSystem->getKey())
            ->with('causer')
            ->latest()
            ->get();
    }

    /**
     * Show archiving form for a file.
     */
    public function archiveForm(FileManagementSystem $fileManagementSystem)
    {
        if (! $fileManagementSystem->load('fileable')->fileable) {
            abort(404, 'Record not found');
        }

        $this->abortUnlessInOwnOffice($fileManagementSystem);

        if ($blocked = $this->blockedFromMoving($fileManagementSystem, 'archived')) {
            return $blocked;
        }

        if ($fileManagementSystem->isArchived()) {
            return $this->alreadyArchivedRedirect($fileManagementSystem);
        }

        // Get available boxes for this org unit
        $boxes = Box::where('boxable_type', $fileManagementSystem->fileable_type)
            ->where('boxable_id', $fileManagementSystem->fileable_id)
            ->where('status', 'open')
            ->get();

        return view('file-management-systems.archive', compact('fileManagementSystem', 'boxes'));
    }

    /**
     * A user can only archive files held by their own office; a super admin (no office posting) can archive any.
     */
    private function abortUnlessInOwnOffice(FileManagementSystem $fileManagementSystem): void
    {
        $userOrgUnit = $this->getUserOrgUnit();

        if ($userOrgUnit !== null && (
            $fileManagementSystem->fileable_type !== $userOrgUnit['type'] ||
            (int) $fileManagementSystem->fileable_id !== (int) $userOrgUnit['id'])) {
            abort(403, 'You cannot archive files outside your organization unit');
        }
    }

    /**
     * Archive a file to a box.
     */
    public function storeArchive(FileManagementSystem $fileManagementSystem, StoreFileArchivingRequest $request)
    {
        $fileManagementSystem = $this->findVisible($fileManagementSystem);
        $this->abortUnlessInOwnOffice($fileManagementSystem);

        if ($blocked = $this->blockedFromMoving($fileManagementSystem, 'archived')) {
            return $blocked;
        }

        if ($fileManagementSystem->isArchived()) {
            return $this->alreadyArchivedRedirect($fileManagementSystem);
        }

        $validated = $request->validated();
        $box = Box::findOrFail($validated['box_id']);

        // Verify box belongs to same org unit
        if ($box->boxable_type !== $fileManagementSystem->fileable_type ||
            $box->boxable_id !== $fileManagementSystem->fileable_id) {
            return redirect()->back()->with('error', 'Selected box does not belong to your organization unit');
        }

        // Check if box can accept more files
        if (! $box->canAcceptFiles()) {
            return redirect()->back()->with('error', 'Selected box is full or closed');
        }

        $alreadyArchived = false;
        $boxUnavailable = false;

        DB::transaction(function () use ($fileManagementSystem, &$box, &$alreadyArchived, &$boxUnavailable) {
            // Read the file again under a lock so two requests for the same file cannot both archive it.
            $current = FileManagementSystem::query()->lockForUpdate()->findOrFail($fileManagementSystem->id);

            if ($current->isArchived()) {
                $alreadyArchived = true;

                return;
            }

            // Lock the box too, so two users archiving into it at the same moment are handled one after the other:
            // the capacity is checked on the locked row and every file gets the next free position.
            $box = Box::query()->lockForUpdate()->findOrFail($box->id);

            if (! $box->canAcceptFiles()) {
                $boxUnavailable = true;

                return;
            }

            $fileManagementSystem->load('media');

            $fileManagementSystem->update([
                'box_id' => $box->id,
                'is_archived' => true,
                'archived_at' => now(),
                'position_in_box' => $box->nextPosition(),
            ]);

            $this->moveMediaForArchive($fileManagementSystem, $box);

            // The box count is the number of files really in the box; this also marks a box that is now full.
            $box->refreshFileCount();

            // Log activity
            activity('file-management')
                ->performedOn($fileManagementSystem)
                ->causedBy(auth()->user())
                ->event('archived')
                ->withProperties([
                    'box_id' => $box->id,
                    'box_number' => $box->box_number,
                    'position_in_box' => $fileManagementSystem->position_in_box,
                    'archived_at' => $fileManagementSystem->archived_at->toIso8601String(),
                ])
                ->log('File management record archived to box');
        });

        if ($alreadyArchived) {
            return $this->alreadyArchivedRedirect($fileManagementSystem->refresh());
        }

        if ($boxUnavailable) {
            return redirect()->back()->with('error', 'Selected box is full or closed');
        }

        return redirect()
            ->route('file-management-systems.show', $fileManagementSystem)
            ->with('success', "File archived to {$box->box_number}");
    }

    private function alreadyArchivedRedirect(FileManagementSystem $fileManagementSystem): RedirectResponse
    {
        return redirect()
            ->route('file-management-systems.show', $fileManagementSystem)
            ->with('error', 'This file is already archived'.($fileManagementSystem->archive_location ? ' in '.$fileManagementSystem->archive_location : '').'.');
    }

    /**
     * Take an archived file back out of its box (it was archived by mistake, or is needed again). The box count and
     * status follow, the pages go back to the office folder and the history records who did it.
     */
    public function removeFromBox(FileManagementSystem $fileManagementSystem): RedirectResponse
    {
        $fileManagementSystem = $this->findVisible($fileManagementSystem);
        $this->abortUnlessInOwnOffice($fileManagementSystem);

        $notArchived = false;

        DB::transaction(function () use ($fileManagementSystem, &$notArchived): void {
            $current = FileManagementSystem::query()->lockForUpdate()->findOrFail($fileManagementSystem->id);

            if (! $current->isArchived()) {
                $notArchived = true;

                return;
            }

            $box = Box::query()->lockForUpdate()->findOrFail($current->box_id);
            $position = $current->position_in_box;

            $fileManagementSystem->load('media');
            $this->moveMediaBetweenBoxes($fileManagementSystem, $box, null);

            $fileManagementSystem->forceFill([
                'box_id' => null,
                'is_archived' => false,
                'archived_at' => null,
                'position_in_box' => null,
            ])->save();

            $box->refreshFileCount();

            activity('file-management')
                ->performedOn($fileManagementSystem)
                ->causedBy(auth()->user())
                ->event('unarchived')
                ->withProperties(['box_id' => $box->id, 'box_number' => $box->box_number, 'position_in_box' => $position])
                ->log('File management record taken out of box '.$box->box_number);
        });

        if ($notArchived) {
            return redirect()->route('file-management-systems.show', $fileManagementSystem)->with('error', 'This file is not in a box.');
        }

        return redirect()->route('file-management-systems.show', $fileManagementSystem)->with('success', 'File taken out of its box. It can be archived again.');
    }

    /**
     * Show create box form.
     */
    public function createBox()
    {
        $userOrgUnit = $this->getUserOrgUnit();

        return view('file-management-systems.create-box', [
            'userOrgUnit' => $userOrgUnit,
            'officeOptions' => $userOrgUnit === null ? $this->boxOfficeOptions() : [],
        ]);
    }

    /**
     * The offices a super admin can create a box for, as "type:id" => label, grouped by office type.
     *
     * @return array<string, array<string, string>>
     */
    private function boxOfficeOptions(): array
    {
        return [
            'Head office' => HeadOffice::orderBy('name')->get()->mapWithKeys(fn ($o) => ['head-office:'.$o->id => $o->name])->all(),
            'Division' => Division::orderBy('name')->get()->mapWithKeys(fn ($o) => ['division:'.$o->id => $o->name])->all(),
            'Region' => Region::orderBy('name')->get()->mapWithKeys(fn ($o) => ['region:'.$o->id => $o->name])->all(),
            'Branch' => Branch::orderBy('code')->get()->mapWithKeys(fn ($o) => ['branch:'.$o->id => trim($o->code.' - '.$o->name)])->all(),
        ];
    }

    /**
     * Store a new box.
     */
    public function storeBox(StoreBoxRequest $request)
    {
        $validated = $request->validated();
        $userOrgUnit = $this->getUserOrgUnit() ?? $this->chosenBoxOffice((string) ($validated['office'] ?? ''));

        $box = DB::transaction(function () use ($validated, $userOrgUnit) {
            $box = Box::create([
                'box_number' => Box::generateBoxNumber($userOrgUnit['type'], $userOrgUnit['id']),
                'boxable_type' => $userOrgUnit['type'],
                'boxable_id' => $userOrgUnit['id'],
                'location' => $validated['location'],
                'capacity' => $validated['capacity'] ?? 100,
                'created_by' => auth()->id(),
            ]);

            activity('file-management')
                ->performedOn($box)
                ->causedBy(auth()->user())
                ->event('created')
                ->withProperties([
                    'box_number' => $box->box_number,
                    'location' => $box->location,
                    'capacity' => $box->capacity,
                ])
                ->log('Archive box created');

            return $box;
        });

        return redirect()
            ->route('file-management-systems.boxes')
            ->with('success', "Box {$box->box_number} created successfully");
    }

    /**
     * List all boxes for user's org unit.
     */
    public function boxesList()
    {
        $boxes = Box::visibleTo(auth()->user())
            ->with(['creator', 'boxable'])
            ->orderBy('created_at', 'desc')
            ->paginate(15);

        return view('file-management-systems.boxes-list', compact('boxes'));
    }

    /**
     * Get current user's organization unit.
     *
     * @return array{type: string, id: int}
     */
    /**
     * The office a super admin picked for a new box ("type:id").
     *
     * @return array{type: string, id: int}
     */
    private function chosenBoxOffice(string $office): array
    {
        [$type, $id] = array_pad(explode(':', $office, 2), 2, null);
        $model = $type ? Relation::getMorphedModel($type) : null;

        abort_unless($model && $id !== null && $model::whereKey($id)->exists(), 422, 'Choose the office this box belongs to.');

        return ['type' => $type, 'id' => (int) $id];
    }

    /**
     * The office of the signed-in user, or null for a user with no office posting (a super admin).
     * Anyone else without an office cannot create boxes.
     *
     * @return array{type: string, id: int}|null
     */
    private function getUserOrgUnit(): ?array
    {
        $user = auth()->user();

        if ($user->hasRole('branch') && $user->branch_id) {
            return ['type' => (new Branch)->getMorphClass(), 'id' => $user->branch_id];
        }

        if ($user->hasRole('region') && $user->region_id) {
            return ['type' => (new Region)->getMorphClass(), 'id' => $user->region_id];
        }

        if ($user->hasRole('division') && $user->division_id) {
            return ['type' => (new Division)->getMorphClass(), 'id' => $user->division_id];
        }

        if ($user->hasRole('head-office') && $user->head_office_id) {
            return ['type' => (new HeadOffice)->getMorphClass(), 'id' => $user->head_office_id];
        }

        if ($this->isSuperAdmin()) {
            return null;
        }

        abort(403, 'You are not posted to a branch, region, division or head office, so you cannot create archive boxes. Ask an administrator to assign your office.');
    }

    /**
     * Move media files into the box's folder after archiving.
     */
    private function moveMediaForArchive(FileManagementSystem $fileManagementSystem, Box $box): void
    {
        $this->moveMediaBetweenBoxes($fileManagementSystem, null, $box);
    }

    /**
     * Move the pages from the folder of one box (or no box) to the folder of another (or no box).
     */
    private function moveMediaBetweenBoxes(FileManagementSystem $fileManagementSystem, ?Box $from, ?Box $to): void
    {
        $previousRecord = clone $fileManagementSystem;
        $previousRecord->forceFill(['box_id' => $from?->id])->setRelation('box', $from);

        $newRecord = clone $fileManagementSystem;
        $newRecord->forceFill(['box_id' => $to?->id])->setRelation('box', $to);

        $pathGenerator = app(FileManagementSystemPathGenerator::class);
        $folders = [];

        foreach ($fileManagementSystem->media as $page) {
            $page->setRelation('model', $previousRecord);
            $previousPath = $pathGenerator->getPath($page);

            $page->setRelation('model', $newRecord);
            $newPath = $pathGenerator->getPath($page);

            $folders[$page->disk.':'.$previousPath] = [
                'disk' => $page->disk,
                'previous_path' => $previousPath,
                'new_path' => $newPath,
            ];
        }

        foreach ($folders as $folder) {
            if ($folder['previous_path'] !== $folder['new_path'] && Storage::disk($folder['disk'])->exists($folder['previous_path'])) {
                Storage::disk($folder['disk'])->move($folder['previous_path'], $folder['new_path']);
            }
        }
    }

    /**
     * Move media files during file transfer between organization units. A folder that is missing is skipped,
     * so an approval never fails on it. Returns the folders that were moved so they can be put back.
     *
     * @param  array{type: string, id: int}  $previousFileable
     * @return array<int, array{disk: string, previous_path: string, new_path: string}>
     */
    private function moveMediaForTransfer(FileManagementSystem $fileManagementSystem, array $previousFileable): array
    {
        $previousRecord = clone $fileManagementSystem;
        $previousRecord->forceFill([
            'fileable_type' => $previousFileable['type'],
            'fileable_id' => $previousFileable['id'],
        ]);

        $pathGenerator = app(FileManagementSystemPathGenerator::class);
        $folders = [];

        foreach ($fileManagementSystem->media as $page) {
            $page->setRelation('model', $previousRecord);
            $previousPath = $pathGenerator->getPath($page);

            $page->setRelation('model', $fileManagementSystem);
            $newPath = $pathGenerator->getPath($page);

            $folders[$page->disk.':'.$previousPath] = [
                'disk' => $page->disk,
                'previous_path' => $previousPath,
                'new_path' => $newPath,
            ];
        }

        $moved = [];

        foreach ($folders as $folder) {
            if ($folder['previous_path'] === $folder['new_path']) {
                continue;
            }

            if (! Storage::disk($folder['disk'])->exists($folder['previous_path'])) {
                Log::warning('File management page folder not found while transferring, nothing to move.', ['record' => $fileManagementSystem->id] + $folder);

                continue;
            }

            Storage::disk($folder['disk'])->move($folder['previous_path'], $folder['new_path']);
            $moved[] = $folder;
        }

        return $moved;
    }

    /**
     * Put folders moved by a transfer back where they were (used when saving the transfer fails).
     *
     * @param  array<int, array{disk: string, previous_path: string, new_path: string}>  $movedFolders
     */
    private function restoreMovedFolders(array $movedFolders): void
    {
        foreach (array_reverse($movedFolders) as $folder) {
            rescue(fn () => Storage::disk($folder['disk'])->move($folder['new_path'], $folder['previous_path']));
        }
    }
}
