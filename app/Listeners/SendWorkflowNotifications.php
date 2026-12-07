<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\WorkflowEventRecorded;
use App\Models\WorkflowEvent;
use App\Services\Workflow\WorkflowNotifier;
use Illuminate\Contracts\Queue\ShouldQueue;

/** Turns a workflow event into in-app notifications for the people it concerns (issue #287), on the queue. */
final class SendWorkflowNotifications implements ShouldQueue
{
    public function __construct(private readonly WorkflowNotifier $notifier) {}

    /** "sync" unless a queue worker runs (config workflow.notifications_queue). */
    public function viaConnection(): string
    {
        return (string) config('workflow.notifications_queue', 'sync');
    }

    public function handle(WorkflowEventRecorded $recorded): void
    {
        $event = WorkflowEvent::query()->find($recorded->eventId);
        if ($event === null) {
            return;
        }

        // The action has already committed: a failed notification is logged, never shown to the person who acted.
        rescue(fn () => $this->notifier->handle($event));
    }
}
