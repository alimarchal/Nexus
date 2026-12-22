<?php

use App\Models\AccountOpeningRequest;
use App\Models\AccountProduct;
use App\Models\AccountPurpose;
use App\Models\Country;
use App\Models\Currency;
use App\Models\CustomerCategory;
use App\Models\DocumentRequirement;
use App\Models\Gender;
use App\Models\IdentificationDocumentType;
use App\Models\IncomeSource;
use App\Models\MaritalStatus;
use App\Models\OperatingInstruction;
use App\Models\Profession;
use App\Models\Relationship;
use App\Models\User;
use App\Models\WorkflowTransition;
use App\Services\AccountOpeningWorkflow;
use App\Services\CoreBanking\CoreBankingSandbox;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Unit');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

/*
| Account opening (AOF) helpers shared by the maker-checker and regional approval tests.
*/

/**
 * Switch the acting user. Jetstream's AuthenticateSession compares the session's password hash with
 * the current user's, so a second user in the same test needs a fresh session.
 */
function actAs(mixed $test, User $user): mixed
{
    $test->flushSession();

    return $test->actingAs($user);
}

function pngFile(string $name): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));
}

/**
 * Start an AOF as $user and fill all six steps through the real endpoints.
 */
function completeAof(mixed $test, User $user): AccountOpeningRequest
{
    $response = actAs($test, $user)->post(route('account-openings.store'), [
        'branch_id' => $test->branch->id,
        'aof_form_type' => AccountOpeningRequest::FORM_INDIVIDUAL,
        'customer_category_id' => CustomerCategory::code('INDIVIDUAL')->firstOrFail()->id,
        'request_date' => now()->toDateString(),
    ])->assertRedirect();

    preg_match('/account-openings\/([0-9a-f-]{36})\//', $response->headers->get('Location'), $matches);
    $request = AccountOpeningRequest::findOrFail($matches[1]);

    $put = fn (string $step, array $data) => actAs($test, $user)
        ->put(route('account-openings.steps.update', [$request, $step]), $data)
        ->assertSessionHasNoErrors();

    $put('cif', requiredCifFields(['full_name' => 'Ali Raza', 'date_of_birth' => '1990-05-04']));
    $put('identification', [
        'identifications' => [['identification_document_type_id' => IdentificationDocumentType::code('CNIC')->firstOrFail()->id, 'document_number' => '81303-1234567-1']],
        'addresses' => ['permanent_residential' => ['city' => 'Muzaffarabad']],
        'contacts' => ['mobile' => [1 => ['country_code' => '+92', 'value' => '3008169924']]],
    ]);
    $put('compliance', ['is_pep' => 0]);
    $put('account', [
        'title_of_account' => 'Ali Raza', 'opening_date' => now()->toDateString(),
        'account_product_id' => AccountProduct::code('PLS')->firstOrFail()->id,
        'currency_id' => Currency::code('PKR')->firstOrFail()->id,
        'operating_instruction_id' => OperatingInstruction::code('SINGLY')->firstOrFail()->id,
        'terms_and_conditions_accepted' => 1,
    ]);
    $put('holders', ['holders' => [[
        'customer_id' => $request->fresh()->customer_id, 'holder_role' => 'primary', 'is_signatory' => 1,
        'signature_image' => pngFile('sig.png'), 'thumb_image' => pngFile('thumb.png'),
    ]]]);
    $put('cdd', [
        'income_sources' => [IncomeSource::code('SALARIED')->firstOrFail()->id],
        'account_purposes' => [AccountPurpose::code('SAVING')->firstOrFail()->id],
        'documents' => mandatoryDocuments($request),
        'proscribed_list_cleared' => 1,
    ]);

    return $request->fresh();
}

/** Clicks a workflow button on the request page as it looks now, with the page's form version. */
function clickAction(mixed $test, User $user, AccountOpeningRequest $request, WorkflowTransition $transition, array $input = []): TestResponse
{
    $workflow = app(AccountOpeningWorkflow::class);

    return actAs($test, $user)->post(route('account-openings.workflow.perform', [$request, $transition]), [
        'form_version' => $workflow->formVersion($workflow->instance($request->fresh())), ...$input,
    ]);
}

/**
 * Every field marked * on step 1 for an individual.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function requiredCifFields(array $overrides = []): array
{
    $pakistan = Country::where('iso2', 'PK')->firstOrFail()->id;

    return [
        'full_name' => 'Ali Raza',
        'date_of_birth' => '1990-05-04',
        'gender_id' => Gender::code('MALE')->firstOrFail()->id,
        'parentage_relationship_id' => Relationship::where('context_parentage', true)->firstOrFail()->id,
        'mother_maiden_name' => 'Amina Bibi',
        'marital_status_id' => MaritalStatus::firstOrFail()->id,
        'residence_country_id' => $pakistan,
        'profession_id' => Profession::where('code', 'PROF_OTHERS')->firstOrFail()->id,
        'nationalities' => [$pakistan],
        ...$overrides,
    ];
}

/**
 * A file for every mandatory document of the request's customer category, as the checklist on step 6 sends them.
 *
 * @return array<string, array<string, mixed>>
 */
function mandatoryDocuments(AccountOpeningRequest $request): array
{
    return DocumentRequirement::where('customer_category_id', $request->customer->customer_category_id)
        ->where('is_mandatory', true)
        ->pluck('document_type_id')
        ->mapWithKeys(fn (string $id): array => [$id => ['status' => 'received', 'file' => UploadedFile::fake()->create('document.pdf', 5, 'application/pdf')]])
        ->all();
}

function submitAs(mixed $test, User $user, AccountOpeningRequest $request, ?string $remarks = null): void
{
    actAs($test, $user)->post(route('account-openings.submit', $request), $remarks === null ? [] : ['remarks' => $remarks])->assertRedirect(route('account-openings.show', $request));
}

/**
 * Every mandatory field of a single individual account.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function completeIndividual(array $overrides = []): array
{
    return [
        'account_nature' => 'individual', 'individual_kind' => 'single',
        'account_currency' => 'pkr', 'pkr_account_types' => ['current'],
        'title_of_account' => 'Ali Raza', 'key_word' => 'Kashmir2026',
        'mailing_tehsil_district' => 'Muzaffarabad', 'mailing_city' => 'Muzaffarabad', 'mailing_telephone' => '05822-1234',
        'a1_name' => 'Ali Raza', 'a1_parent_relation' => 'so', 'a1_parent_name' => 'Hussain Raza', 'a1_gender' => 'male',
        'a1_marital_status' => 'married', 'a1_nationality' => 'Pakistani', 'a1_country_of_residence' => 'Pakistan', 'a1_occupation' => 'private_service',
        'introducer_name' => 'Imran Khan', 'introducer_bank_branch' => 'BAJK Main Branch', 'introducer_account_no' => '0012345',
        'authorized_by_name' => 'Manager One', 'authorized_by_employee_no' => 'E-1', 'checker_name' => 'Checker One', 'checker_employee_no' => 'E-2',
        'terms_accepted' => '1',
        ...$overrides,
    ];
}

/**
 * Start an old (paper) AOF as $user and fill every mandatory field.
 */
function completeOldAof(mixed $test, User $user): AccountOpeningRequest
{
    actAs($test, $user)->post(route('account-openings.store'), [
        'form_edition' => 'old',
        'branch_id' => $test->branch->id,
        'request_date' => now()->toDateString(),
    ])->assertSessionHasNoErrors()->assertRedirect();

    $request = AccountOpeningRequest::query()->latest('created_at')->latest('id')->firstOrFail();
    actAs($test, $user)->put(route('account-openings.paper.update', $request), ['data' => completeIndividual()])->assertSessionHasNoErrors();

    return $request->fresh();
}

/** Core banking answers through the sandbox, or always with the given response. */
function coreBankingAnswers(?PromiseInterface $response = null): void
{
    Http::swap(new Factory);
    Http::fake(['*' => $response ?? function (Request $request) {
        [$status, $body] = app(CoreBankingSandbox::class)->receive(json_decode($request->body(), true), $request->header('Idempotency-Key')[0] ?? null, $request->header('X-Nexus-Edition')[0] ?? 'new');

        return Http::response($body, $status);
    }]);
}
