<?php

declare(strict_types=1);

namespace App\Services\Workflow;

use App\Exceptions\WorkflowException;
use App\Models\WorkflowInstance;
use App\Services\Workflow\Contracts\WorkflowSubjectAdapter;

/**
 * Finds the subject adapter of a workflow definition, from config('workflow.subjects').
 */
final class SubjectRegistry
{
    public function for(string $definitionKey): WorkflowSubjectAdapter
    {
        $class = config("workflow.subjects.{$definitionKey}");
        if (! is_string($class) || ! is_a($class, WorkflowSubjectAdapter::class, true)) {
            throw new WorkflowException("No workflow subject is registered for \"{$definitionKey}\".");
        }

        return app($class);
    }

    public function forInstance(WorkflowInstance $instance): WorkflowSubjectAdapter
    {
        return $this->for((string) $instance->definition()->value('key'));
    }
}
