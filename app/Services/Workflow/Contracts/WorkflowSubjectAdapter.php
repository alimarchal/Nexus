<?php

declare(strict_types=1);

namespace App\Services\Workflow\Contracts;

use App\Models\User;
use App\Models\WorkflowInstance;
use App\Models\WorkflowStage;
use App\Models\WorkflowTransition;
use Illuminate\Database\Eloquent\Model;

/**
 * What the generic workflow engine needs to know about the thing moving through it (an account opening request today).
 */
interface WorkflowSubjectAdapter
{
    /** The workflow_definitions.key this subject runs under. */
    public function definitionKey(): string;

    /** The branch the subject belongs to (drives own_branch and region_desk scopes). */
    public function branchId(Model $subject): ?int;

    /**
     * Fields a transition condition may test, for the Settings editor and the validator.
     *
     * @return array<string, array{label: string, type: string, options?: array<string, string>}>
     */
    public function conditionFields(): array;

    public function conditionValue(Model $subject, WorkflowInstance $instance, string $field): mixed;

    /** Called after the case enters a stage (mirror status, lock the form, register at core banking ...). */
    public function onEnterStage(Model $subject, WorkflowInstance $instance, WorkflowStage $stage, ?User $user): void;

    /** Runs a system stage; returns the action to take next (e.g. system_accepted), or null to wait. */
    public function runSystemStage(Model $subject, WorkflowInstance $instance, ?User $user): ?string;

    /** Why no one may act on the subject right now (e.g. a referral is pending), or null. */
    public function blockedReason(Model $subject): ?string;

    /** The permission of the Operations Manager who sees every queue, reassigns and pushes. */
    public function managerPermission(): string;

    /** Whether the Operations Manager may take this human action while the case waits at a system stage. */
    public function allowsAtSystemStage(Model $subject, WorkflowInstance $instance, WorkflowTransition $transition): bool;

    /** Why the subject's data stops this transition (e.g. a screening check is not done), or null. */
    public function refusalReason(Model $subject, WorkflowInstance $instance, WorkflowTransition $transition): ?string;
}
