<?php

use App\Models\AccountOpeningRequest;
use App\Models\WorkflowObservation;
use App\Services\AccountOpeningWorkflow;
use Database\Seeders\BajkAccountOpeningSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Storage;
use Tests\Support\AofActors;

/*
 * Issue #309: a form the Inputter corrected and sent again carries a "Resubmitted" tag in the approval lists and on the
 * request page, with the count, who sent it back, from which stage, when and why.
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

/**
 * Submitted, returned by the branch checker with this reason, corrected and submitted again.
 */
function resubmittedAfterReturn(object $test, ?AccountOpeningRequest $request = null, string $reason = 'CNIC copy missing'): AccountOpeningRequest
{
    $request ??= completeAof($test, $test->maker);

    if ($test->workflow->reviewStage($request->fresh()) === 'maker') {
        $test->workflow->submit($request->fresh(), $test->maker);
    }

    AofActors::act($request->fresh(), $test->checker, 'return', ['reason' => $reason]);
    $test->workflow->submit($request->fresh(), $test->maker, 'Corrected as asked');

    return $request->fresh();
}

test('a form returned by the branch checker and submitted again is tagged in the inbox, all requests and on its page', function (string $edition): void {
    $request = resubmittedAfterReturn($this, $edition === 'old' ? completeOldAof($this, $this->maker) : completeAof($this, $this->maker));

    expect($request->isResubmitted())->toBeTrue()
        ->and($request->lastReturnSummary())->toBe('Returned by Branch checker ('.$this->checker->name.') on '.now()->bank()->format('d-m-Y').': CNIC copy missing');

    foreach ([route('account-openings.inbox'), route('account-openings.index'), route('account-openings.show', $request)] as $url) {
        actAs($this, $this->checker)->get($url)->assertOk()
            ->assertSee('data-resubmitted="1"', false)
            ->assertSee('Resubmitted')
            ->assertSee('CNIC copy missing');
    }
})->with(['new form' => 'new', 'old form' => 'old']);

test('a first-time form never shows the tag, and a returned form does not show it while it is with the inputter', function (): void {
    $new = completeAof($this, $this->maker);
    $this->workflow->submit($new->fresh(), $this->maker);

    actAs($this, $this->checker)->get(route('account-openings.inbox'))->assertOk()
        ->assertSee($new->request_number)->assertDontSee('data-resubmitted=', false);

    $returned = AofActors::act($new->fresh(), $this->checker, 'return', ['reason' => 'Fix the address']);

    expect($returned->fresh()->isResubmitted())->toBeFalse();
    actAs($this, $this->maker)->get(route('account-openings.show', $returned))->assertOk()
        ->assertDontSee('data-resubmitted=', false)
        ->assertSee('Returned 1 time');
});

test('the count goes up after a second return', function (): void {
    $request = resubmittedAfterReturn($this);
    $request = resubmittedAfterReturn($this, $request, 'Signature does not match');

    expect($request->return_count)->toBe(2)
        ->and($request->lastReturnSummary())->toEndWith(': Signature does not match');

    actAs($this, $this->checker)->get(route('account-openings.inbox'))->assertOk()
        ->assertSee('data-resubmitted="2"', false)
        ->assertSee('Resubmitted ×2');
});

test('a form sent down with observations and resubmitted is tagged for the branch checker and, after answering up, for the Regional Officer', function (): void {
    $request = AofActors::toDesk($this, completeAof($this, $this->maker));
    $this->workflow->engine()->pick($this->workflow->instance($request), $this->officer);
    $observation = WorkflowObservation::query()->create([
        'instance_id' => $request->fresh()->workflow_instance_id, 'field_key' => 'contacts.mobile', 'field_label' => 'Mobile',
        'body' => 'Mobile number is missing', 'status' => 'draft', 'raised_stage_key' => 'desk_review', 'raised_by' => $this->officer->id, 'raised_by_name' => $this->officer->name,
    ]);
    $request = AofActors::act($request->fresh(), $this->officer, 'observe');
    $request = AofActors::act($request->fresh(), $this->checker, 'send_to_maker', ['reason' => 'Change the currency']);
    $request = AofActors::act($request->fresh(), $this->maker, 'resubmit', ['reason' => 'Changed the currency'])->fresh();

    expect($this->workflow->reviewStage($request))->toBe('branch_observation')
        ->and($request->isResubmitted())->toBeTrue()
        ->and($request->lastReturnSummary())->toContain($this->checker->name)->toEndWith(': Change the currency');

    actAs($this, $this->checker)->get(route('account-openings.inbox'))->assertOk()->assertSee('data-resubmitted="1"', false);

    $observation->update(['status' => 'answered']);
    $request = AofActors::act($request->fresh(), $this->checker, 'answer_up')->fresh();

    expect($this->workflow->reviewStage($request))->toBe('desk_review');
    // The Regional Officer sees it again among the cases they took part in.
    actAs($this, $this->officer)->get(route('account-openings.inbox', ['tab' => 'participated']))->assertOk()->assertSee('data-resubmitted="1"', false);
    actAs($this, $this->manager)->get(route('account-openings.desk.board'))->assertOk()->assertSee('data-resubmitted="1"', false);
});

test('the inbox and all requests filter resubmitted forms only', function (): void {
    $resubmitted = resubmittedAfterReturn($this);
    $new = completeAof($this, $this->maker);
    $this->workflow->submit($new->fresh(), $this->maker);

    actAs($this, $this->checker)->get(route('account-openings.inbox', ['resubmitted' => 1]))->assertOk()
        ->assertSee($resubmitted->request_number)->assertDontSee($new->request_number);

    actAs($this, $this->checker)->get(route('account-openings.index', ['filter' => ['returned' => 'resubmitted']]))->assertOk()
        ->assertSee($resubmitted->request_number)->assertDontSee($new->request_number);

    expect(AccountOpeningRequest::query()->resubmitted()->pluck('id')->all())->toBe([$resubmitted->id]);
});
