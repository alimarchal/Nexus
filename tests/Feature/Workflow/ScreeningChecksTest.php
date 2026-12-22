<?php

use App\Exceptions\AccountOpeningWorkflowException;
use App\Exceptions\WorkflowException;
use App\Models\AccountOpeningRequest;
use App\Models\RiskCategory;
use App\Services\AccountOpeningWorkflow;
use App\Services\Workflow\Subjects\AccountOpeningSubject;
use Database\Seeders\BajkAccountOpeningSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Storage;
use Tests\Support\AofActors;

/*
 * Issue #333: a Politically Exposed Person without the PEP declaration form, a PEP rated Low, or a name not cleared from
 * the proscribed list cannot be approved by the Regional Officer or confirmed by the Operations Manager.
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
});

/** The case waits with the officer, who holds it and has rated it. */
function ratedAtDesk(object $test, AccountOpeningRequest $request, string $risk = 'MEDIUM'): AccountOpeningRequest
{
    $request = AofActors::toDesk($test, $request);
    $test->workflow->engine()->pick($test->workflow->instance($request), $test->officer);

    return AofActors::rate($test, $request, $risk);
}

function notClearedFromProscribedList(AccountOpeningRequest $request): void
{
    $request->account->dueDiligences()->update(['proscribed_list_cleared' => false]);
}

test('a PEP without the declaration form is refused at the Regional Officer, and approved once it is attached', function (): void {
    $request = completeAof($this, $this->maker);
    $request->customer->update(['is_pep' => true, 'pep_form_attached' => false]);
    $request = ratedAtDesk($this, $request);

    expect(fn () => AofActors::act($request, $this->officer, 'approve'))
        ->toThrow(AccountOpeningWorkflowException::class, 'the PEP declaration form approved by Head Office is not attached');

    $request->customer->update(['pep_form_attached' => true]);

    expect(AofActors::act($request, $this->officer, 'approve')->workflowInstance->stageKey())->toBe('manager_confirm');
});

test('a name not cleared from the proscribed list is refused at the Regional Officer and at the Operations Manager', function (): void {
    $request = completeAof($this, $this->maker);
    notClearedFromProscribedList($request);
    $request = ratedAtDesk($this, $request);

    expect(fn () => AofActors::act($request, $this->officer, 'approve'))
        ->toThrow(AccountOpeningWorkflowException::class, 'not cleared from the proscribed list');

    $request->account->dueDiligences()->update(['proscribed_list_cleared' => true]);
    $request = AofActors::act($request, $this->officer, 'approve');
    notClearedFromProscribedList($request);

    expect(fn () => AofActors::act($request, $this->manager, 'push_core_banking'))
        ->toThrow(AccountOpeningWorkflowException::class, 'not cleared from the proscribed list')
        ->and($request->fresh()->workflowInstance->stageKey())->toBe('manager_confirm');
});

test('a PEP cannot be rated Low, nor approved with a Low rating given before the PEP was recorded', function (): void {
    $request = completeAof($this, $this->maker);
    $request = ratedAtDesk($this, $request, 'LOW');
    $request->customer->update(['is_pep' => true, 'pep_form_attached' => true]);

    expect(fn () => AofActors::act($request, $this->officer, 'approve'))
        ->toThrow(AccountOpeningWorkflowException::class, 'A Politically Exposed Person cannot be rated Low risk');

    $request = AofActors::rate($this, $request, 'MEDIUM');

    expect(fn () => app(AccountOpeningSubject::class)->setRiskCategory($request, $this->officer, RiskCategory::query()->where('code', 'LOW')->sole()))
        ->toThrow(WorkflowException::class, 'A Politically Exposed Person cannot be rated Low risk')
        ->and($request->fresh()->riskCategory->code)->toBe('MEDIUM')
        ->and(AofActors::act($request, $this->officer, 'approve')->workflowInstance->stageKey())->toBe('manager_confirm');
});

test('the refusal lists every problem in one message', function (): void {
    $request = completeAof($this, $this->maker);
    $request->customer->update(['is_pep' => true, 'pep_form_attached' => false]);
    notClearedFromProscribedList($request);
    $request = ratedAtDesk($this, $request);

    expect(fn () => AofActors::act($request, $this->officer, 'approve'))
        ->toThrow(AccountOpeningWorkflowException::class, 'is not attached (step 3). The customer\'s name is not cleared from the proscribed list');
});
