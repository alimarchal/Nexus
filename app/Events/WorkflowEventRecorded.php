<?php

declare(strict_types=1);

namespace App\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** A workflow audit event was written. Dispatched only once the action's transaction commits. */
final class WorkflowEventRecorded implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly int $eventId) {}
}
