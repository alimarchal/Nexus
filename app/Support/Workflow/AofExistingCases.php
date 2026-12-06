<?php

declare(strict_types=1);

namespace App\Support\Workflow;

use App\Models\AccountOpeningRequest;
use App\Models\User;
use App\Models\WorkflowInstance;
use App\Services\Workflow\WorkflowEngine;

/**
 * Puts every account opening that has no workflow case yet onto the published route: one that core banking
 * acknowledged ends as "completed", every other one goes back to its maker as a draft (the data is demo only). Deleted
 * requests are included, so one that is restored later still has a route.
 */
final class AofExistingCases
{
    public const NOTE = 'Moved onto the workflow engine from the earlier approval flow.';

    /** @return int how many requests were started */
    public static function start(): int
    {
        $engine = app(WorkflowEngine::class);
        $morph = (new AccountOpeningRequest)->getMorphClass();
        $started = 0;

        // Compared in PHP: subject_id is text and the request id a uuid, which PostgreSQL will not compare directly.
        $hasCase = WorkflowInstance::query()->where('subject_type', $morph)->pluck('subject_id')->flip();
        $waiting = AccountOpeningRequest::withTrashed()->orderBy('created_at')->pluck('id')
            ->reject(fn (string $id) => $hasCase->has($id));

        foreach ($waiting as $id) {
            $request = AccountOpeningRequest::withTrashed()->findOrFail($id);
            $acknowledged = $request->cbs_status === 'acknowledged';
            if (! $acknowledged) {
                $request->forceFill(['locked_at' => null])->save();
            }

            $engine->adopt($request, $acknowledged ? 'completed' : 'maker', User::query()->find($request->created_by ?? $request->submitted_by), self::NOTE);
            $started++;
        }

        return $started;
    }
}
