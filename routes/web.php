<?php

use App\Http\Controllers\AccountOpeningAnalyticsController;
use App\Http\Controllers\AccountOpeningController;
use App\Http\Controllers\AccountOpeningCoreBankingController;
use App\Http\Controllers\AccountOpeningDeskBoardController;
use App\Http\Controllers\AccountOpeningFileController;
use App\Http\Controllers\AccountOpeningFormSettingsController;
use App\Http\Controllers\AccountOpeningInboxController;
use App\Http\Controllers\AccountOpeningObservationController;
use App\Http\Controllers\AccountOpeningReviewController;
use App\Http\Controllers\AccountOpeningWorkflowActionController;
use App\Http\Controllers\AksicApplicationController;
use App\Http\Controllers\AksicBudgetController;
use App\Http\Controllers\AksicClaimController;
use App\Http\Controllers\AksicController;
use App\Http\Controllers\AksicImportController;
use App\Http\Controllers\AksicLedgerController;
use App\Http\Controllers\AksicMarkupReportController;
use App\Http\Controllers\AksicProgrammeController;
use App\Http\Controllers\AksicRuleController;
use App\Http\Controllers\BranchController;
use App\Http\Controllers\BranchTargetController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\ComplaintAttachmentController;
use App\Http\Controllers\ComplaintController;
use App\Http\Controllers\ComplaintStatusTypeController;
use App\Http\Controllers\CoreBankingSettingsController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DashboardOrderSettingsController;
use App\Http\Controllers\DatabaseExportController;
use App\Http\Controllers\DesignationController;
use App\Http\Controllers\DistrictController;
use App\Http\Controllers\DownloadController;
use App\Http\Controllers\EmployeeResourceController;
use App\Http\Controllers\FileCategoryController;
use App\Http\Controllers\FileManagementSystemController;
use App\Http\Controllers\HelpController;
use App\Http\Controllers\HolidayController;
use App\Http\Controllers\ManagerController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PaperAccountOpeningController;
use App\Http\Controllers\PaperAccountOpeningUploadController;
use App\Http\Controllers\PermissionController;
use App\Http\Controllers\RegionController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\RiskCategoryController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\UserModuleController;
use App\Http\Controllers\WorkflowSettingsController;
use App\Http\Controllers\WorkspaceController;
use App\Support\AksicReports;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return to_route('login'); // Redirect to the login route
});

// Product was renamed Workspace: old /product and /products links (bookmarks, notifications, emails) keep working.
Route::get('{legacy}/{path?}', function (Request $request, string $legacy, string $path = '') {
    $query = $request->getQueryString();

    return redirect(url(rtrim('workspace/'.$path, '/')).($query ? '?'.$query : ''), 301);
})->whereIn('legacy', ['product', 'products'])->where('path', '.*')->name('workspace.legacy');

Route::middleware(['auth:sanctum', config('jetstream.auth_session'), 'verified'])->group(function () {

    Route::get('/dashboard', [DashboardController::class, 'dashboard'])->name('dashboard');
    // Top bar bell (issue #287).
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notifications/feed', [NotificationController::class, 'feed'])->name('notifications.feed');
    Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::get('/notifications/{notification}', [NotificationController::class, 'open'])->whereUuid('notification')->name('notifications.open');
    Route::get('/dashboard/{section}', [DashboardController::class, 'section'])->whereIn('section', ['aksic', 'file-management', 'account-opening'])->name('dashboard.section');
    Route::get('workspace', [WorkspaceController::class, 'index'])->name('workspace.index');
    Route::get('reports', [ReportController::class, 'index'])->name('reports.index');

    Route::get('settings', [SettingController::class, 'index'])->name('settings.index');
    Route::get('/settings/branch', [SettingController::class, 'branchSetting'])->name('settings.branchsetting');
    // Core banking (new / old system endpoints, tokens, sandbox) and the database export / migrate tool.
    Route::prefix('settings/core-banking')->name('settings.core-banking.')->group(function () {
        Route::get('/', [CoreBankingSettingsController::class, 'show'])->name('show');
        Route::put('/', [CoreBankingSettingsController::class, 'update'])->name('update');
        Route::post('/test/{edition}', [CoreBankingSettingsController::class, 'test'])->whereIn('edition', ['new', 'old'])->middleware('throttle:20,1')->name('test');
        Route::post('/tokens', [CoreBankingSettingsController::class, 'issueToken'])->name('tokens.store');
        Route::delete('/tokens/{token}', [CoreBankingSettingsController::class, 'revokeToken'])->whereNumber('token')->name('tokens.destroy');
    });
    // Which account opening forms (new / old) may be started.
    Route::get('/settings/account-opening-forms', [AccountOpeningFormSettingsController::class, 'show'])->name('settings.account-opening-forms.show');
    Route::put('/settings/account-opening-forms', [AccountOpeningFormSettingsController::class, 'update'])->name('settings.account-opening-forms.update');
    Route::get('/settings/dashboard-order', [DashboardOrderSettingsController::class, 'show'])->name('settings.dashboard-order.show');
    Route::put('/settings/dashboard-order', [DashboardOrderSettingsController::class, 'update'])->name('settings.dashboard-order.update');
    // Workflows (draft, edit, check, publish), risk categories and designations.
    Route::prefix('settings/workflows')->name('settings.workflows.')->group(function () {
        Route::get('/', [WorkflowSettingsController::class, 'index'])->name('index');
        Route::post('/{definition}/draft', [WorkflowSettingsController::class, 'draft'])->name('draft');
        Route::get('/versions/{version}', [WorkflowSettingsController::class, 'show'])->name('show');
        Route::delete('/versions/{version}', [WorkflowSettingsController::class, 'destroyDraft'])->name('draft.destroy');
        Route::post('/versions/{version}/stages', [WorkflowSettingsController::class, 'storeStage'])->name('stages.store');
        Route::put('/versions/{version}/stages/{stage}', [WorkflowSettingsController::class, 'updateStage'])->name('stages.update');
        Route::delete('/versions/{version}/stages/{stage}', [WorkflowSettingsController::class, 'destroyStage'])->name('stages.destroy');
        Route::post('/versions/{version}/transitions', [WorkflowSettingsController::class, 'storeTransition'])->name('transitions.store');
        Route::put('/versions/{version}/transitions/{transition}', [WorkflowSettingsController::class, 'updateTransition'])->name('transitions.update');
        Route::delete('/versions/{version}/transitions/{transition}', [WorkflowSettingsController::class, 'destroyTransition'])->name('transitions.destroy');
        Route::post('/versions/{version}/validate', [WorkflowSettingsController::class, 'check'])->name('validate');
        Route::post('/versions/{version}/publish', [WorkflowSettingsController::class, 'publish'])->name('publish');
    });
    Route::resource('/settings/risk-categories', RiskCategoryController::class)->only(['index', 'store', 'update', 'destroy'])->names('settings.risk-categories');
    Route::resource('/settings/holidays', HolidayController::class)->only(['index', 'store', 'update', 'destroy'])->names('settings.holidays');
    Route::post('/settings/designations/{designation}/toggle-active', [DesignationController::class, 'toggleActive'])->name('settings.designations.toggle-active');
    Route::resource('/settings/designations', DesignationController::class)->except('show')->names('settings.designations');
    Route::prefix('settings/database')->name('settings.database.')->group(function () {
        Route::get('/', [DatabaseExportController::class, 'index'])->name('index');
        Route::post('/exports', [DatabaseExportController::class, 'store'])->middleware('throttle:6,1')->name('store');
        Route::get('/exports/{file}', [DatabaseExportController::class, 'download'])->where('file', '[A-Za-z0-9._-]+')->name('download');
        Route::delete('/exports/{file}', [DatabaseExportController::class, 'destroy'])->where('file', '[A-Za-z0-9._-]+')->name('destroy');
    });
    Route::resource('/settings/branch-targets', BranchTargetController::class);
    Route::resource('/settings/branch/branches', BranchController::class);
    Route::resource('/settings/branch/regions', RegionController::class);
    Route::resource('/settings/branch/districts', DistrictController::class);
    /*
    | User module: users, roles and permissions all live under /settings/user-module.
    | Users are never deleted: they are deactivated (suspended) and can be activated again,
    | and a deactivated user cannot sign in.
    */
    Route::prefix('settings/user-module')->group(function () {
        Route::get('/', [UserModuleController::class, 'index'])->name('user.module');
        Route::post('users/bulk-update', [UserController::class, 'bulkUpdate'])->name('users.bulk-update');
        Route::post('users/{user}/toggle-active', [UserController::class, 'toggleActive'])->name('users.toggle-active');
        Route::resource('users', UserController::class)->except('destroy');
        // Roles and permissions are deactivated (only when nobody uses them), never deleted.
        Route::post('roles/{role}/toggle-active', [RoleController::class, 'toggleActive'])->name('roles.toggle-active');
        Route::post('permissions/{permission}/toggle-active', [PermissionController::class, 'toggleActive'])->name('permissions.toggle-active');
        Route::resource('roles', RoleController::class)->except('destroy');
        Route::resource('permissions', PermissionController::class)->except('destroy');
    });
    // Old addresses (bookmarks, e-mails) keep working.
    Route::get('settings/{area}/{path?}', fn (string $area, string $path = '') => redirect(url(rtrim("settings/user-module/{$area}/{$path}", '/')), 301))
        ->whereIn('area', ['users', 'roles', 'permissions'])->where('path', '.*')->name('user-module.legacy');

    // Updated route to point to the ReportController's method
    Route::get('reports/deposit-advances-reports-branch', [ReportController::class, 'depositadvancesregionPositionReport'])->name('reports.deposit-advances-reports-branch');
    Route::get('reports/deposit-advances-reports-region', [ReportController::class, 'depositadvancesPositionReport'])->name('reports.deposit-advances-reports-region');
    Route::get('reports/accounts-branchwise-reports', [ReportController::class, 'accountsbranchwisePositionReport'])->name('reports.accounts-branchwise-reports');
    // AKSIC reports: a hub of cards, then one route + one permission per report (App\Support\AksicReports).
    Route::get('reports/aksic', [AksicMarkupReportController::class, 'hub'])->name('reports.aksic.index');
    foreach (AksicReports::REPORTS as $key => $aksicReport) {
        $route = match (true) {
            isset($aksicReport['programme']) => Route::get("reports/aksic/{$key}", [AksicProgrammeController::class, 'status']),
            isset($aksicReport['number']) => Route::get("reports/aksic/{$key}", [AksicMarkupReportController::class, 'show'])->defaults('report', $key),
            isset($aksicReport['ledger']) => Route::get("reports/aksic/{$key}", [AksicLedgerController::class, 'report'])->defaults('report', $aksicReport['ledger']),
            default => Route::get("reports/aksic/{$key}", [ReportController::class, 'aksicRulesReport']),
        };
        $route->middleware('role_or_permission:'.$aksicReport['permission'])->name(AksicReports::route($key));

        if (isset($aksicReport['programme'])) {
            Route::get("reports/aksic/{$key}/export", [AksicProgrammeController::class, 'export'])
                ->middleware('role_or_permission:'.$aksicReport['permission'])
                ->name(AksicReports::route($key).'.export');
        }

        if (isset($aksicReport['number'])) {
            Route::get("reports/aksic/{$key}/export/{format}", [AksicMarkupReportController::class, 'export'])
                ->defaults('report', $key)
                ->whereIn('format', ['pdf', 'xlsx'])
                ->middleware('role_or_permission:'.$aksicReport['permission'])
                ->name(AksicReports::route($key).'.export');
        }
    }
    // Old addresses keep working (bookmarks, links in e-mails).
    Route::get('reports/aksic-rules-report', fn () => redirect()->route(AksicReports::route('rules-loans'), request()->query()))->name('reports.aksic-rules-report');
    Route::get('reports/aksic-markup/{any?}', fn () => redirect()->route('reports.aksic.index'))->where('any', '.*')->name('reports.aksic-markup');

    Route::get('reports/accounts-regionwise-reports', [ReportController::class, 'accountsregionwisePositionReport'])->name('reports.accounts-regionwise-reports');
    Route::get('/workspace/aksic-2025', [AksicApplicationController::class, 'index'])->name('aksic-applications.index');
    Route::post('/workspace/aksic-2025/sync', [AksicApplicationController::class, 'syncApplications'])->name('aksic-applications.sync');
    Route::get('/workspace/aksic-2025/{aksicApplication}', [AksicApplicationController::class, 'show'])->name('aksic-applications.show');
    Route::get('/workspace/aksic-2025/{aksicApplication}/pdf', [AksicApplicationController::class, 'downloadPdf'])->name('aksic-applications.pdf');
    Route::post('/workspace/aksic-2025/{aksicApplication}/status-update', [AksicApplicationController::class, 'updateStatus'])->name('aksic-applications.update-status');
    // Route::resource('/workspace/complaints', ComplaintController::class);
    // Additional complaint-specific routes (placed BEFORE resource to avoid conflicts with {complaint} wildcard)
    Route::prefix('workspace/complaints')->name('complaints.')->group(function () {
        // Analytics and reporting (must come before resource show route so 'analytics' isn't treated as an ID)
        Route::get('analytics', [ComplaintController::class, 'analytics'])->name('analytics');
        Route::get('analytics-data', [ComplaintController::class, 'analyticsData'])->name('analytics-data');
        // Export functionality
        Route::get('export', [ComplaintController::class, 'export'])->name('export');
        // Full JSON data snapshot for a single complaint (all related tables)
        Route::get('{complaint}/full', [ComplaintController::class, 'fullData'])->name('full');
        // Bulk operations
        Route::post('bulk-update-status', [ComplaintController::class, 'bulkUpdateStatus'])->name('bulk-update-status');
        Route::post('bulk-assign', [ComplaintController::class, 'bulkAssign'])->name('bulk-assign');
        Route::post('bulk-update', [ComplaintController::class, 'bulkUpdate'])->name('bulk-update');
        // Attachments (dedicated upload endpoint)
        Route::post('{complaint}/attachments', [ComplaintController::class, 'addAttachments'])->name('add-attachments');
        Route::get('attachments/{attachment}/download', [ComplaintController::class, 'downloadAttachment'])->name('download-attachment');
        Route::delete('attachments/{attachment}', [ComplaintController::class, 'deleteAttachment'])->name('delete-attachment');
        // Comment management
        Route::post('{complaint}/comments', [ComplaintController::class, 'addComment'])->name('add-comment');
        // Escalation management
        Route::post('{complaint}/escalate', [ComplaintController::class, 'escalate'])->name('escalate');
        // Watcher management
        Route::post('{complaint}/watchers', [ComplaintController::class, 'updateWatchers'])->name('update-watchers');
        // Customer satisfaction
        Route::post('{complaint}/satisfaction', [ComplaintController::class, 'updateSatisfactionScore'])->name('update-satisfaction');
    });

    // Core complaints resource with numeric constraint to prevent capturing 'analytics'
    Route::resource('workspace/complaints', ComplaintController::class); // allow UUIDs

    Route::patch('/complaints/{complaint}/status', [ComplaintController::class, 'updateStatus'])->name('complaints.update-status');
    Route::get('/complaints/attachments/{attachment}/download', [ComplaintAttachmentController::class, 'download'])->name('complaints.attachments.download');
    Route::resource('settings/user-module/managers', ManagerController::class);

    Route::resource('/settings/categories', CategoryController::class);
    Route::resource('/settings/file-categories', FileCategoryController::class)->except(['show']);
    Route::post('/workspace/file-management-systems/{fileManagementSystem}/submit', [FileManagementSystemController::class, 'submit'])->name('file-management-systems.submit');
    Route::post('/workspace/file-management-systems/{fileManagementSystem}/approve', [FileManagementSystemController::class, 'approve'])->name('file-management-systems.approve');
    Route::post('/workspace/file-management-systems/{fileManagementSystem}/reject', [FileManagementSystemController::class, 'reject'])->name('file-management-systems.reject');
    Route::post('/workspace/file-management-systems/{fileManagementSystem}/unlock', [FileManagementSystemController::class, 'unlock'])->name('file-management-systems.unlock');
    Route::get('/workspace/file-management-systems/{fileManagementSystem}/pages/{media}', [FileManagementSystemController::class, 'page'])->name('file-management-systems.pages.show');
    Route::get('/workspace/file-management-systems/{fileManagementSystem}/transfer', [FileManagementSystemController::class, 'transfer'])->name('file-management-systems.transfer');
    Route::post('/workspace/file-management-systems/{fileManagementSystem}/transfer', [FileManagementSystemController::class, 'storeTransfer'])->name('file-management-systems.transfers.store');
    Route::patch('/workspace/file-management-systems/{fileManagementSystem}/transfers/{transfer}', [FileManagementSystemController::class, 'decideTransfer'])->name('file-management-systems.transfers.decide');
    Route::get('/workspace/file-management-systems/{fileManagementSystem}/archive', [FileManagementSystemController::class, 'archiveForm'])->name('file-management-systems.archive-form');
    Route::post('/workspace/file-management-systems/{fileManagementSystem}/archive', [FileManagementSystemController::class, 'storeArchive'])->name('file-management-systems.archive');
    Route::post('/workspace/file-management-systems/{fileManagementSystem}/unarchive', [FileManagementSystemController::class, 'removeFromBox'])->name('file-management-systems.unarchive');
    Route::get('/workspace/boxes', [FileManagementSystemController::class, 'boxesList'])->name('file-management-systems.boxes');
    Route::get('/workspace/boxes/create', [FileManagementSystemController::class, 'createBox'])->name('file-management-systems.boxes.create');
    Route::post('/workspace/boxes', [FileManagementSystemController::class, 'storeBox'])->name('file-management-systems.boxes.store');
    Route::match(['get', 'post'], '/workspace/file-management-systems/export/csv', [FileManagementSystemController::class, 'exportCsv'])->name('file-management-systems.export-csv');
    Route::match(['get', 'post'], '/workspace/file-management-systems/export/zip', [FileManagementSystemController::class, 'exportZip'])->name('file-management-systems.export-zip');
    Route::resource('/workspace/file-management-systems', FileManagementSystemController::class);
    Route::delete('/workspace/file-management-systems/{fileManagementSystem}/media/{media}', [FileManagementSystemController::class, 'destroyMedia'])->name('file-management-systems.media.destroy');

    // BAJK Account Opening Form (AOF) -- one wizard for both printed forms
    // (Individual/Joint/Sole Proprietor and Government/Company/NGO).
    Route::prefix('workspace/account-openings')->name('account-openings.')->group(function () {
        Route::get('/', [AccountOpeningController::class, 'index'])->name('index');
        Route::get('/create', [AccountOpeningController::class, 'create'])->name('create');
        Route::post('/', [AccountOpeningController::class, 'store'])->name('store');
        Route::get('/customers/search', [AccountOpeningController::class, 'searchCustomers'])->name('customers.search');
        Route::get('/analytics/{edition?}', AccountOpeningAnalyticsController::class)->whereIn('edition', ['new', 'old'])->name('analytics');
        Route::get('/inbox', [AccountOpeningInboxController::class, 'index'])->name('inbox');
        Route::get('/desk', [AccountOpeningDeskBoardController::class, 'board'])->name('desk.board');
        Route::post('/desk/reassign', [AccountOpeningDeskBoardController::class, 'reassign'])->name('desk.reassign');
        Route::post('/desk/push', [AccountOpeningDeskBoardController::class, 'push'])->name('desk.push');
        Route::get('/desk/members', [AccountOpeningDeskBoardController::class, 'members'])->name('desk.members');
        Route::post('/desk/members', [AccountOpeningDeskBoardController::class, 'storeMember'])->name('desk.members.store');
        Route::post('/desk/members/{member}/toggle', [AccountOpeningDeskBoardController::class, 'toggleMember'])->name('desk.members.toggle');
        Route::get('/reviews', [AccountOpeningReviewController::class, 'inbox'])->name('reviews.inbox');
        Route::get('/{accountOpeningRequest}', [AccountOpeningController::class, 'show'])->name('show');
        Route::get('/{accountOpeningRequest}/print', [AccountOpeningController::class, 'print'])->name('print');
        Route::post('/{accountOpeningRequest}/print/record', [AccountOpeningController::class, 'recordPrint'])->name('print.record');
        // Customer files of a new form (photograph, signatures, documents): behind login, for those who see the form.
        Route::get('/{accountOpeningRequest}/files', [AccountOpeningFileController::class, 'show'])->name('files.show');
        Route::get('/{accountOpeningRequest}/paper', [PaperAccountOpeningController::class, 'edit'])->name('paper.edit');
        Route::put('/{accountOpeningRequest}/paper', [PaperAccountOpeningController::class, 'update'])->name('paper.update');
        Route::post('/{accountOpeningRequest}/paper/uploads', [PaperAccountOpeningUploadController::class, 'store'])->name('paper.uploads.store');
        Route::get('/{accountOpeningRequest}/paper/uploads/{media}', [PaperAccountOpeningUploadController::class, 'show'])->name('paper.uploads.show');
        Route::delete('/{accountOpeningRequest}/paper/uploads/{media}', [PaperAccountOpeningUploadController::class, 'destroy'])->name('paper.uploads.destroy');
        Route::get('/{accountOpeningRequest}/steps/{step}', [AccountOpeningController::class, 'editStep'])->name('steps.edit');
        Route::put('/{accountOpeningRequest}/steps/{step}', [AccountOpeningController::class, 'updateStep'])->name('steps.update');
        Route::put('/{accountOpeningRequest}/start-details', [AccountOpeningController::class, 'updateStartDetails'])->name('start-details.update');
        Route::post('/{accountOpeningRequest}/submit', [AccountOpeningController::class, 'submit'])->name('submit');
        // Workflow (Settings > Workflows): pick, reassign, risk category, any action of the current stage, reopen.
        Route::post('/{accountOpeningRequest}/workflow/pick', [AccountOpeningWorkflowActionController::class, 'pick'])->name('workflow.pick');
        Route::post('/{accountOpeningRequest}/workflow/reassign', [AccountOpeningWorkflowActionController::class, 'reassign'])->name('workflow.reassign');
        Route::post('/{accountOpeningRequest}/workflow/risk-category', [AccountOpeningWorkflowActionController::class, 'riskCategory'])->name('workflow.risk-category');
        Route::post('/{accountOpeningRequest}/workflow/{transition}', [AccountOpeningWorkflowActionController::class, 'perform'])->whereNumber('transition')->name('workflow.perform');
        Route::post('/{accountOpeningRequest}/reopen', [AccountOpeningWorkflowActionController::class, 'reopen'])->name('reopen');
        // Field observations: raised at the desk / Compliance / desk manager, answered by the branch, closed or reopened.
        Route::post('/{accountOpeningRequest}/observations', [AccountOpeningObservationController::class, 'store'])->name('observations.store');
        Route::put('/{accountOpeningRequest}/observations/{observation}', [AccountOpeningObservationController::class, 'update'])->whereNumber('observation')->name('observations.update');
        Route::delete('/{accountOpeningRequest}/observations/{observation}', [AccountOpeningObservationController::class, 'destroy'])->whereNumber('observation')->name('observations.destroy');
        Route::post('/{accountOpeningRequest}/observations/{observation}/reply', [AccountOpeningObservationController::class, 'reply'])->whereNumber('observation')->name('observations.reply');
        Route::post('/{accountOpeningRequest}/observations/{observation}/close', [AccountOpeningObservationController::class, 'close'])->whereNumber('observation')->name('observations.close');
        Route::post('/{accountOpeningRequest}/observations/{observation}/reopen', [AccountOpeningObservationController::class, 'reopen'])->whereNumber('observation')->name('observations.reopen');
        Route::get('/{accountOpeningRequest}/observations/attachments/{media}', [AccountOpeningObservationController::class, 'attachment'])->whereNumber('media')->name('observations.attachment');
        Route::post('/{accountOpeningRequest}/core-banking', [AccountOpeningCoreBankingController::class, 'push'])->name('core-banking.push');
        Route::get('/{accountOpeningRequest}/core-banking/payload', [AccountOpeningCoreBankingController::class, 'payload'])->name('core-banking.payload');
        // Review referrals (send to Compliance / Risk ...) and field-level comments.
        Route::post('/{accountOpeningRequest}/referrals', [AccountOpeningReviewController::class, 'refer'])->name('referrals.store');
        Route::post('/{accountOpeningRequest}/referrals/{referral}/forward', [AccountOpeningReviewController::class, 'forward'])->name('referrals.forward');
        Route::post('/{accountOpeningRequest}/referrals/{referral}/return', [AccountOpeningReviewController::class, 'returnBack'])->name('referrals.return');
        Route::post('/{accountOpeningRequest}/referrals/{referral}/recall', [AccountOpeningReviewController::class, 'recall'])->name('referrals.recall');
        Route::get('/{accountOpeningRequest}/comments', [AccountOpeningReviewController::class, 'comments'])->name('comments.index');
        Route::post('/{accountOpeningRequest}/comments', [AccountOpeningReviewController::class, 'saveComment'])->middleware('throttle:120,1')->name('comments.save');
        Route::delete('/{accountOpeningRequest}/comments/{comment}', [AccountOpeningReviewController::class, 'deleteComment'])->name('comments.destroy');
        Route::post('/{accountOpeningRequest}/comments/submit', [AccountOpeningReviewController::class, 'submitComments'])->name('comments.submit');
        Route::post('/{accountOpeningRequest}/comments/{comment}/resolve', [AccountOpeningReviewController::class, 'resolveComment'])->name('comments.resolve');
        Route::delete('/{accountOpeningRequest}', [AccountOpeningController::class, 'destroy'])->name('destroy');
    });

    Route::get('workspace/aksic-template', [AksicController::class, 'downloadTemplate'])->name('aksic.template');
    Route::post('workspace/aksic-import', [AksicController::class, 'import'])->name('aksic.import');
    Route::get('workspace/aksic-imports', [AksicImportController::class, 'index'])->name('aksic-imports.index');
    Route::get('workspace/aksic-imports/{aksicImport}', [AksicImportController::class, 'show'])->name('aksic-imports.show');
    Route::get('workspace/aksic-imports/{aksicImport}/status', [AksicImportController::class, 'status'])->name('aksic-imports.status');
    Route::post('workspace/aksic-imports/{aksicImport}/retry', [AksicImportController::class, 'retry'])->name('aksic-imports.retry');
    Route::get('workspace/aksic-imports/{aksicImport}/errors', [AksicImportController::class, 'errors'])->name('aksic-imports.errors');
    Route::post('workspace/aksic/{aksic}/approve', [AksicController::class, 'approve'])->name('aksic.approve');
    Route::post('workspace/aksic-bulk', [AksicController::class, 'bulk'])->name('aksic.bulk');
    // AKSIC markup budget (allocation sheet): position, versions, enhance/reduce with ledger.
    Route::prefix('workspace/aksic-budgets')->name('aksic-budgets.')->group(function () {
        Route::get('/', [AksicBudgetController::class, 'index'])->name('index');
        Route::get('/create', [AksicBudgetController::class, 'create'])->name('create');
        Route::post('/', [AksicBudgetController::class, 'store'])->name('store');
        Route::get('/{aksicBudget}', [AksicBudgetController::class, 'show'])->name('show');
        Route::get('/{aksicBudget}/edit', [AksicBudgetController::class, 'edit'])->name('edit');
        Route::put('/{aksicBudget}', [AksicBudgetController::class, 'update'])->name('update');
        Route::post('/{aksicBudget}/activate', [AksicBudgetController::class, 'activate'])->name('activate');
        Route::post('/{aksicBudget}/redistribute', [AksicBudgetController::class, 'redistribute'])->name('redistribute');
        Route::post('/{aksicBudget}/allocations/{allocation}/revise', [AksicBudgetController::class, 'revise'])->name('revise');
    });

    // AKSIC claim lodging + District / Region / Branch / Gender MIS (Portal Change #5).
    Route::prefix('workspace/aksic-claims')->name('aksic-claims.')->group(function () {
        Route::get('/', [AksicClaimController::class, 'index'])->name('index');
        Route::get('/create', [AksicClaimController::class, 'create'])->name('create');
        Route::post('/', [AksicClaimController::class, 'store'])->name('store');
        Route::get('/{aksicClaim}', [AksicClaimController::class, 'show'])->name('show');
        Route::post('/{aksicClaim}/status', [AksicClaimController::class, 'updateStatus'])->name('status');
        Route::delete('/{aksicClaim}', [AksicClaimController::class, 'destroy'])->name('destroy');
    });
    // AKSIC ledger for claimed cases (issue #238): per-case ledger, customer repayments, schedule reports.
    Route::get('workspace/aksic/{aksic}/ledger', [AksicLedgerController::class, 'show'])->name('aksic-ledger.show');
    Route::get('workspace/aksic/{aksic}/ledger/print', [AksicLedgerController::class, 'print'])->name('aksic-ledger.print');
    Route::get('workspace/aksic/{aksic}/ledger/export', [AksicLedgerController::class, 'export'])->name('aksic-ledger.export');
    Route::post('workspace/aksic/{aksic}/repayments', [AksicLedgerController::class, 'storeRepayment'])->name('aksic-ledger.repayments.store');
    Route::delete('workspace/aksic/{aksic}/repayments/{repayment}', [AksicLedgerController::class, 'destroyRepayment'])->name('aksic-ledger.repayments.destroy');
    Route::get('workspace/aksic-repayments/template', [AksicLedgerController::class, 'repaymentTemplate'])->name('aksic-ledger.repayments.template');
    Route::post('workspace/aksic-repayments/import', [AksicLedgerController::class, 'importRepayments'])->name('aksic-ledger.repayments.import');
    Route::get('workspace/aksic-ledger/{report}', fn (string $report) => redirect()->route(AksicReports::route(AksicReports::keyForLedger($report)), request()->query()))
        ->whereIn('report', ['upcoming', 'overdue', 'reconciliation'])->name('aksic-ledger.report');
    // Printable AKSIC loan case sheet + repayment schedule (standalone document view).
    Route::get('workspace/aksic-export', [AksicController::class, 'export'])->name('aksic.export');
    Route::post('workspace/aksic-demo-data', [AksicController::class, 'demoData'])->name('aksic.demo-data'); // local only
    Route::get('workspace/aksic/{aksic}/print', [AksicController::class, 'print'])->name('aksic.print');
    Route::get('guides', [HelpController::class, 'index'])->name('help.index');
    Route::get('guides/{guide}', [HelpController::class, 'show'])->name('help.show');
    Route::get('guides/{guide}/topics', [HelpController::class, 'topics'])->name('help.topics');
    Route::get('workspace/aksic-help', fn () => view('aksics.help'))->middleware('role_or_permission:view aksics')->name('aksic.help');
    Route::resource('workspace/aksic', AksicController::class)->names('aksic');
    Route::resource('workspace/aksic-rules', AksicRuleController::class)->parameters(['aksic-rules' => 'aksic_rule'])->names('aksic-rules');
    // Employee Resources
    Route::resource('workspace/employee-resources', EmployeeResourceController::class)->names('employee_resources');
    // ComplaintStatusType Routes
    Route::prefix('complaint-status-types')->name('complaint-status-types.')->group(function () {
        Route::get('/', [ComplaintStatusTypeController::class, 'index'])->name('index');
        Route::get('/create', [ComplaintStatusTypeController::class, 'create'])->name('create');
        Route::post('/', [ComplaintStatusTypeController::class, 'store'])->name('store');
        Route::get('/{complaintStatusType}', [ComplaintStatusTypeController::class, 'show'])->name('show');
        Route::get('/{complaintStatusType}/edit', [ComplaintStatusTypeController::class, 'edit'])->name('edit');
        Route::put('/{complaintStatusType}', [ComplaintStatusTypeController::class, 'update'])->name('update');
        Route::delete('/{complaintStatusType}', [ComplaintStatusTypeController::class, 'destroy'])->name('destroy');
    });

    Route::middleware('auth')->group(function () {
        // Download private files by path
        Route::get('/download/{path}', [DownloadController::class, 'download'])->where('path', '.*')->name('file.download');
        // Stream/view files inline
        Route::get('/view/{path}', [DownloadController::class, 'view'])->where('path', '.*')->name('file.view');
    });

});

// TEMPORARY one-off route to run config:clear, migrate, storage:link and optimize:clear from the browser on a server without shell
// access. It answers 404 unless RUN_ARTISAN_KEY is set in .env and the key in the URL matches. Remove this route, the
// 'artisan_runner_key' line in config/app.php and RUN_ARTISAN_KEY from .env once it has been used.
Route::get('/run-artisan/{key}', function (string $key) {
    $expected = (string) config('app.artisan_runner_key');

    abort_unless($expected !== '' && hash_equals($expected, $key), 404);

    set_time_limit(0);
    $output = [];

    foreach (['config:clear', 'migrate --force', 'storage:link --force', 'config:clear', 'optimize:clear'] as $command) {
        Artisan::call($command);
        $output[] = '$ php artisan '.$command."\n".Artisan::output();
    }

    return response(implode("\n", $output), 200, ['Content-Type' => 'text/plain']);
});
