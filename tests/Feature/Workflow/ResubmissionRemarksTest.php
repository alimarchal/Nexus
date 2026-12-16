<?php

use App\Models\AccountOpeningRequest;
use App\Models\WorkflowEvent;
use App\Models\WorkflowObservation;
use App\Models\WorkflowTransition;
use App\Services\AccountOpeningWorkflow;
use Database\Seeders\BajkAccountOpeningSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Storage;
use Tests\Support\AofActors;

/*
 * Issue #329: when the Inputter sends a returned form again, they write remarks (what they corrected). The remarks are
 * required while the "resubmit" step of the workflow requires a reason (Settings > Workflows), on both ways back: a
 * return by the branch checker and a data change asked for by observations. The checker sees them on the request page.
 */
beforeEach(function (): void {
    coreBankingAnswers();
    Storage::fake('public');
    Storage::fake('local');
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(BajkAccountOpeningSeeder::class);
    AofActors::create($this);
    $this->workflow = app(AccountOpeningWorkflow::class);
});

/** Submitted, then returned by the branch checker: back with the Inputter at the start stage. */
function returnedForRemarks(object $test, AccountOpeningRequest $request): AccountOpeningRequest
{
    $test->workflow->submit($request->fresh(), $test->maker);

    return AofActors::act($request->fresh(), $test->checker, 'return', ['reason' => 'CNIC copy missing'])->fresh();
}

/** Sent to the desk, observed, and sent down to the Inputter for a data change (Inputter correction). */
function sentDownForRemarks(object $test): AccountOpeningRequest
{
    $request = AofActors::toDesk($test, completeAof($test, $test->maker));
    $test->workflow->engine()->pick($test->workflow->instance($request), $test->officer);
    WorkflowObservation::query()->create([
        'instance_id' => $request->fresh()->workflow_instance_id, 'field_key' => 'contacts.mobile', 'field_label' => 'Mobile',
        'body' => 'Mobile number is missing', 'status' => 'draft', 'raised_stage_key' => 'desk_review', 'raised_by' => $test->officer->id, 'raised_by_name' => $test->officer->name,
    ]);
    AofActors::act($request->fresh(), $test->officer, 'observe');

    return AofActors::act($request->fresh(), $test->checker, 'send_to_maker', ['reason' => 'Change the mobile number'])->fresh();
}

test('a returned form cannot be resubmitted without remarks', function (): void {
    $request = returnedForRemarks($this, completeAof($this, $this->maker));

    actAs($this, $this->maker)->from(route('account-openings.show', $request))
        ->post(route('account-openings.submit', $request))
        ->assertRedirect(route('account-openings.show', $request))
        ->assertSessionHasErrors(['remarks' => 'Write your remarks: what you corrected, for the branch checker.']);

    expect($this->workflow->reviewStage($request->fresh()))->toBe('maker');
});

test('remarks on a returned form are saved on the resubmission and shown to the branch checker', function (string $edition): void {
    $request = returnedForRemarks($this, $edition === 'old' ? completeOldAof($this, $this->maker) : completeAof($this, $this->maker));

    submitAs($this, $this->maker, $request, 'Re-attached the CNIC copy');

    expect($this->workflow->reviewStage($request->fresh()))->toBe('branch_check')
        ->and(WorkflowEvent::query()->where('instance_id', $request->workflow_instance_id)->where('action', 'submit')->latest('id')->value('reason'))->toBe('Re-attached the CNIC copy');

    actAs($this, $this->checker)->get(route('account-openings.show', $request))->assertOk()
        ->assertSee('data-resubmission-remarks', false)
        ->assertSee("Inputter's remarks", false)
        ->assertSee('Re-attached the CNIC copy')
        ->assertSee('data-history-remarks', false);
})->with(['new form' => 'new', 'old form' => 'old']);

test('a form sent down for a data change needs remarks, and they are saved on the resubmit', function (): void {
    $request = sentDownForRemarks($this);

    actAs($this, $this->maker)->from(route('account-openings.show', $request))
        ->post(route('account-openings.submit', $request))
        ->assertSessionHasErrors('remarks');

    submitAs($this, $this->maker, $request, 'Added the mobile number');

    expect($this->workflow->reviewStage($request->fresh()))->toBe('branch_observation')
        ->and(WorkflowEvent::query()->where('instance_id', $request->workflow_instance_id)->where('action', 'resubmit')->value('reason'))->toBe('Added the mobile number');
});

test('the inputter gets a remarks box only when sending a returned form again', function (): void {
    $request = completeAof($this, $this->maker);

    actAs($this, $this->maker)->get(route('account-openings.show', $request))->assertOk()
        ->assertDontSee('data-remarks-panel', false);

    submitAs($this, $this->maker, $request);
    expect($this->workflow->reviewStage($request->fresh()))->toBe('branch_check');

    AofActors::act($request->fresh(), $this->checker, 'return', ['reason' => 'CNIC copy missing']);

    actAs($this, $this->maker)->get(route('account-openings.show', $request))->assertOk()
        ->assertSee('data-remarks-panel', false)
        ->assertSee('Your remarks');
});

test('remarks are optional when the resubmit step does not require a reason', function (): void {
    WorkflowTransition::query()->where('action', 'resubmit')->update(['requires_reason' => false]);
    $request = returnedForRemarks($this, completeAof($this, $this->maker));

    submitAs($this, $this->maker, $request);

    expect($this->workflow->reviewStage($request->fresh()))->toBe('branch_check');
});

test('remarks are shown as text, not markup', function (): void {
    $request = returnedForRemarks($this, completeAof($this, $this->maker));

    submitAs($this, $this->maker, $request, '<script>alert(1)</script>');

    actAs($this, $this->checker)->get(route('account-openings.show', $request))->assertOk()
        ->assertDontSee('<script>alert(1)</script>', false)
        ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
});
