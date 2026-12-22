<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Exceptions\WorkflowException;
use App\Models\AccountOpeningRequest;
use App\Models\RiskCategory;
use App\Models\User;
use App\Models\WorkflowInstance;
use App\Models\WorkflowTransition;
use App\Services\AccountOpeningWorkflow;
use App\Services\Workflow\ActorResolver;
use App\Services\Workflow\Subjects\AccountOpeningSubject;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

/**
 * The workflow actions on one account opening request: take an action (approve, return, decline, observe, send to
 * Compliance, push ...), pick a case from a desk queue, reassign it (Operations Manager), set the risk category (desk
 * officer) and reopen a declined request (super admin). The engine checks who may do what; every refusal comes back as
 * a message on the request page.
 */
class AccountOpeningWorkflowActionController extends Controller implements HasMiddleware
{
    public function __construct(private readonly AccountOpeningWorkflow $workflow) {}

    public static function middleware(): array
    {
        return [
            new Middleware('permission:view account openings'),
            new Middleware('permission:work account opening desk|manage account opening desk|review account opening compliance', only: ['pick']),
            new Middleware('permission:manage account opening desk', only: ['reassign']),
            new Middleware('permission:work account opening desk', only: ['riskCategory']),
        ];
    }

    public function perform(Request $request, AccountOpeningRequest $accountOpeningRequest, WorkflowTransition $transition): RedirectResponse
    {
        $this->authorizeVisibility($accountOpeningRequest, $request->user());

        if (in_array($transition->action, ['submit', 'resubmit'], true)) {
            return redirect()->route('account-openings.show', $accountOpeningRequest)->with('error', 'Use the Submit button: it checks the form is complete first.');
        }

        $input = $request->validate([
            'reason' => [$transition->requires_reason ? 'required' : 'nullable', 'string', 'max:2000'],
            'note' => ['nullable', 'string', 'max:2000'],
            'form_version' => ['nullable', 'integer'],
        ], ['reason.required' => 'Please give a reason.']);
        $formVersion = isset($input['form_version']) ? (int) $input['form_version'] : null;
        unset($input['form_version']);

        $done = false;
        $response = $this->run($accountOpeningRequest, $transition->label.' done.', function () use ($accountOpeningRequest, $request, $transition, $formVersion, $input, &$done): void {
            $this->workflow->performFromPage($accountOpeningRequest, $request->user(), $transition, $formVersion, $input);
            $done = true;
        });

        $unstaffed = $done ? $this->unstaffedDeskWarning($accountOpeningRequest->fresh()) : null;

        return $unstaffed === null ? $response : $response->with('warning', $unstaffed);
    }

    public function pick(Request $request, AccountOpeningRequest $accountOpeningRequest): RedirectResponse
    {
        $this->authorizeVisibility($accountOpeningRequest, $request->user());

        return $this->run($accountOpeningRequest, 'The case is yours now.', function () use ($request, $accountOpeningRequest): void {
            $this->workflow->engine()->pick($this->instance($accountOpeningRequest), $request->user());
        });
    }

    public function reassign(Request $request, AccountOpeningRequest $accountOpeningRequest): RedirectResponse
    {
        $this->authorizeVisibility($accountOpeningRequest, $request->user());

        $data = $request->validate([
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'reason' => ['required', 'string', 'max:2000'],
        ], ['reason.required' => 'Please give the reason for reassigning.']);
        $to = isset($data['user_id']) ? User::query()->find($data['user_id']) : null;

        return $this->run($accountOpeningRequest, $to ? "Reassigned to {$to->name}." : 'Put back in the open queue.', function () use ($request, $accountOpeningRequest, $to, $data): void {
            $this->workflow->engine()->reassign($this->instance($accountOpeningRequest), $request->user(), $to, $data['reason']);
        });
    }

    public function riskCategory(Request $request, AccountOpeningRequest $accountOpeningRequest): RedirectResponse
    {
        $this->authorizeVisibility($accountOpeningRequest, $request->user());

        $data = $request->validate([
            'risk_category_id' => ['required', 'integer', 'exists:risk_categories,id'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);
        $category = RiskCategory::query()->findOrFail($data['risk_category_id']);

        return $this->run($accountOpeningRequest, "Risk category set to {$category->name}.", function () use ($request, $accountOpeningRequest, $category, $data): void {
            app(AccountOpeningSubject::class)->setRiskCategory($accountOpeningRequest, $request->user(), $category, $data['note'] ?? null);
        });
    }

    public function reopen(Request $request, AccountOpeningRequest $accountOpeningRequest): RedirectResponse
    {
        $this->authorizeVisibility($accountOpeningRequest, $request->user());
        abort_unless($this->workflow->isSuperAdmin($request->user()), 403);

        $reason = $request->validate(['reason' => ['required', 'string', 'max:2000']], [
            'reason.required' => 'Please give the reason for reopening this request.',
        ])['reason'];

        return $this->run($accountOpeningRequest, 'Request reopened and sent back to the inputter.', function () use ($request, $accountOpeningRequest, $reason): void {
            $this->workflow->reopen($accountOpeningRequest, $request->user(), $reason);
        });
    }

    private function instance(AccountOpeningRequest $accountOpeningRequest): WorkflowInstance
    {
        return $this->workflow->instance($accountOpeningRequest) ?? throw new WorkflowException('This request is not in the workflow.');
    }

    private function run(AccountOpeningRequest $accountOpeningRequest, string $success, Closure $action): RedirectResponse
    {
        try {
            $action();
        } catch (WorkflowException $exception) {
            return redirect()->route('account-openings.show', $accountOpeningRequest)->with('error', $exception->getMessage());
        }

        return redirect()->route('account-openings.show', $accountOpeningRequest)->with('success', $success);
    }

    /** Issue #353: the action went through, but the case now waits at a desk nobody can pick it from. */
    private function unstaffedDeskWarning(AccountOpeningRequest $accountOpeningRequest): ?string
    {
        $instance = $this->workflow->instance($accountOpeningRequest);
        if ($instance === null || ! app(ActorResolver::class)->waitsAtUnstaffedDesk($instance)) {
            return null;
        }

        $region = $instance->stage?->scope === 'region_desk' ? ' of '.($accountOpeningRequest->branch?->region?->name ?? 'this region') : '';

        return "Nobody works the {$instance->stage?->name} desk{$region} right now, so nobody can pick this form up. The Operations Managers have been told.";
    }

    private function authorizeVisibility(AccountOpeningRequest $accountOpeningRequest, User $user): void
    {
        abort_unless(AccountOpeningRequest::visibleTo($user)->whereKey($accountOpeningRequest->id)->exists(), 404);
    }
}
