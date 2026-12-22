<?php

declare(strict_types=1);

namespace App\Services\Workflow\Subjects;

use App\Exceptions\AccountOpeningWorkflowException;
use App\Exceptions\WorkflowException;
use App\Models\AccountOpeningRequest;
use App\Models\RiskCategory;
use App\Models\User;
use App\Models\WorkflowEvent;
use App\Models\WorkflowInstance;
use App\Models\WorkflowStage;
use App\Models\WorkflowTransition;
use App\Services\CoreBanking\CoreBankingClient;
use App\Services\OldFormRegistrar;
use App\Services\Workflow\Contracts\WorkflowSubjectAdapter;
use App\Services\Workflow\WorkflowEngine;
use App\Support\AccountOpeningTurnaround;
use App\Support\BankTime;
use App\Support\Workflow\AofStandardRoute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Account opening requests on the workflow engine. Mirrors the stage onto account_opening_requests.status
 * (draft, rejected, submitted, under_review, approved, declined), locks and unlocks the form, registers the old
 * form's customer and account when the case reaches core banking, hands the case to core banking, and activates the
 * customer and account when core banking accepts it.
 */
class AccountOpeningSubject implements WorkflowSubjectAdapter
{
    /** Stage key => mirrored status. */
    public const STATUS_BY_STAGE = [
        'maker' => 'draft',
        'maker_correction' => 'rejected',
        'branch_check' => 'submitted',
        'branch_observation' => 'under_review',
        'desk_review' => 'under_review',
        'compliance_review' => 'under_review',
        'manager_confirm' => 'under_review',
        'core_banking' => 'approved',
        'completed' => 'approved',
        'declined' => 'declined',
    ];

    /** The steps that sign a case off towards core banking, as "stage_key:action": they need the screening checks (#333). */
    private const SIGN_OFFS = ['desk_review:approve', 'manager_confirm:push_core_banking'];

    public function definitionKey(): string
    {
        return AofStandardRoute::KEY;
    }

    public function branchId(Model $subject): ?int
    {
        return $subject->branch_id === null ? null : (int) $subject->branch_id;
    }

    public function conditionFields(): array
    {
        return [
            'risk_category.code' => [
                'label' => 'Risk category',
                'type' => 'select',
                'options' => RiskCategory::query()->orderBy('level')->pluck('name', 'code')->all(),
            ],
            'risk_category.level' => ['label' => 'Risk level', 'type' => 'number'],
            'form_edition' => ['label' => 'Form edition', 'type' => 'select', 'options' => ['new' => 'New form', 'old' => 'Old form']],
            'branch.region_id' => ['label' => 'Region of the branch', 'type' => 'number'],
            'flags.compliance_reviewed' => ['label' => 'Compliance has reviewed', 'type' => 'boolean'],
            'flags.decline_recommended' => ['label' => 'Compliance recommends decline', 'type' => 'boolean'],
            'previous_stage' => ['label' => 'Stage the case came from', 'type' => 'stage'],
        ];
    }

    public function conditionValue(Model $subject, WorkflowInstance $instance, string $field): mixed
    {
        /** @var AccountOpeningRequest $subject */
        return match ($field) {
            'risk_category.code' => $subject->riskCategory?->code,
            'risk_category.level' => $subject->riskCategory?->level,
            'form_edition' => $subject->isOldEdition() ? 'old' : 'new',
            'branch.region_id' => $subject->branch?->region_id,
            default => null,
        };
    }

    public function onEnterStage(Model $subject, WorkflowInstance $instance, WorkflowStage $stage, ?User $user): void
    {
        /** @var AccountOpeningRequest $subject */
        $lastAction = $instance->flag('last_action');
        $from = $instance->flag('previous_stage');
        $this->trackComplianceFlags($instance, $from, $lastAction);

        $status = self::STATUS_BY_STAGE[$stage->key] ?? 'under_review';
        $attributes = ['workflow_instance_id' => $instance->id];
        $reason = $this->lastReason($instance);

        switch ($stage->key) {
            case 'maker':
                $status = $lastAction === 'return' || $subject->return_count > 0 || $subject->status === 'declined' ? 'rejected' : 'draft';
                if ($lastAction === 'return') {
                    $attributes += $this->returned($subject, $user, $reason, $from);
                }
                break;
            case 'maker_correction':
                $attributes += $this->returned($subject, $user, $reason, $from);
                break;
            case 'branch_check':
                $attributes += ['submitted_by' => $user?->id, 'submitted_at' => now(), 'verified_by' => null, 'verified_at' => null, 'rejected_by' => null, 'rejected_at' => null];
                // The SBP turnaround clock starts (again, on a resubmission) when the branch submits (#325).
                $attributes += ['due_on' => app(AccountOpeningTurnaround::class)->dueOn($subject->aof_form_type, now())->toDateString()];
                $this->syncRecords($subject, fn (AccountOpeningRequest $r) => $r->customer?->update(['status' => 'pending_verification']));
                break;
            case 'desk_review':
                if ($from === 'branch_check' && $user !== null) {
                    $attributes += ['verified_by' => $user->id, 'verified_at' => now(), 'checker_name' => $user->name, 'checked_on' => BankTime::today()];
                }
                break;
            case 'core_banking':
                if ($subject->status !== 'approved') {
                    $attributes += [
                        'approved_by' => $user?->id, 'approved_at' => now(),
                        'authorized_by_name' => $user?->name, 'authorized_on' => BankTime::today(),
                        'rejection_reason' => null, 'returned_stage' => null,
                        'locked_at' => now(), 'cbs_status' => $subject->cbs_status ?? 'pending',
                    ];
                    if ($subject->isOldEdition() && $user !== null) {
                        // The paper form carries no CIF or account of its own: they are created (or linked) now.
                        app(OldFormRegistrar::class)->register($subject->loadMissing(['branch', 'paperForm', 'account']), $user);
                        $subject->unsetRelation('customer')->unsetRelation('account');
                    }
                }
                break;
            case 'completed':
                $approver = $subject->approved_by;
                $subject->customer?->update(['status' => 'active', 'approved_by' => $approver, 'approved_at' => now()]);
                $subject->account?->update(['status' => 'active', 'approved_by' => $approver, 'approved_at' => now()]);
                break;
            case 'declined':
                $attributes += ['locked_at' => now(), 'rejection_reason' => $reason, 'rejected_by' => $user?->id, 'rejected_at' => now()];
                break;
        }

        $subject->forceFill(['status' => $status] + $attributes)->save();
    }

    public function runSystemStage(Model $subject, WorkflowInstance $instance, ?User $user): ?string
    {
        /** @var AccountOpeningRequest $subject */
        if ($subject->cbs_status === 'acknowledged') {
            return 'system_accepted';
        }

        try {
            $transmission = app(CoreBankingClient::class)->push($subject->fresh(), $user, advance: false);
        } catch (AccountOpeningWorkflowException) {
            // Switched off, no endpoint, or on hold: the case waits at core banking for a retry.
            return null;
        }

        return $transmission->status === 'acknowledged' ? 'system_accepted' : null;
    }

    public function blockedReason(Model $subject): ?string
    {
        /** @var AccountOpeningRequest $subject */
        $referral = $subject->openReferral();

        return $referral === null ? null
            : 'This request is on hold: it is with '.$referral->recipientName().' for review. It can move on once it is returned or recalled.';
    }

    public function managerPermission(): string
    {
        return 'manage account opening desk';
    }

    /** At core banking the Operations Manager may retry any time, but decline only a hand-off that failed or was refused. */
    public function allowsAtSystemStage(Model $subject, WorkflowInstance $instance, WorkflowTransition $transition): bool
    {
        /** @var AccountOpeningRequest $subject */
        return $transition->action !== 'decline' || $subject->cbs_status === 'failed';
    }

    /**
     * Issue #333: before the Regional Officer approves or the Operations Manager confirms, a Politically Exposed Person
     * needs the PEP declaration form and a risk category above the lowest, and the name must be cleared from the
     * proscribed list. The old (paper) form records none of these, so it is not checked here.
     */
    public function refusalReason(Model $subject, WorkflowInstance $instance, WorkflowTransition $transition): ?string
    {
        /** @var AccountOpeningRequest $subject */
        if (! in_array($instance->stage?->key.':'.$transition->action, self::SIGN_OFFS, true) || $subject->isOldEdition()) {
            return null;
        }

        $problems = [];
        $customer = $subject->customer;
        if ($customer?->is_pep && ! $customer->pep_form_attached) {
            $problems[] = 'The customer is a Politically Exposed Person, but the PEP declaration form approved by Head Office is not attached (step 3).';
        }
        if ($customer?->is_pep && $subject->riskCategory !== null && $this->isLowestRisk($subject->riskCategory)) {
            $problems[] = "A Politically Exposed Person cannot be rated {$subject->riskCategory->name} risk: choose a higher risk category.";
        }
        if (! $this->clearedFromProscribedList($subject)) {
            $problems[] = 'The customer\'s name is not cleared from the proscribed list (step 6, due diligence).';
        }

        return $problems === [] ? null : implode(' ', $problems);
    }

    /** Core banking accepted the request: move the case from core banking to completed (once). */
    public static function advanceAccepted(AccountOpeningRequest $request): void
    {
        $engine = app(WorkflowEngine::class);
        $instance = $engine->instanceFor($request);
        if ($instance !== null && $instance->isActive() && $instance->stageKey() === 'core_banking') {
            $engine->systemPerform($instance, 'system_accepted');
        }
    }

    /** The Regional Officer holding the case sets or changes its risk category. Every change is an audit event. */
    public function setRiskCategory(AccountOpeningRequest $request, User $user, RiskCategory $category, ?string $note = null): void
    {
        $engine = app(WorkflowEngine::class);
        $instance = $engine->instanceFor($request) ?? throw new WorkflowException('This request is not in the workflow.');

        DB::transaction(function () use ($engine, $instance, $request, $user, $category, $note): void {
            $locked = WorkflowInstance::query()->lockForUpdate()->findOrFail($instance->id);
            $stage = $locked->stage;
            if ($stage?->key !== 'desk_review' || (int) $locked->assigned_user_id !== (int) $user->id) {
                throw new WorkflowException('Only the Regional Officer holding the case can set its risk category.');
            }

            if (! $category->is_active) {
                throw new WorkflowException("The {$category->name} risk category is no longer in use.");
            }

            if (! $request->isOldEdition() && $request->customer?->is_pep && $this->isLowestRisk($category)) {
                throw new WorkflowException("A Politically Exposed Person cannot be rated {$category->name} risk: choose a higher risk category.");
            }

            $old = $request->riskCategory;
            if ($old?->is($category)) {
                return;
            }

            $request->forceFill(['risk_category_id' => $category->id])->save();
            $request->setRelation('riskCategory', $category);
            $note = $note === null ? null : trim($note);
            $engine->record($locked, 'category_set', $user, [
                'from_stage_key' => $stage->key,
                'to_stage_key' => $stage->key,
                'note' => $note === '' ? null : $note,
                'changes' => ['risk_category' => ['old' => $old?->name, 'new' => $category->name]],
                'payload' => ['requires_compliance' => $category->requires_compliance],
            ]);
        });
    }

    /**
     * Compliance answered: remember it reviewed (and whether it recommends a decline). Both are forgotten when the
     * case leaves the Operations Manager with observations or goes to Compliance again.
     */
    private function trackComplianceFlags(WorkflowInstance $instance, ?string $from, ?string $lastAction): void
    {
        $flags = $instance->flags ?? [];
        if ($from === 'compliance_review') {
            $flags['compliance_reviewed'] = true;
            if ($lastAction === 'recommend_decline') {
                $flags['decline_recommended'] = true;
            }
        } elseif ($from === 'manager_confirm' && in_array($lastAction, ['observe', 'send_to_compliance'], true)) {
            unset($flags['compliance_reviewed'], $flags['decline_recommended']);
        } else {
            return;
        }

        $instance->forceFill(['flags' => $flags])->save();
    }

    /**
     * @return array<string, mixed>
     */
    private function returned(AccountOpeningRequest $request, ?User $user, ?string $reason, ?string $from): array
    {
        $this->syncRecords($request, function (AccountOpeningRequest $r): void {
            $r->customer?->update(['status' => 'draft']);
            $r->account?->update(['status' => 'pending']);
        });

        return [
            'rejected_by' => $user?->id,
            'rejected_at' => now(),
            'rejection_reason' => $reason,
            'returned_stage' => $from,
            'return_count' => (int) $request->return_count + 1,
            'verified_by' => null,
            'verified_at' => null,
        ];
    }

    /** The lowest level among the risk categories in use (Low, as seeded). */
    private function isLowestRisk(RiskCategory $category): bool
    {
        return (int) $category->level <= (int) RiskCategory::query()->where('is_active', true)->min('level');
    }

    /** "Name Cleared From Proscribed List" is ticked on the customer's due diligence for this account. */
    private function clearedFromProscribedList(AccountOpeningRequest $request): bool
    {
        return $request->account !== null && $request->account->dueDiligences()
            ->where('customer_id', $request->customer_id)
            ->where('proscribed_list_cleared', true)
            ->exists();
    }

    private function lastReason(WorkflowInstance $instance): ?string
    {
        return WorkflowEvent::query()->where('instance_id', $instance->id)->where('event', 'transition')->latest('id')->value('reason');
    }

    /**
     * An old request created (or linked) its customer and account at core banking and may share them with other
     * requests, so they keep their status.
     */
    private function syncRecords(AccountOpeningRequest $request, \Closure $update): void
    {
        if (! $request->isOldEdition()) {
            $update($request);
        }
    }
}
