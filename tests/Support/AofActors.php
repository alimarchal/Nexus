<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\AccountOpeningRequest;
use App\Models\Branch;
use App\Models\Region;
use App\Models\RiskCategory;
use App\Models\User;
use App\Models\WorkflowQueueMember;
use App\Services\AccountOpeningWorkflow;
use App\Services\Workflow\Subjects\AccountOpeningSubject;
use App\Support\Workflow\AofStandardRoute;

/**
 * The people of the "AOF standard" route for one branch: branch maker and checker, a desk officer on the branch's
 * region queue (and a second one), the desk manager and a Compliance officer on the Compliance queue. Needs
 * RolesAndPermissionsSeeder (and BajkAccountOpeningSeeder for completeAof).
 */
final class AofActors
{
    /**
     * Sets $test->region, ->branch, ->maker, ->checker, ->officer, ->officerTwo, ->manager and ->compliance.
     */
    public static function create(object $test, ?Branch $branch = null): void
    {
        $test->region ??= Region::factory()->create(['name' => 'Muzaffarabad']);
        $test->branch = $branch ?? Branch::factory()->create(['region_id' => $test->region->id]);
        $regionQueue = WorkflowQueueMember::regionQueue((int) $test->branch->region_id);

        $person = function (string $name, array $roles, array $attributes = [], ?string $queue = null): User {
            $user = User::factory()->create(['name' => $name, ...$attributes]);
            $user->assignRole($roles);
            if ($queue !== null) {
                WorkflowQueueMember::query()->create(['queue_key' => $queue, 'user_id' => $user->id]);
            }

            return $user;
        };

        $test->maker = $person('Branch Maker', ['branch', 'aof-branch-maker'], ['branch_id' => $test->branch->id]);
        $test->checker = $person('Branch Manager', ['branch', 'aof-branch-checker'], ['branch_id' => $test->branch->id]);
        $test->officer = $person('Desk Officer', ['aof-desk-officer'], [], $regionQueue);
        $test->officerTwo = $person('Desk Officer Two', ['aof-desk-officer'], [], $regionQueue);
        $test->manager = $person('Desk Manager', ['aof-desk-manager']);
        $test->compliance = $person('Compliance Officer', ['aof-compliance'], [], AofStandardRoute::COMPLIANCE_QUEUE);
    }

    public static function act(AccountOpeningRequest $request, User $user, string $action, array $input = []): AccountOpeningRequest
    {
        app(AccountOpeningWorkflow::class)->perform($request->fresh(), $user, $action, $input);

        return $request->fresh();
    }

    /** Maker submits and the branch checker approves: the case waits at the Operations desk. */
    public static function toDesk(object $test, AccountOpeningRequest $request): AccountOpeningRequest
    {
        app(AccountOpeningWorkflow::class)->submit($request->fresh(), $test->maker);

        return self::act($request, $test->checker, 'approve');
    }

    /** The officer holding the case sets its risk category (needed to approve it or send it to Compliance). */
    public static function rate(object $test, AccountOpeningRequest $request, string $risk = 'LOW'): AccountOpeningRequest
    {
        app(AccountOpeningSubject::class)->setRiskCategory($request->fresh(), $test->officer, RiskCategory::query()->where('code', $risk)->firstOrFail());

        return $request->fresh();
    }

    /** The officer picks the case, sets the risk category and approves: it waits for the desk manager. */
    public static function toManager(object $test, AccountOpeningRequest $request, string $risk = 'LOW'): AccountOpeningRequest
    {
        $request = self::toDesk($test, $request);
        app(AccountOpeningWorkflow::class)->engine()->pick(app(AccountOpeningWorkflow::class)->instance($request), $test->officer);
        app(AccountOpeningSubject::class)->setRiskCategory($request, $test->officer, RiskCategory::query()->where('code', $risk)->firstOrFail());

        return self::act($request, $test->officer, 'approve');
    }

    /** All the way: the desk manager pushes to core banking. */
    public static function pushed(object $test, AccountOpeningRequest $request): AccountOpeningRequest
    {
        return self::act(self::toManager($test, $request), $test->manager, 'push_core_banking');
    }
}
