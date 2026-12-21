<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\AccountOpeningWorkflowException;
use App\Exceptions\WorkflowException;
use App\Models\AccountOpeningHistory;
use App\Models\AccountOpeningRequest;
use App\Models\User;
use App\Models\WorkflowEvent;
use App\Models\WorkflowInstance;
use App\Models\WorkflowTransition;
use App\Services\Workflow\WorkflowEngine;
use App\Support\AccountOpeningSnapshot;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Account openings on the workflow engine (the "AOF standard" route, Settings > Workflows):
 *
 *   inputter -> branch checker -> Regional Officer desk (-> Compliance when the desk sends it)
 *     -> Operations Manager -> core banking -> completed
 *
 * with returns, declines and field observations that travel down to the branch and back up. This class is the
 * account-opening face of the engine: it starts cases, runs actions by name, writes the audit trail (every step save,
 * print and core banking hand-off) and answers the questions the screens ask (editable? on hold? which stage?).
 */
final class AccountOpeningWorkflow
{
    /** The mirrored statuses, in order, with their labels. */
    public const STATUS_LABELS = [
        'draft' => 'Draft',
        'submitted' => 'With branch checker',
        'under_review' => 'Under review',
        'approved' => 'Approved',
        'rejected' => 'Returned to inputter',
        'declined' => 'Declined',
    ];

    public function __construct(private readonly WorkflowEngine $engine) {}

    public static function statusLabel(?string $status): string
    {
        return self::STATUS_LABELS[$status] ?? Str::headline((string) $status);
    }

    public function engine(): WorkflowEngine
    {
        return $this->engine;
    }

    public function isSuperAdmin(User $user): bool
    {
        return $user->is_super_admin === 'Yes' || $user->hasRole('super-admin');
    }

    /** Puts a new request at the inputter stage. Only an inputter (or a super admin) can start one. */
    public function start(AccountOpeningRequest $request, User $user): WorkflowInstance
    {
        try {
            $instance = $this->engine->start($request, $user);
        } catch (WorkflowException $exception) {
            throw new AccountOpeningWorkflowException($exception->getMessage(), previous: $exception);
        }

        $request->forceFill(['workflow_instance_id' => $instance->id, 'created_by' => $request->created_by ?? $user->id])->save();

        return $instance;
    }

    public function instance(AccountOpeningRequest $request): ?WorkflowInstance
    {
        $instance = $this->engine->instanceFor($request);
        $instance?->setRelation('subject', $request);

        return $instance;
    }

    /** The current stage key (maker, branch_check, desk_review ...), "completed" or "declined"; null outside the workflow. */
    public function reviewStage(AccountOpeningRequest $request): ?string
    {
        return $this->instance($request)?->stageKey();
    }

    /**
     * @return Collection<int, WorkflowTransition>
     */
    public function availableActions(AccountOpeningRequest $request, User $user): Collection
    {
        $instance = $this->instance($request);

        return $instance === null ? collect() : $this->engine->availableActions($instance, $user);
    }

    /**
     * Run an action by name for this user (submit, approve, return, decline, observe ...).
     *
     * @param  array{reason?: string|null, note?: string|null}  $input
     */
    public function perform(AccountOpeningRequest $request, User $user, string $action, array $input = []): WorkflowInstance
    {
        $instance = $this->instance($request) ?? throw new AccountOpeningWorkflowException('This request is not in the workflow.');
        $transition = $this->engine->availableActions($instance, $user)->firstWhere('action', $action);

        if ($transition === null) {
            $this->assertNotOnHold($request);

            throw new AccountOpeningWorkflowException('You cannot '.Str::lower(WorkflowTransition::ACTIONS[$action] ?? $action).' this request now. It is with '.($instance->stage?->name ?? 'another stage').'.');
        }

        try {
            return $this->engine->perform($instance, $transition->id, $user, $input);
        } catch (WorkflowException $exception) {
            throw $exception instanceof AccountOpeningWorkflowException ? $exception : new AccountOpeningWorkflowException($exception->getMessage(), previous: $exception);
        }
    }

    /** The events that change what a reviewer decides on: the form's data, its stage or its risk category. */
    private const FORM_CHANGES = ['started', 'step_saved', 'transition', 'category_set', 'reopened', 'version_moved'];

    /**
     * Which version of the form a page shows: the number of the last event that changed it. Views, prints, comments and
     * picking do not count, so they never make an open page out of date.
     */
    public function formVersion(WorkflowInstance $instance): int
    {
        return (int) WorkflowEvent::query()->where('instance_id', $instance->id)->whereIn('event', self::FORM_CHANGES)->max('id');
    }

    /**
     * An action clicked on the request page (issue #336). It is refused when the form has changed since that page was
     * opened, or when the button belongs to another stage, so nobody approves data they have not seen.
     *
     * @param  array{reason?: string|null, note?: string|null}  $input
     */
    public function performFromPage(AccountOpeningRequest $request, User $user, WorkflowTransition $transition, ?int $formVersion, array $input = []): WorkflowInstance
    {
        return DB::transaction(function () use ($request, $user, $transition, $formVersion, $input): WorkflowInstance {
            $instance = $this->instance($request) ?? throw new AccountOpeningWorkflowException('This request is not in the workflow.');
            $locked = WorkflowInstance::query()->lockForUpdate()->findOrFail($instance->id);

            // Not theirs to act on any more (or never was): the usual message says where the form is now.
            $canAct = $this->engine->availableActions($locked, $user)->contains('action', $transition->action);
            if ($canAct && ((int) $transition->from_stage_id !== (int) $locked->current_stage_id || $formVersion !== $this->formVersion($locked))) {
                throw new AccountOpeningWorkflowException('This form has changed since you opened it. Check it again below, then choose your action.');
            }

            return $this->perform($request, $user, $transition->action, $input);
        });
    }

    /**
     * The inputter's submit: "submit" at the start, "resubmit" after a data change asked for by observations.
     *
     * A resubmission (issue #329) carries the inputter's remarks, what they corrected, saved as the event's reason. They
     * are required when the version's "resubmit" step requires a reason (Settings > Workflows), on both ways back.
     */
    public function submit(AccountOpeningRequest $request, User $user, ?string $remarks = null): WorkflowInstance
    {
        $remarks = trim((string) $remarks);

        if ($remarks === '' && $this->resubmissionNeedsRemarks($request)) {
            throw new AccountOpeningWorkflowException('Write your remarks: what you corrected, for the branch checker.');
        }

        return $this->perform($request, $user, $this->reviewStage($request) === 'maker_correction' ? 'resubmit' : 'submit', $remarks === '' ? [] : ['reason' => $remarks]);
    }

    /**
     * Whether the inputter is sending the form again after it came back to them: returned by the branch checker (it is
     * at the start stage with a return behind it) or sent down for a data change (Inputter correction).
     */
    public function isResubmission(AccountOpeningRequest $request): bool
    {
        $stage = $this->reviewStage($request);

        return $stage === 'maker_correction' || ($stage === 'maker' && $request->return_count > 0);
    }

    /**
     * Whether a resubmission must carry remarks: the "resubmit" step of the case's workflow version requires a reason.
     * That one setting covers both ways back, so a return by the branch checker follows it too.
     */
    public function resubmissionNeedsRemarks(AccountOpeningRequest $request): bool
    {
        $instance = $this->instance($request);

        return $instance !== null && $this->isResubmission($request)
            && WorkflowTransition::query()->whereIn('from_stage_id', $instance->version->stages()->select('id'))
                ->where('action', 'resubmit')->where('requires_reason', true)->exists();
    }

    /**
     * The inputter's remarks on their last resubmission, while the form is with an approver; null when they wrote none.
     */
    public function lastResubmissionRemarks(AccountOpeningRequest $request): ?WorkflowEvent
    {
        $returnEvent = $request->lastReturnEvent;

        if (! $request->isResubmitted() || $returnEvent === null) {
            return null;
        }

        return WorkflowEvent::query()
            ->where('instance_id', $request->workflow_instance_id)
            ->where('event', 'transition')
            ->whereIn('action', ['submit', 'resubmit'])
            ->where('id', '>', $returnEvent->id)
            ->whereNotNull('reason')
            ->latest('id')
            ->first();
    }

    /** Whether this user may change the form now: the stage allows editing and the user can act in it. */
    public function canEdit(AccountOpeningRequest $request, User $user): bool
    {
        $instance = $this->instance($request);
        $stage = $instance?->stage;

        return $stage !== null && $stage->form_editable && $instance->isActive() && ! $request->hasOpenReferral()
            && app(Workflow\ActorResolver::class)->canActInStage($instance, $user, $stage);
    }

    /**
     * Stop an edit of a request that is locked or not with the inputter.
     */
    public function assertEditable(AccountOpeningRequest $request, ?User $user = null): void
    {
        $this->assertNotOnHold($request);

        if ($request->isLocked()) {
            throw new AccountOpeningWorkflowException($request->status === 'declined'
                ? 'This request was declined and is closed. Only a super admin can reopen it.'
                : 'This request is approved and locked.');
        }

        $stage = $this->instance($request)?->stage;
        if ($stage !== null && ! $stage->form_editable) {
            throw new AccountOpeningWorkflowException("This request has been submitted and is with {$stage->name}. It cannot be edited until it is sent back to the inputter.");
        }

        if ($stage === null && ! in_array($request->status, ['draft', 'rejected'], true)) {
            throw new AccountOpeningWorkflowException('This request has been submitted. It cannot be edited until it is returned to the inputter.');
        }

        if ($user !== null && $stage !== null && ! $this->canEdit($request, $user)) {
            throw new AccountOpeningWorkflowException("Only an inputter of {$request->branch?->code} can change this request.");
        }
    }

    /**
     * Stop any change while the request is with a reviewer (an open referral): it comes back first.
     */
    public function assertNotOnHold(AccountOpeningRequest $request): void
    {
        $referral = $request->openReferral();

        if ($referral !== null) {
            throw new AccountOpeningWorkflowException('This request is on hold: it is with '.$referral->recipientName().' for review. It can move on once it is returned or recalled.');
        }
    }

    /**
     * A super admin reopens a declined request: it goes back to the inputter, unlocked, with the reason recorded.
     */
    public function reopen(AccountOpeningRequest $request, User $user, string $reason): void
    {
        if (! $this->isSuperAdmin($user)) {
            throw new AccountOpeningWorkflowException('Only a super admin can reopen a declined request.');
        }

        $reason = trim($reason);
        if ($reason === '') {
            throw new AccountOpeningWorkflowException('Please give the reason for reopening this request.');
        }

        $instance = $this->instance($request);
        if ($instance === null || $instance->status !== 'declined') {
            throw new AccountOpeningWorkflowException('Only a declined request can be reopened. A completed one stays closed.');
        }

        DB::transaction(function () use ($request, $user, $reason, $instance): void {
            $request->forceFill(['locked_at' => null, 'unlocked_by' => $user->id, 'unlocked_at' => now(), 'unlock_reason' => $reason])->save();
            $this->engine->reopen($instance, 'maker', $user, $reason);
        });
    }

    /**
     * Write a print of the form to the audit trail and count it: the print window was opened for this copy.
     */
    public function recordPrint(AccountOpeningRequest $request, User $user): void
    {
        $copy = (int) $request->print_count + 1;

        $request->forceFill(['print_count' => $copy, 'last_printed_at' => now(), 'last_printed_by' => $user->id])->saveQuietly();

        $this->record($request, 'printed', $user, note: 'Print window opened (copy '.$copy.') while '.self::statusLabel($request->status).'.');
    }

    /**
     * Run a step save and write what it changed (old -> new) to the audit trail.
     */
    public function trackStep(AccountOpeningRequest $request, string $step, User $user, Closure $save): void
    {
        $before = AccountOpeningSnapshot::capture($request);

        $save();

        $changes = AccountOpeningSnapshot::diff($before, AccountOpeningSnapshot::capture($request));

        if ($changes !== []) {
            $this->record($request, 'step_saved', $user, $step, $changes, stage: $this->reviewStage($request) ?? 'maker');
        }
    }

    /**
     * Append one entry to the request's audit trail (the workflow events). A request that is not in the workflow yet
     * (made before it) writes to its earlier history instead.
     *
     * @param  array<string, array{old: string|null, new: string|null}>|null  $changes
     */
    public function record(AccountOpeningRequest $request, string $event, ?User $user, ?string $step = null, ?array $changes = null, ?string $note = null, ?string $fromStatus = null, ?string $toStatus = null, ?string $stage = null): WorkflowEvent|AccountOpeningHistory
    {
        $instance = $this->instance($request);

        if ($instance === null) {
            $httpRequest = app()->bound('request') ? request() : null;

            return $request->histories()->create([
                'event' => $event, 'step' => $step, 'from_status' => $fromStatus, 'to_status' => $toStatus, 'stage' => $stage,
                'user_id' => $user?->id, 'changes' => $changes, 'note' => $note,
                'ip_address' => $httpRequest?->ip(),
                'user_agent' => $httpRequest ? Str::limit((string) $httpRequest->userAgent(), 250, '') : null,
            ]);
        }

        $stageKey = $stage ?? $instance->stageKey();

        return $this->engine->record($instance, $event, $user, [
            'step' => $step,
            'changes' => $changes,
            'note' => $note,
            'from_stage_key' => $stageKey,
            'to_stage_key' => $stageKey,
            'payload' => array_filter(['from_status' => $fromStatus, 'to_status' => $toStatus]) ?: null,
        ]);
    }
}
