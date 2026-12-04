<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\AccountOpeningWorkflowException;
use App\Models\AccountOpeningHistory;
use App\Models\AccountOpeningRequest;
use App\Models\Branch;
use App\Models\User;
use App\Support\AccountOpeningSnapshot;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Maker -> checker -> regional approval for Account Opening requests (new and old forms alike).
 *
 *   draft / rejected --submit (maker)--> submitted --opened by a checker--> under_review
 *       --verify (branch checker, "verify account openings")--> verified --opened by the region--> regional_review
 *       --approve (region / head office, "approve account openings")--> approved + LOCKED
 *
 *   The checker or the region can return the request to the maker with a reason (status "rejected"); the maker
 *   corrects it and it goes through the checker and the region again. Each stage is locked for the stages before it:
 *   the maker cannot edit once it is submitted, the checker cannot change it once verified, and an approved request
 *   is locked for everyone until a super admin unlocks it (with a reason).
 *
 *   With regional approval switched off (AOF_REGIONAL_APPROVAL=false) there are two levels, as before: the checker
 *   with "approve account openings" approves a submitted request directly.
 *
 * Segregation of duties: the maker (creator or submitter) cannot verify or approve, and the checker who verified a
 * request cannot also give the regional approval, unless maker-checker is off or self-approval is allowed
 * (config/account_opening.php). Every step save, action, print and core banking hand-off is written to the request's
 * history with the status before and after, the stage, the user, IP address and browser.
 */
final class AccountOpeningWorkflow
{
    /** Statuses waiting for the branch checker. */
    public const CHECKER_QUEUE = ['submitted', 'under_review'];

    /** Statuses waiting for the region. */
    public const REGION_QUEUE = ['verified', 'regional_review'];

    /** Every status, in workflow order, with its label. */
    public const STATUS_LABELS = [
        'draft' => 'Draft',
        'submitted' => 'Submitted to checker',
        'under_review' => 'Checker reviewing',
        'verified' => 'Verified, awaiting region',
        'regional_review' => 'Region reviewing',
        'approved' => 'Approved',
        'rejected' => 'Returned to maker',
    ];

    /** Who holds the request in each status. */
    public const STATUS_STAGE = [
        'draft' => 'maker',
        'rejected' => 'maker',
        'submitted' => 'checker',
        'under_review' => 'checker',
        'verified' => 'region',
        'regional_review' => 'region',
        'approved' => 'done',
    ];

    public static function statusLabel(?string $status): string
    {
        return self::STATUS_LABELS[$status] ?? Str::headline((string) $status);
    }

    public function makerCheckerEnabled(): bool
    {
        return (bool) config('account_opening.maker_checker.enabled', true);
    }

    public function selfApprovalAllowed(): bool
    {
        return ! $this->makerCheckerEnabled() || (bool) config('account_opening.maker_checker.allow_self_approval', false);
    }

    public function regionalApprovalEnabled(): bool
    {
        return (bool) config('account_opening.regional_approval.enabled', true);
    }

    public function isSuperAdmin(User $user): bool
    {
        return $user->is_super_admin === 'Yes' || $user->hasRole('super-admin');
    }

    /** The people who made the request: whoever started it and whoever submitted it. */
    public function isMaker(AccountOpeningRequest $request, User $user): bool
    {
        return (int) $request->created_by === $user->id || (int) $request->submitted_by === $user->id;
    }

    /** The branch checker who verified the request in this round. */
    public function isVerifier(AccountOpeningRequest $request, User $user): bool
    {
        return $request->verified_by !== null && (int) $request->verified_by === $user->id;
    }

    /**
     * Where the request is for a referral or a comment: the workflow stage, or "operations" once it is approved and
     * waiting for the core banking hand-off.
     */
    public function reviewStage(AccountOpeningRequest $request): string
    {
        $stage = $this->stage($request);

        return $stage === 'done' && $request->cbs_status !== 'acknowledged' ? 'operations' : $stage;
    }

    /** "maker", "checker", "region" or "done": who has to act next. */
    public function stage(AccountOpeningRequest $request): string
    {
        if (! $this->regionalApprovalEnabled() && in_array($request->status, self::CHECKER_QUEUE, true)) {
            return 'checker';
        }

        return self::STATUS_STAGE[$request->status] ?? 'maker';
    }

    /**
     * Whether anyone other than the maker could take the next decision. Maker-checker needs a second person with the
     * right permission (or a super admin), otherwise the request waits for ever.
     */
    public function hasAnotherChecker(AccountOpeningRequest $request, ?User $submitter = null): bool
    {
        if ($this->selfApprovalAllowed()) {
            return true;
        }

        $permission = $this->regionalApprovalEnabled() ? 'verify account openings' : 'approve account openings';
        $makers = array_filter([(int) $request->created_by, (int) $request->submitted_by, (int) $submitter?->id]);

        return $this->usersWithPermission($permission)->whereNotIn('id', $makers)->exists();
    }

    /** Whether a regional approver (or head office / super admin) exists for this request's branch. */
    public function hasRegionalApprover(AccountOpeningRequest $request): bool
    {
        $regionId = Branch::query()->whereKey($request->branch_id)->value('region_id');
        $excluded = array_filter([(int) $request->created_by, (int) $request->submitted_by, (int) $request->verified_by]);

        return $this->usersWithPermission('approve account openings')
            ->whereNotIn('id', $excluded)
            ->where(fn ($query) => $query->where('is_super_admin', 'Yes')
                ->orWhere('region_id', $regionId)
                ->orWhere('is_president_office', true)
                ->orWhereHas('roles', fn ($roles) => $roles->whereIn('name', ['super-admin', 'head-office']))
                ->orWhereHas('permissions', fn ($permissions) => $permissions->where('name', 'view all account openings'))
                ->orWhereHas('roles.permissions', fn ($permissions) => $permissions->where('name', 'view all account openings')))
            ->exists();
    }

    /**
     * Opening a request puts it under review: the checker opens a submitted one, the region a verified one.
     */
    public function markUnderReview(AccountOpeningRequest $request, User $user): void
    {
        if ($request->isLocked() || $request->hasOpenReferral()) {
            return;
        }

        if ($request->status === 'submitted' && $this->canVerify($request, $user)) {
            $this->transition($request, $user, 'under_review', [], 'under_review', 'checker', 'Opened by the checker for review.');
        } elseif ($request->status === 'verified' && $this->canApprove($request, $user)) {
            $this->transition($request, $user, 'regional_review', [], 'regional_review', 'region', 'Opened by the region for approval.');
        }
    }

    /** The branch checker's decision: verify (three levels) or approve (two levels). */
    public function canVerify(AccountOpeningRequest $request, User $user): bool
    {
        return $this->regionalApprovalEnabled()
            && in_array($request->status, self::CHECKER_QUEUE, true)
            && ! $request->isLocked()
            && $user->can('verify account openings')
            && ! $request->hasOpenReferral()
            && ($this->selfApprovalAllowed() || ! $this->isMaker($request, $user));
    }

    /** The final approval: the region's (three levels) or the checker's (two levels). */
    public function canApprove(AccountOpeningRequest $request, User $user): bool
    {
        $queue = $this->regionalApprovalEnabled() ? self::REGION_QUEUE : self::CHECKER_QUEUE;

        return in_array($request->status, $queue, true)
            && ! $request->isLocked()
            && $user->can('approve account openings')
            && ! $request->hasOpenReferral()
            && ($this->selfApprovalAllowed() || (! $this->isMaker($request, $user) && ! $this->isVerifier($request, $user)));
    }

    /** Whether this user may decide on the request right now (verify, approve or return it). */
    public function canDecide(AccountOpeningRequest $request, User $user): bool
    {
        return $this->canVerify($request, $user) || $this->canApprove($request, $user);
    }

    /**
     * Stop an edit of a request that is locked or already with the checker or the region.
     */
    public function assertEditable(AccountOpeningRequest $request): void
    {
        $this->assertNotOnHold($request);

        if ($request->isLocked()) {
            throw new AccountOpeningWorkflowException('This request is approved and locked. Only a super admin can unlock it for changes.');
        }

        if (! in_array($request->status, ['draft', 'rejected'], true)) {
            $holder = $this->stage($request) === 'region' ? 'the region' : 'the checker';

            throw new AccountOpeningWorkflowException("This request has been submitted and is with {$holder}. It cannot be edited until it is returned to the maker.");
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

    public function submit(AccountOpeningRequest $request, User $user): void
    {
        if (! in_array($request->status, ['draft', 'rejected'], true) || $request->isLocked()) {
            throw new AccountOpeningWorkflowException('Only a draft or a returned request can be submitted.');
        }

        DB::transaction(function () use ($request, $user): void {
            $resubmitted = $request->status === 'rejected' || $request->rejection_reason;

            $this->transition($request, $user, 'submitted', [
                'submitted_by' => $user->id,
                'submitted_at' => now(),
                'verified_by' => null,
                'verified_at' => null,
                'verification_note' => null,
                'rejected_by' => null,
                'rejected_at' => null,
            ], 'submitted', 'maker', $resubmitted ? 'Resubmitted after it was returned.' : null);

            $this->syncRecords($request, fn (AccountOpeningRequest $r) => $r->customer?->update(['status' => 'pending_verification']));
        });
    }

    /**
     * The branch checker verifies the request and forwards it to the region. With regional approval switched off this
     * is the final approval instead.
     */
    public function verify(AccountOpeningRequest $request, User $user, ?string $note = null): void
    {
        if (! $this->regionalApprovalEnabled()) {
            $this->approve($request, $user);

            return;
        }

        if (! in_array($request->status, self::CHECKER_QUEUE, true) || $request->isLocked()) {
            throw new AccountOpeningWorkflowException('Only a request waiting for the checker can be verified.');
        }

        if (! $user->can('verify account openings')) {
            throw new AccountOpeningWorkflowException('You do not have permission to verify account openings.');
        }

        if (! $this->selfApprovalAllowed() && $this->isMaker($request, $user)) {
            throw new AccountOpeningWorkflowException('Maker-checker: you created or submitted this request, so a different user must verify it.');
        }

        $note = $note !== null ? trim($note) : null;

        DB::transaction(function () use ($request, $user, $note): void {
            $this->transition($request, $user, 'verified', [
                'verified_by' => $user->id,
                'verified_at' => now(),
                'verification_note' => $note !== '' ? $note : null,
                'checker_name' => $user->name,
                'checked_on' => now()->toDateString(),
            ], 'verified', 'checker', $note ?: 'Verified at the branch and sent to the region for approval.');
        });
    }

    public function approve(AccountOpeningRequest $request, User $user): void
    {
        $this->assertCanApprove($request, $user);

        DB::transaction(function () use ($request, $user): void {
            $stage = $this->regionalApprovalEnabled() ? 'region' : 'checker';
            $lock = (bool) config('account_opening.lock_after_approval', true);

            $this->transition($request, $user, 'approved', [
                'approved_by' => $user->id,
                'approved_at' => now(),
                'authorized_by_name' => $user->name,
                'authorized_on' => now()->toDateString(),
                'rejection_reason' => null,
                'returned_stage' => null,
                'locked_at' => $lock ? now() : null,
                'cbs_status' => $request->cbs_status ?? 'pending',
            ], 'approved', $stage, $lock ? 'Approved and locked.' : 'Approved.');

            if ($request->isOldEdition()) {
                // The paper form carries no CIF or account of its own: they are created (or linked) now.
                app(OldFormRegistrar::class)->register($request->loadMissing(['branch', 'paperForm', 'account']), $user);
                $request->unsetRelation('customer')->unsetRelation('account');
            } else {
                $request->customer?->update(['status' => 'active', 'approved_by' => $user->id, 'approved_at' => now()]);
                $request->account?->update(['status' => 'active', 'approved_by' => $user->id, 'approved_at' => now()]);
            }
        });
    }

    /**
     * Return the request to the maker (the checker or the region). It is editable again and has to pass the checker
     * and the region once more.
     */
    public function reject(AccountOpeningRequest $request, User $user, string $reason): void
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw new AccountOpeningWorkflowException('Please give a reason so the maker knows what to correct.');
        }

        $stage = match (true) {
            $this->canVerify($request, $user) => 'checker',
            $this->canApprove($request, $user) => $this->regionalApprovalEnabled() ? 'region' : 'checker',
            default => null,
        };

        if ($stage === null) {
            $this->assertCanReturn($request, $user);
        }

        DB::transaction(function () use ($request, $user, $reason, $stage): void {
            $this->transition($request, $user, 'rejected', [
                'rejected_by' => $user->id,
                'rejected_at' => now(),
                'rejection_reason' => $reason,
                'returned_stage' => $stage,
                'return_count' => (int) $request->return_count + 1,
                'verified_by' => null,
                'verified_at' => null,
            ], 'rejected', $stage, $reason);

            $this->syncRecords($request, function (AccountOpeningRequest $r): void {
                $r->customer?->update(['status' => 'draft']);
                $r->account?->update(['status' => 'pending']);
            });
        });
    }

    /**
     * Re-open one locked, approved request for changes. It returns to draft and has to be submitted, verified and
     * approved again, which locks it once more.
     */
    public function unlock(AccountOpeningRequest $request, User $user, string $reason): void
    {
        if (! $this->isSuperAdmin($user)) {
            throw new AccountOpeningWorkflowException('Only a super admin can unlock an approved request.');
        }

        if (! $request->isLocked()) {
            throw new AccountOpeningWorkflowException('This request is not locked.');
        }

        $reason = trim($reason);

        if ($reason === '') {
            throw new AccountOpeningWorkflowException('Please give the reason for unlocking this request.');
        }

        DB::transaction(function () use ($request, $user, $reason): void {
            $this->transition($request, $user, 'draft', [
                'locked_at' => null,
                'approved_by' => null,
                'approved_at' => null,
                'verified_by' => null,
                'verified_at' => null,
                'unlocked_by' => $user->id,
                'unlocked_at' => now(),
                'unlock_reason' => $reason,
            ], 'unlocked', 'admin', $reason);

            $this->syncRecords($request, function (AccountOpeningRequest $r): void {
                $r->customer?->update(['status' => 'draft']);
                $r->account?->update(['status' => 'pending']);
            });
        });
    }

    /**
     * Write a print of the form to the history and count it.
     */
    public function recordPrint(AccountOpeningRequest $request, User $user, string $format = 'print'): void
    {
        $copy = (int) $request->print_count + 1;

        $request->forceFill(['print_count' => $copy, 'last_printed_at' => now(), 'last_printed_by' => $user->id])->saveQuietly();

        $this->record($request, 'printed', $user, note: 'Copy '.$copy.' printed ('.$format.') while '.self::statusLabel($request->status).'.', stage: 'system');
    }

    /**
     * Run a step save and write what it changed (old -> new) to the history.
     */
    public function trackStep(AccountOpeningRequest $request, string $step, User $user, Closure $save): void
    {
        $before = AccountOpeningSnapshot::capture($request);

        $save();

        $changes = AccountOpeningSnapshot::diff($before, AccountOpeningSnapshot::capture($request));

        if ($changes !== []) {
            $this->record($request, 'step_saved', $user, $step, $changes, stage: 'maker');
        }
    }

    /**
     * @param  array<string, array{old: string|null, new: string|null}>|null  $changes
     */
    public function record(AccountOpeningRequest $request, string $event, ?User $user, ?string $step = null, ?array $changes = null, ?string $note = null, ?string $fromStatus = null, ?string $toStatus = null, ?string $stage = null): AccountOpeningHistory
    {
        $httpRequest = app()->bound('request') ? request() : null;

        return $request->histories()->create([
            'event' => $event,
            'step' => $step,
            'from_status' => $fromStatus,
            'to_status' => $toStatus ?? ($fromStatus !== null ? $request->status : null),
            'stage' => $stage,
            'user_id' => $user?->id,
            'changes' => $changes,
            'note' => $note,
            'ip_address' => $httpRequest?->ip(),
            'user_agent' => $httpRequest ? Str::limit((string) $httpRequest->userAgent(), 250, '') : null,
        ]);
    }

    /**
     * Move the request to a new status, save the extra columns and write the step to the history.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function transition(AccountOpeningRequest $request, User $user, string $status, array $attributes, string $event, ?string $stage, ?string $note): void
    {
        $this->assertNotOnHold($request);

        $from = $request->status;

        $request->update(['status' => $status] + $attributes);

        $this->record($request, $event, $user, note: $note, fromStatus: $from, toStatus: $status, stage: $stage);
    }

    /**
     * Move the request's customer and account along with its status. An old request created (or linked) its customer
     * and account at approval and may share them with other requests, so they keep their status.
     */
    private function syncRecords(AccountOpeningRequest $request, Closure $update): void
    {
        if (! $request->isOldEdition()) {
            $update($request);
        }
    }

    private function assertCanApprove(AccountOpeningRequest $request, User $user): void
    {
        $queue = $this->regionalApprovalEnabled() ? self::REGION_QUEUE : self::CHECKER_QUEUE;

        if ($request->isLocked() || ! in_array($request->status, $queue, true)) {
            throw new AccountOpeningWorkflowException($this->regionalApprovalEnabled() && in_array($request->status, self::CHECKER_QUEUE, true)
                ? 'This request has not been verified by the branch checker yet. The region approves it after the checker verifies it.'
                : 'Only a submitted request can be approved or rejected.');
        }

        if (! $user->can('approve account openings')) {
            throw new AccountOpeningWorkflowException('You do not have permission to approve account openings.');
        }

        if (! $this->selfApprovalAllowed() && $this->isMaker($request, $user)) {
            throw new AccountOpeningWorkflowException('Maker-checker: you created or submitted this request, so a different user must approve or reject it.');
        }

        if (! $this->selfApprovalAllowed() && $this->isVerifier($request, $user)) {
            throw new AccountOpeningWorkflowException('Maker-checker: you verified this request as the checker, so a different user must give the regional approval.');
        }
    }

    /**
     * Explain why this user cannot return the request.
     */
    private function assertCanReturn(AccountOpeningRequest $request, User $user): void
    {
        if ($request->isLocked() || ! in_array($request->status, [...self::CHECKER_QUEUE, ...self::REGION_QUEUE], true)) {
            throw new AccountOpeningWorkflowException('Only a submitted request can be approved or rejected.');
        }

        if (! $user->can('verify account openings') && ! $user->can('approve account openings')) {
            throw new AccountOpeningWorkflowException('You do not have permission to approve account openings.');
        }

        if ($this->isMaker($request, $user)) {
            throw new AccountOpeningWorkflowException('Maker-checker: you created or submitted this request, so a different user must approve or reject it.');
        }

        throw new AccountOpeningWorkflowException(in_array($request->status, self::CHECKER_QUEUE, true)
            ? 'This request is waiting for the branch checker. Only a checker with the "verify account openings" permission can return it now.'
            : 'This request is waiting for the region. Only a regional approver can return it now (the checker who verified it cannot).');
    }

    private function usersWithPermission(string $permission): Builder
    {
        return User::query()->where(fn ($query) => $query->where('is_super_admin', 'Yes')
            ->orWhereHas('roles', fn ($roles) => $roles->where('name', 'super-admin')->orWhereHas('permissions', fn ($permissions) => $permissions->where('name', $permission)))
            ->orWhereHas('permissions', fn ($permissions) => $permissions->where('name', $permission)));
    }
}
