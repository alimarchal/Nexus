<?php

use App\Exceptions\WorkflowException;
use App\Models\AccountOpeningRequest;
use App\Models\Branch;
use App\Models\Region;
use App\Models\User;
use App\Models\WorkflowDefinition;
use App\Models\WorkflowEvent;
use App\Models\WorkflowQueueMember;
use App\Models\WorkflowTransition;
use App\Notifications\WorkflowActivity;
use App\Services\AccountOpeningWorkflow;
use App\Support\Workflow\AofStandardRoute;
use Database\Seeders\BajkAccountOpeningSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Storage;
use Tests\Support\AofActors;

/*
 * Issue #343: the Operations Manager can reassign a form waiting for their confirmation to a Regional Officer they choose,
 * of any region, with a reason. The form goes back to the Regional Officer stage, held by that officer.
 */
beforeEach(function (): void {
    config(['core_banking.editions.new.endpoint' => null, 'core_banking.editions.old.endpoint' => null, 'core_banking.sandbox.enabled' => true, 'core_banking.sandbox.token' => null]);
    Storage::fake('public');
    Storage::fake('local');
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(BajkAccountOpeningSeeder::class);
    AofActors::create($this);
    $this->workflow = app(AccountOpeningWorkflow::class);
    coreBankingAnswers();

    $kotli = Region::factory()->create(['name' => 'Kotli']);
    Branch::factory()->create(['region_id' => $kotli->id]);
    $this->kotliOfficer = User::factory()->create(['name' => 'Kotli Officer']);
    $this->kotliOfficer->assignRole('aof-desk-officer');
    WorkflowQueueMember::query()->create(['queue_key' => WorkflowQueueMember::regionQueue((int) $kotli->id), 'user_id' => $this->kotliOfficer->id]);
});

function reassignFromManager(object $test, AccountOpeningRequest $request, ?User $to, string $reason = 'Second review by another officer'): void
{
    $test->workflow->engine()->reassign($test->workflow->instance($request->fresh()), $test->manager, $to, $reason);
}

test('the Operations Manager reassigns a form waiting for them to a chosen officer, who approves it again', function (): void {
    $request = AofActors::toManager($this, completeAof($this, $this->maker), 'MEDIUM');

    reassignFromManager($this, $request, $this->officerTwo);

    $instance = $this->workflow->instance($request->fresh());
    $event = WorkflowEvent::query()->where('instance_id', $instance->id)->where('action', 'reassign')->sole();
    expect($instance->stageKey())->toBe('desk_review')
        ->and($instance->assigned_user_id)->toBe($this->officerTwo->id)
        ->and($event->actor_user_id)->toBe($this->manager->id)
        ->and($event->reason)->toBe('Second review by another officer')
        ->and($event->note)->toBe('Reassigned to Desk Officer Two.')
        ->and($this->officerTwo->fresh()->unreadNotifications->where('type', WorkflowActivity::class))->toHaveCount(1);

    expect(AofActors::act($request, $this->officerTwo, 'approve')->workflowInstance->stageKey())->toBe('manager_confirm');
});

test('the form can go to an officer of another region, or back to the officer who approved it', function (string $officerName): void {
    $officer = $this->{$officerName};
    $request = AofActors::toManager($this, completeAof($this, $this->maker), 'MEDIUM');

    reassignFromManager($this, $request, $officer);

    expect($this->workflow->instance($request->fresh())->assigned_user_id)->toBe($officer->id)
        ->and(AofActors::act($request, $officer, 'approve')->workflowInstance->stageKey())->toBe('manager_confirm');
})->with(['kotliOfficer', 'officer']);

test('a reassignment needs a reason, a desk officer, and the Operations Manager', function (): void {
    $request = AofActors::toManager($this, completeAof($this, $this->maker), 'MEDIUM');

    expect(fn () => reassignFromManager($this, $request, $this->officerTwo, '  '))->toThrow(WorkflowException::class, 'A reason is required')
        ->and(fn () => reassignFromManager($this, $request, $this->checker))->toThrow(WorkflowException::class, 'Branch Manager cannot work cases in "Regional Officer"')
        ->and(fn () => $this->workflow->engine()->reassign($this->workflow->instance($request->fresh()), $this->officer, $this->officerTwo, 'x'))
        ->toThrow(WorkflowException::class, 'Only the Operations Manager can reassign cases.')
        ->and($this->workflow->instance($request->fresh())->stageKey())->toBe('manager_confirm');
});

test('reassign is not a plain button, and the request page shows the Reassign form at the Operations Manager stage', function (): void {
    $request = AofActors::toManager($this, completeAof($this, $this->maker), 'MEDIUM');
    $reassign = WorkflowTransition::query()->where('action', 'reassign')->sole();

    expect($this->workflow->availableActions($request->fresh(), $this->manager)->pluck('action'))->not->toContain('reassign');
    clickAction($this, $this->manager, $request, $reassign, ['reason' => 'x'])->assertSessionHas('error');

    actAs($this, $this->manager)->get(route('account-openings.show', $request))->assertOk()
        ->assertSee('data-reassign-form', false)
        ->assertSee('Kotli Officer');
    actAs($this, $this->manager)->post(route('account-openings.workflow.reassign', $request), ['user_id' => $this->kotliOfficer->id, 'reason' => 'Cover for leave'])
        ->assertSessionHas('success', 'Reassigned to Kotli Officer.');

    expect($this->workflow->instance($request->fresh())->assigned_user_id)->toBe($this->kotliOfficer->id);
});

test('the migration adds the reassign route to an installed version that lacks it', function (): void {
    WorkflowTransition::query()->where('action', 'reassign')->delete();
    $migration = require database_path('migrations/2026_12_22_060235_let_operations_manager_reassign_to_a_regional_officer.php');

    $migration->up();
    $migration->up();

    $version = WorkflowDefinition::query()->where('key', AofStandardRoute::KEY)->sole()->activeVersion;
    $added = WorkflowTransition::query()->where('version_id', $version->id)->where('action', 'reassign')->sole();
    expect($added->from->key)->toBe('manager_confirm')
        ->and($added->to->key)->toBe('desk_review')
        ->and($added->requires_reason)->toBeTrue();
});
