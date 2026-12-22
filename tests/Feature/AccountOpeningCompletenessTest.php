<?php

use App\Models\AccountOpeningRequest;
use App\Models\AccountProduct;
use App\Models\AccountPurpose;
use App\Models\BusinessNature;
use App\Models\Currency;
use App\Models\CustomerCategory;
use App\Models\DocumentRequirement;
use App\Models\IncomeSource;
use App\Models\OperatingInstruction;
use App\Models\Profession;
use App\Models\RiskCategory;
use App\Services\AccountOpeningWorkflow;
use App\Services\Workflow\Subjects\AccountOpeningSubject;
use Database\Seeders\BajkAccountOpeningSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Support\AofActors;

beforeEach(function (): void {
    Storage::fake('public');
    Storage::fake('local');
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(BajkAccountOpeningSeeder::class);
    AofActors::create($this);
    $this->workflow = app(AccountOpeningWorkflow::class);
});

function saveStep(mixed $test, AccountOpeningRequest $request, string $step, array $data): TestResponse
{
    return actAs($test, $test->maker)->put(route('account-openings.steps.update', [$request, $step]), $data);
}

function accountStep(array $overrides = []): array
{
    return [
        'title_of_account' => 'Ali Raza', 'opening_date' => now()->toDateString(),
        'account_product_id' => AccountProduct::code('PLS')->firstOrFail()->id,
        'currency_id' => Currency::code('PKR')->firstOrFail()->id,
        'operating_instruction_id' => OperatingInstruction::code('SINGLY')->firstOrFail()->id,
        'terms_and_conditions_accepted' => 1,
        ...$overrides,
    ];
}

function cddStep(array $overrides = []): array
{
    return [
        'income_sources' => [IncomeSource::code('SALARIED')->firstOrFail()->id],
        'account_purposes' => [AccountPurpose::code('SAVING')->firstOrFail()->id],
        ...$overrides,
    ];
}

function expectNotSubmitted(mixed $test, AccountOpeningRequest $request, string ...$missing): void
{
    actAs($test, $test->maker)->post(route('account-openings.submit', $request))->assertSessionHas('error');

    expect(session('error'))->toContain(...$missing)->and($request->fresh()->status)->toBe('draft');
}

// ---------------------------------------------------------------- #332

test('a complete form is submitted', function (): void {
    $request = completeAof($this, $this->maker);

    actAs($this, $this->maker)->get(route('account-openings.show', $request))->assertOk()->assertDontSee('data-missing-items', false);
    submitAs($this, $this->maker, $request);

    expect($request->fresh()->status)->toBe('submitted');
});

test('save and exit keeps a draft without the terms, but it cannot be submitted', function (): void {
    $request = completeAof($this, $this->maker);
    saveStep($this, $request, 'account', accountStep(['terms_and_conditions_accepted' => 0, 'save_and_exit' => 1]))->assertSessionHasNoErrors();

    expectNotSubmitted($this, $request, 'Account, Products & Services: Terms & Conditions not accepted');

    actAs($this, $this->maker)->get(route('account-openings.show', $request))
        ->assertSee('data-missing-items', false)->assertSee('Terms & Conditions not accepted')->assertSee('Add 1 missing item to submit');
});

test('a signatory without a signature or thumb impression blocks the submit', function (): void {
    $request = completeAof($this, $this->maker);
    $request->account->holders->sole()->specimenSignatures()->update(['signature_image_path' => null, 'thumb_left_image_path' => null]);

    expectNotSubmitted($this, $request, 'Specimen signature of Ali Raza', 'Thumb impression of Ali Raza');
});

test('a form with no signatory at all cannot be submitted', function (): void {
    $request = completeAof($this, $this->maker);
    $request->account->holders()->update(['is_signatory' => false]);

    expectNotSubmitted($this, $request, 'No applicant is marked as a signatory');
});

test('fields marked with a star on step 1 are named when they are missing', function (): void {
    $request = completeAof($this, $this->maker);
    $partial = requiredCifFields(['profession_id' => null, 'nationalities' => []]);

    config(['account_opening.strict_steps' => true]);

    // Save & Continue keeps the answers but stays on the step.
    saveStep($this, $request, 'cif', $partial)
        ->assertRedirect(route('account-openings.steps.edit', [$request, 'cif']))
        ->assertSessionHas('error', 'Your changes are saved, but this step is not complete yet. Still missing: Profession, Nationality (1).');

    expectNotSubmitted($this, $request, 'Customer Information', 'Profession', 'Nationality (1)');
});

test('a mandatory document needs a file, whatever its status says', function (string $status): void {
    $request = completeAof($this, $this->maker);
    $required = DocumentRequirement::with('documentType')->where('customer_category_id', $request->customer->customer_category_id)->where('is_mandatory', true)->firstOrFail();
    $request->documents()->where('document_type_id', $required->document_type_id)->update(['file_path' => null, 'status' => $status]);

    expectNotSubmitted($this, $request, $required->documentType->name);
})->with(['pending', 'received', 'waived']);

test('a document that depends on the profession is required only for that profession', function (): void {
    $request = completeAof($this, $this->maker);
    $payslip = DocumentRequirement::with('documentType')->where('customer_category_id', $request->customer->customer_category_id)
        ->where('applies_when', 'profession IN (GOVT_SERVICE, PRIVATE_SERVICE)')->sole();

    $request->customer->individual->update(['profession_id' => Profession::where('code', 'GOVT_SERVICE')->sole()->id]);
    expectNotSubmitted($this, $request, $payslip->documentType->name);

    saveStep($this, $request, 'cdd', cddStep(['documents' => [
        $payslip->document_type_id => ['status' => 'received', 'file' => UploadedFile::fake()->create('slip.pdf', 5, 'application/pdf')],
    ]]))->assertSessionHasNoErrors();
    submitAs($this, $this->maker, $request);

    expect($request->fresh()->status)->toBe('submitted');
});

test('an entity form without its documents is refused; one whose condition is for people to judge may be waived', function (): void {
    actAs($this, $this->maker)->post(route('account-openings.store'), [
        'branch_id' => $this->branch->id, 'aof_form_type' => AccountOpeningRequest::FORM_ENTITY,
        'customer_category_id' => CustomerCategory::code('PARTNERSHIP')->firstOrFail()->id,
        'request_date' => now()->toDateString(), 'economic_sector_code' => '1234',
    ])->assertSessionHasNoErrors();
    $request = AccountOpeningRequest::query()->latest('id')->firstOrFail();

    saveStep($this, $request, 'cif', ['business_name' => 'Test Traders', 'business_nature_id' => BusinessNature::firstOrFail()->id])->assertSessionHasNoErrors();
    saveStep($this, $request, 'identification', [
        'addresses' => ['registered_business' => ['city' => 'Muzaffarabad']],
        'contacts' => ['mobile' => [1 => ['country_code' => '+92', 'value' => '3008169924']]],
    ])->assertSessionHasNoErrors();
    saveStep($this, $request, 'compliance', ['is_pep' => 0])->assertSessionHasNoErrors();
    saveStep($this, $request, 'account', accountStep())->assertSessionHasNoErrors();
    saveStep($this, $request, 'holders', ['holders' => [[
        'customer_id' => $request->fresh()->customer_id, 'holder_role' => 'primary', 'is_signatory' => 1,
        'signature_image' => pngFile('sig.png'), 'thumb_image' => pngFile('thumb.png'),
    ]]])->assertSessionHasNoErrors();
    $cdd = cddStep([
        'income_sources' => [IncomeSource::active()->forForm('entity')->firstOrFail()->id],
        'account_purposes' => [AccountPurpose::active()->forForm('entity')->firstOrFail()->id],
    ]);
    saveStep($this, $request, 'cdd', $cdd)->assertSessionHasNoErrors();

    $required = DocumentRequirement::with('documentType')->where('customer_category_id', $request->customer->customer_category_id)->where('is_mandatory', true)->get();
    expectNotSubmitted($this, $request, ...$required->pluck('documentType.name')->all());

    $documents = mandatoryDocuments($request);
    foreach ($required->whereNotNull('applies_when') as $requirement) {
        $documents[$requirement->document_type_id] = ['status' => 'waived'];
    }
    saveStep($this, $request, 'cdd', [...$cdd, 'documents' => $documents])->assertSessionHasNoErrors();
    submitAs($this, $this->maker, $request);

    expect($request->fresh()->status)->toBe('submitted');
});

// ---------------------------------------------------------------- #336

test('a page opened before the form changed cannot approve it', function (): void {
    $request = completeAof($this, $this->maker);
    submitAs($this, $this->maker, $request);
    $approve = $this->workflow->availableActions($request->fresh(), $this->checker)->firstWhere('action', 'approve');
    $oldPage = $this->workflow->formVersion($this->workflow->instance($request->fresh()));
    actAs($this, $this->checker)->get(route('account-openings.show', $request))->assertSee('name="form_version" value="'.$oldPage.'"', false);

    AofActors::act($request, $this->checker, 'return', ['reason' => 'Check the name']);
    saveStep($this, $request, 'cif', requiredCifFields(['full_name' => 'Different Person']))->assertSessionHasNoErrors();
    submitAs($this, $this->maker, $request, 'Name corrected');

    $url = route('account-openings.workflow.perform', [$request, $approve]);
    foreach ([['form_version' => $oldPage], []] as $input) {
        actAs($this, $this->checker)->post($url, $input)
            ->assertSessionHas('error', 'This form has changed since you opened it. Check it again below, then choose your action.');
        expect($this->workflow->reviewStage($request->fresh()))->toBe('branch_check');
    }

    clickAction($this, $this->checker, $request, $approve)->assertSessionHas('success');
    expect($this->workflow->reviewStage($request->fresh()))->toBe('desk_review');
});

test('viewing or printing the form does not make an open page out of date', function (): void {
    $request = completeAof($this, $this->maker);
    submitAs($this, $this->maker, $request);
    $instance = $this->workflow->instance($request->fresh());
    $version = $this->workflow->formVersion($instance);

    $this->workflow->engine()->record($instance, 'viewed', $this->checker);
    $this->workflow->engine()->record($instance, 'printed', $this->checker);

    expect($this->workflow->formVersion($instance))->toBe($version);
});

test('a button of another stage never runs, even with an up-to-date page', function (): void {
    $request = completeAof($this, $this->maker);
    submitAs($this, $this->maker, $request);
    $branchApprove = $this->workflow->availableActions($request->fresh(), $this->checker)->firstWhere('action', 'approve');
    AofActors::act($request, $this->checker, 'approve');
    $this->workflow->engine()->pick($this->workflow->instance($request->fresh()), $this->officer);
    app(AccountOpeningSubject::class)->setRiskCategory($request->fresh(), $this->officer, RiskCategory::query()->where('code', 'LOW')->sole());

    clickAction($this, $this->officer, $request, $branchApprove)->assertSessionHas('error');

    expect($this->workflow->reviewStage($request->fresh()))->toBe('desk_review');
});

// ---------------------------------------------------------------- #340

test('an amount over the limit is refused with a message and nothing is saved', function (string $field): void {
    $request = completeAof($this, $this->maker);

    saveStep($this, $request, 'cdd', cddStep([$field => '1000000000000']))
        ->assertSessionHasErrors([$field => 'The amount is too large. The most you can enter is 999,999,999,999.99.']);

    expect($request->fresh()->account->dueDiligences->sole()->{$field})->toBeNull();
})->with(['initial_deposit', 'monthly_income', 'monthly_net_income', 'expected_monthly_credit_amount', 'expected_monthly_debit_amount', 'expected_iftt_amount', 'expected_oftt_amount']);

test('the largest amount is saved exactly as typed', function (): void {
    $request = completeAof($this, $this->maker);

    saveStep($this, $request, 'cdd', cddStep(['expected_monthly_credit_amount' => '999999999999.99']))->assertSessionHasNoErrors();

    expect((string) $request->fresh()->account->dueDiligences->sole()->expected_monthly_credit_amount)->toBe('999999999999.99');
});

// ---------------------------------------------------------------- #350

test('the introducer months and years boxes stop at their limits in the browser', function (): void {
    $request = completeOldAof($this, $this->maker);
    $html = actAs($this, $this->maker)->get(route('account-openings.paper.edit', $request))->assertOk()->getContent();

    expect($html)->toMatch('/<input[^>]*step="1"[^>]*max="11"[^>]*name="data\[introducer_known_months\]"/')
        ->toMatch('/<input[^>]*step="1"[^>]*max="99"[^>]*name="data\[introducer_known_years\]"/');
});
