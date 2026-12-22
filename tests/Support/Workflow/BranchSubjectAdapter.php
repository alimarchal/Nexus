<?php

declare(strict_types=1);

namespace Tests\Support\Workflow;

use App\Models\User;
use App\Models\WorkflowInstance;
use App\Models\WorkflowStage;
use App\Models\WorkflowTransition;
use App\Services\Workflow\Contracts\WorkflowSubjectAdapter;
use Illuminate\Database\Eloquent\Model;

/**
 * A minimal subject for engine tests: the subject is a Branch, and its branch is itself.
 */
class BranchSubjectAdapter implements WorkflowSubjectAdapter
{
    /** @var array<string, mixed> */
    public static array $values = [];

    /** @var array<int, string> */
    public static array $entered = [];

    public static ?string $systemAction = null;

    public function definitionKey(): string
    {
        return 'branch_test';
    }

    public function branchId(Model $subject): ?int
    {
        return (int) $subject->getKey();
    }

    public function conditionFields(): array
    {
        return ['risk' => ['label' => 'Risk', 'type' => 'select', 'options' => ['low' => 'Low', 'high' => 'High']]];
    }

    public function conditionValue(Model $subject, WorkflowInstance $instance, string $field): mixed
    {
        return self::$values[$field] ?? null;
    }

    public function onEnterStage(Model $subject, WorkflowInstance $instance, WorkflowStage $stage, ?User $user): void
    {
        self::$entered[] = $stage->key;
    }

    public function runSystemStage(Model $subject, WorkflowInstance $instance, ?User $user): ?string
    {
        return self::$systemAction;
    }

    public function blockedReason(Model $subject): ?string
    {
        return self::$values['blocked'] ?? null;
    }

    public function managerPermission(): string
    {
        return 'manage account opening desk';
    }

    public function allowsAtSystemStage(Model $subject, WorkflowInstance $instance, WorkflowTransition $transition): bool
    {
        return true;
    }

    public function refusalReason(Model $subject, WorkflowInstance $instance, WorkflowTransition $transition): ?string
    {
        return null;
    }
}
