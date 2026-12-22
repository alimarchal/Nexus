<?php

use App\Models\AccountOpeningRequest;
use App\Models\IdentificationDocumentType;
use App\Models\WorkflowObservation;
use App\Services\AccountOpeningWorkflow;
use Database\Seeders\BajkAccountOpeningSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Support\AofActors;

/*
 * Issue #335: during an Inputter correction only the steps the open observations are about can be opened or saved, on
 * the server too. An observation about the whole form leaves every step open. Either way the branch checker and the
 * Regional Officer see every change of the correction, with the ones no observation names flagged.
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

/** The officer observes one field ($fieldKey null: the whole form) and the checker sends the form down for a data change. */
function inCorrection(object $test, ?string $fieldKey, string $label = 'Mobile'): AccountOpeningRequest
{
    $request = AofActors::toDesk($test, completeAof($test, $test->maker));
    $test->workflow->engine()->pick($test->workflow->instance($request), $test->officer);
    WorkflowObservation::query()->create([
        'instance_id' => $request->fresh()->workflow_instance_id, 'field_key' => $fieldKey, 'field_label' => $fieldKey === null ? null : $label,
        'body' => 'Please correct this', 'status' => 'draft', 'raised_stage_key' => 'desk_review', 'raised_by' => $test->officer->id, 'raised_by_name' => $test->officer->name,
    ]);
    AofActors::act($request, $test->officer, 'observe');

    return AofActors::act($request, $test->checker, 'send_to_maker', ['reason' => 'Correct what the desk asks'])->fresh();
}

function changeMobile(object $test, AccountOpeningRequest $request, string $number): TestResponse
{
    return actAs($test, $test->maker)->put(route('account-openings.steps.update', [$request, 'identification']), [
        'identifications' => [['identification_document_type_id' => IdentificationDocumentType::code('CNIC')->firstOrFail()->id, 'document_number' => '81303-1234567-1']],
        'addresses' => ['permanent_residential' => ['city' => 'Muzaffarabad']],
        'contacts' => ['mobile' => [1 => ['country_code' => '+92', 'value' => $number]]],
    ]);
}

test('only the steps an observation is about can be opened and saved during a correction', function (): void {
    $request = inCorrection($this, 'customer_due_diligence.monthly_income', 'Monthly Income');

    expect($this->workflow->correctionSteps($request))->toBe(['cdd']);

    actAs($this, $this->maker)->get(route('account-openings.steps.edit', [$request, 'cdd']))->assertOk();
    actAs($this, $this->maker)->get(route('account-openings.steps.edit', [$request, 'cif']))
        ->assertRedirect(route('account-openings.show', $request))
        ->assertSessionHas('error', 'This correction is only for what the observations ask about: you can change “Due Diligence & Documents”. “Customer Information (CIF)” stays as it is.');
    actAs($this, $this->maker)->put(route('account-openings.steps.update', [$request, 'cif']), requiredCifFields(['full_name' => 'Different Person']))
        ->assertRedirect(route('account-openings.show', $request))
        ->assertSessionHas('error');

    expect($request->fresh()->customer->individual->full_name)->toBe('Ali Raza');
});

test('an observation on the CIF section opens every step that section shows, and no other', function (): void {
    $request = inCorrection($this, 'customer_information_cif.mobile');

    expect($this->workflow->correctionSteps($request))->toBe(['cif', 'identification', 'compliance']);

    changeMobile($this, $request, '3001112222')->assertSessionHasNoErrors()->assertSessionMissing('error');
    actAs($this, $this->maker)->get(route('account-openings.steps.edit', [$request, 'account']))->assertSessionHas('error');
});

test('an observation about the whole form leaves every step open', function (): void {
    $request = inCorrection($this, null);

    expect($this->workflow->correctionSteps($request))->toBeNull();

    actAs($this, $this->maker)->get(route('account-openings.steps.edit', [$request, 'account']))->assertOk();
});

test('the branch checker sees every change of the correction, with the ones not asked for flagged', function (): void {
    $request = inCorrection($this, 'customer_information_cif.mobile');
    actAs($this, $this->maker)->put(route('account-openings.steps.update', [$request, 'cif']), requiredCifFields(['full_name' => 'Different Person']))->assertSessionHasNoErrors();
    changeMobile($this, $request, '3001112222')->assertSessionHasNoErrors();
    submitAs($this, $this->maker, $request, 'Mobile number corrected');

    $changes = collect($this->workflow->correctionChanges($request->fresh()));
    $name = $changes->first(fn (array $change) => str_contains($change['new'] ?? '', 'Different Person'));
    $mobile = $changes->first(fn (array $change) => str_contains($change['new'] ?? '', '3001112222'));

    expect($name['asked'])->toBeFalse()
        ->and($mobile['asked'])->toBeTrue();

    actAs($this, $this->checker)->get(route('account-openings.show', $request))->assertOk()
        ->assertSee('data-correction-changes', false)
        ->assertSee('data-changes-not-asked', false)
        ->assertSee('Different Person');

    // The list goes up with the form to the Regional Officer.
    WorkflowObservation::query()->where('instance_id', $request->workflow_instance_id)->update(['status' => 'answered']);
    AofActors::act($request, $this->checker, 'answer_up');
    expect($this->workflow->correctionChanges($request->fresh()))->not->toBe([]);
});
