<?php

use App\Models\Account;
use App\Models\AccountOpeningRequest;
use App\Models\AccountProduct;
use App\Models\AccountPurpose;
use App\Models\Branch;
use App\Models\Country;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\CustomerCategory;
use App\Models\Gender;
use App\Models\IdentificationDocumentType;
use App\Models\IncomeSource;
use App\Models\OperatingInstruction;
use App\Models\SpecialCategory;
use App\Models\TransactionMode;
use App\Models\User;
use Database\Seeders\BajkAccountOpeningSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    // The module migration seeds these; firstOrCreate keeps the test idempotent.
    foreach ([
        'view account openings',
        'create account openings',
        'edit account openings',
        'delete account openings',
        'approve account openings',
    ] as $permission) {
        Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
    }

    Role::firstOrCreate(['name' => 'super-admin'])->givePermissionTo(Permission::all());

    $this->seed(BajkAccountOpeningSeeder::class);

    $this->admin = User::factory()->create();
    $this->admin->assignRole('super-admin');

    $this->branch = Branch::factory()->create();
});

/**
 * Start an AOF and return the request, so each step test can build on it.
 */
function startAccountOpening(mixed $test, string $categoryCode = 'INDIVIDUAL'): AccountOpeningRequest
{
    $category = CustomerCategory::code($categoryCode)->firstOrFail();

    $test->actingAs($test->admin)->post(route('account-openings.store'), [
        'branch_id' => $test->branch->id,
        'aof_form_type' => AccountOpeningRequest::FORM_INDIVIDUAL,
        'customer_category_id' => $category->id,
        'request_date' => now()->toDateString(),
    ])->assertRedirect();

    return AccountOpeningRequest::latest('id')->firstOrFail();
}

test('authorized user can view the account opening index', function () {
    $this->actingAs($this->admin)
        ->get(route('account-openings.index'))
        ->assertSuccessful()
        ->assertViewIs('account-openings.index');
});

test('user without permission cannot view the account opening index', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('account-openings.index'))
        ->assertForbidden();
});

test('starting an account opening creates the request and its CIF', function () {
    $accountOpeningRequest = startAccountOpening($this);

    expect($accountOpeningRequest->customer)->not->toBeNull()
        ->and($accountOpeningRequest->customer->customer_type)->toBe(Customer::TYPE_INDIVIDUAL)
        ->and($accountOpeningRequest->status)->toBe('draft')
        ->and($accountOpeningRequest->request_number)->toContain($this->branch->code);
});

test('a sole proprietorship needs both the individual and the business profile', function () {
    $category = CustomerCategory::code('SOLE_PROP')->firstOrFail();

    expect($category->resolvedCustomerType())->toBe(Customer::TYPE_SOLE_PROPRIETOR)
        ->and($category->requires_individual_profile)->toBeTrue()
        ->and($category->requires_organization_profile)->toBeTrue();
});

/**
 * Post the New Account Opening start screen with the given category on the 15-page form.
 *
 * @param  array<string, mixed>  $extra
 */
function startIndividualFormWith(mixed $test, string $categoryCode, array $extra = []): TestResponse
{
    return $test->actingAs($test->admin)->post(route('account-openings.store'), [
        'branch_id' => $test->branch->id,
        'aof_form_type' => AccountOpeningRequest::FORM_INDIVIDUAL,
        'customer_category_id' => CustomerCategory::code($categoryCode)->firstOrFail()->id,
        'request_date' => now()->toDateString(),
        ...$extra,
    ]);
}

test('the 15-page form rejects a business category, including the business Others', function (string $code) {
    startIndividualFormWith($this, $code, ['customer_category_other' => 'Anything'])
        ->assertSessionHasErrors('customer_category_id');

    expect(AccountOpeningRequest::count())->toBe(0);
})->with(['PARTNERSHIP', 'ENT_OTHERS']);

test('the 15-page form accepts the individual Others and keeps what was typed', function () {
    startIndividualFormWith($this, 'IND_OTHERS', ['customer_category_other' => 'Minor guardian account'])
        ->assertSessionHasNoErrors();

    expect(AccountOpeningRequest::latest('id')->firstOrFail()->customer->customer_category_other)->toBe('Minor guardian account');
});

test('an Others category needs the category to be specified', function () {
    startIndividualFormWith($this, 'IND_OTHERS')
        ->assertSessionHasErrors(['customer_category_other' => 'Please specify the customer category when Others is chosen.']);
});

test('the specified text is not kept for a category that is not Others', function () {
    startIndividualFormWith($this, 'INDIVIDUAL', ['customer_category_other' => 'Stale text'])
        ->assertSessionHasNoErrors();

    expect(AccountOpeningRequest::latest('id')->firstOrFail()->customer->customer_category_other)->toBeNull();
});

test('the start screen builds the category list from the chosen form, with each Others once per form', function () {
    $response = $this->actingAs($this->admin)->get(route('account-openings.create'))->assertSuccessful();

    $choices = $response->viewData('categories');
    $others = $choices->where('is_other', true);

    expect($others->pluck('applies_to')->sort()->values()->all())->toBe(['entity', 'individual']);

    $response->assertSee('category in categoryOptions', false)
        ->assertDontSee('x-show="formType === \'entity\' ?', false);
});

test('the CIF step stores the individual details and nationalities', function () {
    $accountOpeningRequest = startAccountOpening($this);
    $pakistan = Country::code('PK')->firstOrFail();

    $this->actingAs($this->admin)
        ->put(route('account-openings.steps.update', [$accountOpeningRequest, 'cif']), [
            'full_name' => 'Ali Raza',
            'date_of_birth' => '1990-05-04',
            'gender_id' => Gender::code('MALE')->firstOrFail()->id,
            'nationalities' => [$pakistan->id],
        ])
        ->assertRedirect(route('account-openings.steps.edit', [$accountOpeningRequest, 'identification']));

    $customer = $accountOpeningRequest->fresh()->customer;

    expect($customer->individual->full_name)->toBe('Ali Raza')
        ->and($customer->nationalities)->toHaveCount(1)
        ->and($customer->nationalities->first()->is_primary)->toBeTrue();
});

test('the CIF step keeps one special category, requires the Others text, and clears it when none is chosen', function () {
    $accountOpeningRequest = startAccountOpening($this);
    $others = SpecialCategory::code('SPECIAL_OTHERS')->firstOrFail();
    $saveCif = fn (array $special) => $this->actingAs($this->admin)
        ->put(route('account-openings.steps.update', [$accountOpeningRequest, 'cif']), [
            'full_name' => 'Ali Raza',
            'date_of_birth' => '1990-05-04',
            'gender_id' => Gender::code('MALE')->firstOrFail()->id,
            ...$special,
        ])
        ->assertSessionHasNoErrors();

    $this->actingAs($this->admin)
        ->put(route('account-openings.steps.update', [$accountOpeningRequest, 'cif']), ['special_category_id' => $others->id])
        ->assertSessionHasErrors(['special_category_other' => 'Please specify the special category when Others is chosen.']);

    $saveCif(['special_category_id' => $others->id, 'special_category_other' => 'Orphan', 'special_category_value' => '5']);

    $saved = $accountOpeningRequest->fresh()->customer->specialCategories;
    expect($saved)->toHaveCount(1)
        ->and($saved->first()->id)->toBe($others->id)
        ->and($saved->first()->pivot->other_description)->toBe('Orphan')
        ->and($saved->first()->pivot->extra_value)->toBeNull();

    $saveCif([]);

    expect($accountOpeningRequest->fresh()->customer->specialCategories)->toBeEmpty();
});

test('the identification step requires a mobile number', function () {
    $accountOpeningRequest = startAccountOpening($this);

    $this->actingAs($this->admin)
        ->put(route('account-openings.steps.update', [$accountOpeningRequest, 'identification']), [
            'identifications' => [['document_number' => '81303-1234567-1']],
            'addresses' => ['permanent_residential' => ['city' => 'Muzaffarabad']],
        ])
        ->assertSessionHasErrors(['contacts.mobile.1.value' => 'Please enter at least one contact number to continue.']);
});

test('a missing mobile number never shows the technical field name to the user', function () {
    $accountOpeningRequest = startAccountOpening($this);

    $response = $this->actingAs($this->admin)
        ->from(route('account-openings.steps.edit', [$accountOpeningRequest, 'identification']))
        ->followingRedirects()
        ->put(route('account-openings.steps.update', [$accountOpeningRequest, 'identification']), [
            'identifications' => [['identification_document_type_id' => IdentificationDocumentType::code('CNIC')->firstOrFail()->id, 'document_number' => '81303-1234567-1']],
            'addresses' => ['permanent_residential' => ['city' => 'Muzaffarabad']],
        ]);

    $response->assertSee('Please enter at least one contact number to continue.')
        ->assertDontSee('contacts.mobile1.value')
        ->assertDontSee('contacts.mobile.1.value field is required');
});

test('the identification step stores identification, address and contact', function () {
    $accountOpeningRequest = startAccountOpening($this);

    $this->actingAs($this->admin)
        ->put(route('account-openings.steps.update', [$accountOpeningRequest, 'identification']), [
            'identifications' => [[
                'identification_document_type_id' => IdentificationDocumentType::code('CNIC')->firstOrFail()->id,
                'document_number' => '81303-1234567-1',
                'expiry_date' => '2030-01-01',
            ]],
            'addresses' => [
                'permanent_residential' => ['city' => 'Muzaffarabad', 'street_area' => 'Gojra'],
            ],
            'contacts' => [
                'mobile' => [1 => ['country_code' => '+92', 'value' => '3008169924']],
            ],
        ])
        ->assertSessionHasNoErrors();

    $customer = $accountOpeningRequest->fresh()->customer;

    expect($customer->identifications)->toHaveCount(1)
        ->and($customer->identifications->first()->is_primary)->toBeTrue()
        ->and($customer->addresses)->toHaveCount(1)
        ->and($customer->contacts->firstWhere('contact_type', 'mobile')->value)->toBe('3008169924');
});

test('the account step creates the account with a number and IBAN', function () {
    $accountOpeningRequest = startAccountOpening($this);

    $this->actingAs($this->admin)
        ->put(route('account-openings.steps.update', [$accountOpeningRequest, 'account']), [
            'title_of_account' => 'Ali Raza',
            'opening_date' => now()->toDateString(),
            'account_product_id' => AccountProduct::code('PLS')->firstOrFail()->id,
            'currency_id' => Currency::code('PKR')->firstOrFail()->id,
            'operating_instruction_id' => OperatingInstruction::code('SINGLY')->firstOrFail()->id,
            'terms_and_conditions_accepted' => 1,
            'cheque_book_required' => 1,
            'cheque_book_quantity' => 1,
            'cheque_book_leaves' => 25,
        ])
        ->assertSessionHasNoErrors();

    $account = $accountOpeningRequest->fresh()->account;

    expect($account)->toBeInstanceOf(Account::class)
        ->and($account->account_number)->not->toBeEmpty()
        ->and($account->iban)->toStartWith('PK')
        ->and($account->account_class)->toBe('saving')
        ->and($account->chequeBooks)->toHaveCount(1);
});

test('due diligence records income sources and credit or debit modes separately', function () {
    $accountOpeningRequest = startAccountOpening($this);

    $this->actingAs($this->admin)->put(route('account-openings.steps.update', [$accountOpeningRequest, 'account']), [
        'title_of_account' => 'Ali Raza',
        'opening_date' => now()->toDateString(),
        'account_product_id' => AccountProduct::code('PLS')->firstOrFail()->id,
        'currency_id' => Currency::code('PKR')->firstOrFail()->id,
        'operating_instruction_id' => OperatingInstruction::code('SINGLY')->firstOrFail()->id,
        'terms_and_conditions_accepted' => 1,
    ])->assertSessionHasNoErrors();

    $cash = TransactionMode::code('CASH')->firstOrFail();
    $clearing = TransactionMode::code('CLEARING')->firstOrFail();

    $this->actingAs($this->admin)
        ->put(route('account-openings.steps.update', [$accountOpeningRequest, 'cdd']), [
            'customer_source' => 'walk_in',
            'income_sources' => [IncomeSource::code('SALARIED')->firstOrFail()->id],
            'account_purposes' => [AccountPurpose::code('SAVING')->firstOrFail()->id],
            'credit_modes' => [$cash->id],
            'debit_modes' => [$clearing->id],
            'expected_monthly_credit_amount' => 150000,
        ])
        ->assertSessionHasNoErrors();

    $dueDiligence = $accountOpeningRequest->fresh()->account->dueDiligences->first();

    expect($dueDiligence)->not->toBeNull()
        ->and($dueDiligence->incomeSources)->toHaveCount(1)
        ->and($dueDiligence->creditModes()->pluck('transaction_modes.id')->all())->toBe([$cash->id])
        ->and($dueDiligence->debitModes()->pluck('transaction_modes.id')->all())->toBe([$clearing->id]);
});

test('an incomplete request cannot be submitted', function () {
    $accountOpeningRequest = startAccountOpening($this);

    $this->actingAs($this->admin)
        ->post(route('account-openings.submit', $accountOpeningRequest))
        ->assertSessionHas('error');

    expect($accountOpeningRequest->fresh()->status)->toBe('draft');
});

/**
 * Submit the identification step with only the mobile number varying.
 */
function submitMobile(mixed $test, AccountOpeningRequest $request, string $code, string $number): TestResponse
{
    return $test->actingAs($test->admin)
        ->put(route('account-openings.steps.update', [$request, 'identification']), [
            'identifications' => [[
                'identification_document_type_id' => IdentificationDocumentType::code('CNIC')->firstOrFail()->id,
                'document_number' => '81303-1234567-1',
            ]],
            'addresses' => ['permanent_residential' => ['city' => 'Muzaffarabad']],
            'contacts' => ['mobile' => [1 => ['country_code' => $code, 'value' => $number]]],
        ]);
}

test('a +92 mobile number must be exactly ten digits', function () {
    $accountOpeningRequest = startAccountOpening($this);

    submitMobile($this, $accountOpeningRequest, '+92', '3008169924')->assertSessionHasNoErrors();

    foreach (['03008169924', '30081699245', '300816992'] as $bad) {
        submitMobile($this, $accountOpeningRequest, '+92', $bad)
            ->assertSessionHasErrors('contacts.mobile.1.value');
    }
});

test('a mobile number with letters or symbols is rejected', function () {
    $accountOpeningRequest = startAccountOpening($this);

    foreach (['30081699ab', '300-816-9924', '300 816 9924'] as $bad) {
        submitMobile($this, $accountOpeningRequest, '+92', $bad)
            ->assertSessionHasErrors(['contacts.mobile.1.value' => 'The mobile number can contain digits only. Remove letters, spaces and symbols.']);
    }
});

test('the ten digit limit applies to +92 only', function () {
    $accountOpeningRequest = startAccountOpening($this);

    submitMobile($this, $accountOpeningRequest, '+44', '7911123456')->assertSessionHasNoErrors();
    submitMobile($this, $accountOpeningRequest, '+971', '501234567')->assertSessionHasNoErrors();
    submitMobile($this, $accountOpeningRequest, '+44', '12')->assertSessionHasErrors('contacts.mobile.1.value');
});

test('an invalid mobile number does not overwrite the saved one', function () {
    $accountOpeningRequest = startAccountOpening($this);

    submitMobile($this, $accountOpeningRequest, '+92', '3008169924');
    submitMobile($this, $accountOpeningRequest, '+92', '03008169924');

    expect($accountOpeningRequest->fresh()->customer->contacts->firstWhere('contact_type', 'mobile')->value)->toBe('3008169924');
});

/**
 * Submit the compliance step with only the tax residency fields varying.
 *
 * @param  array<int, array<string, mixed>>  $residencies
 */
function submitTaxResidency(mixed $test, AccountOpeningRequest $request, bool $otherCountry, array $residencies): TestResponse
{
    return $test->actingAs($test->admin)
        ->put(route('account-openings.steps.update', [$request, 'compliance']), [
            'is_tax_resident_other_country' => $otherCountry ? 1 : 0,
            'tax_residencies' => $residencies,
        ]);
}

test('tax residency details are ignored and cleared while the other-country box is unticked', function () {
    $accountOpeningRequest = startAccountOpening($this);
    $uk = Country::where('iso2', 'GB')->firstOrFail();

    submitTaxResidency($this, $accountOpeningRequest, true, [['country_id' => $uk->id, 'tin' => 'UK-123']])->assertSessionHasNoErrors();
    expect($accountOpeningRequest->fresh()->customer->taxResidencies)->toHaveCount(1);

    submitTaxResidency($this, $accountOpeningRequest, false, [['country_id' => $uk->id, 'tin' => 'UK-123']])->assertSessionHasNoErrors();
    expect($accountOpeningRequest->fresh()->customer->taxResidencies)->toHaveCount(0);
});

test('ticking the other-country box requires a country other than Pakistan or the USA', function () {
    $accountOpeningRequest = startAccountOpening($this);

    submitTaxResidency($this, $accountOpeningRequest, true, [[]])->assertSessionHasErrors('tax_residencies');

    foreach (['PK', 'US'] as $iso) {
        submitTaxResidency($this, $accountOpeningRequest, true, [['country_id' => Country::where('iso2', $iso)->firstOrFail()->id]])
            ->assertSessionHasErrors('tax_residencies');
    }

    expect($accountOpeningRequest->fresh()->customer->taxResidencies)->toHaveCount(0);
});

test('the tax residency fields render greyed out by default and without Pakistan or the USA', function () {
    $accountOpeningRequest = startAccountOpening($this);

    $html = $this->actingAs($this->admin)
        ->get(route('account-openings.steps.edit', [$accountOpeningRequest, 'compliance']))
        ->assertSuccessful()
        ->assertSee('x-data="{ other: false }"', false)
        ->assertSee('x-bind:disabled="!other"', false)
        ->getContent();

    $taxSection = Str::after($html, 'data-tax-residency');
    $taxSection = Str::before($taxSection, 'Politically Exposed Person');

    expect($taxSection)->toContain('United Kingdom')->not->toContain('>Pakistan<')->not->toContain('United States of America');
});

test('the tax residency fields are active when the other-country box was saved ticked', function () {
    $accountOpeningRequest = startAccountOpening($this);
    submitTaxResidency($this, $accountOpeningRequest, true, [['country_id' => Country::where('iso2', 'GB')->firstOrFail()->id]]);

    $this->actingAs($this->admin)
        ->get(route('account-openings.steps.edit', [$accountOpeningRequest, 'compliance']))
        ->assertSee('x-data="{ other: true }"', false);
});

/**
 * Post the account step with the minimum valid fields; $extra overrides or adds fields.
 *
 * @param  array<string, mixed>  $extra
 */
function submitAccountStep(mixed $test, AccountOpeningRequest $request, array $extra = []): TestResponse
{
    return $test->actingAs($test->admin)
        ->put(route('account-openings.steps.update', [$request, 'account']), [
            'title_of_account' => 'Ali Raza',
            'opening_date' => now()->toDateString(),
            'account_product_id' => AccountProduct::code('PLS')->firstOrFail()->id,
            'currency_id' => Currency::code('PKR')->firstOrFail()->id,
            'operating_instruction_id' => OperatingInstruction::code('SINGLY')->firstOrFail()->id,
            ...$extra,
        ]);
}

test('the account step cannot continue until the terms and conditions are accepted', function () {
    $accountOpeningRequest = startAccountOpening($this);

    submitAccountStep($this, $accountOpeningRequest)
        ->assertSessionHasErrors(['terms_and_conditions_accepted' => 'Please review and accept the Terms and Conditions before continuing.']);

    submitAccountStep($this, $accountOpeningRequest, ['terms_and_conditions_accepted' => 0])
        ->assertSessionHasErrors('terms_and_conditions_accepted');

    expect($accountOpeningRequest->fresh()->account)->toBeNull();
});

test('accepting the terms and conditions lets the account step continue', function () {
    $accountOpeningRequest = startAccountOpening($this);

    submitAccountStep($this, $accountOpeningRequest, ['terms_and_conditions_accepted' => 1])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('account-openings.steps.edit', [$accountOpeningRequest, 'holders']));
});

test('save and exit may keep a draft without the terms being accepted yet', function () {
    $accountOpeningRequest = startAccountOpening($this);

    submitAccountStep($this, $accountOpeningRequest, ['save_and_exit' => 1])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('account-openings.show', $accountOpeningRequest));
});

test('the terms and conditions error is shown beside the checkbox', function () {
    $accountOpeningRequest = startAccountOpening($this);

    $this->actingAs($this->admin)
        ->from(route('account-openings.steps.edit', [$accountOpeningRequest, 'account']))
        ->followingRedirects()
        ->put(route('account-openings.steps.update', [$accountOpeningRequest, 'account']), [
            'title_of_account' => 'Ali Raza',
            'opening_date' => now()->toDateString(),
            'account_product_id' => AccountProduct::code('PLS')->firstOrFail()->id,
            'currency_id' => Currency::code('PKR')->firstOrFail()->id,
            'operating_instruction_id' => OperatingInstruction::code('SINGLY')->firstOrFail()->id,
        ])
        ->assertSee('Please review and accept the Terms and Conditions before continuing.');
});

test('the initial deposit must reach the configured minimum', function () {
    config(['account_opening.minimum_initial_deposit' => 1000]);
    $accountOpeningRequest = startAccountOpening($this);

    submitAccountStep($this, $accountOpeningRequest, ['terms_and_conditions_accepted' => 1, 'initial_deposit' => '999.99'])
        ->assertSessionHasErrors(['initial_deposit' => 'The initial deposit must be at least 1,000.00.']);

    submitAccountStep($this, $accountOpeningRequest, ['terms_and_conditions_accepted' => 1, 'initial_deposit' => '1000'])
        ->assertSessionHasNoErrors();

    expect($accountOpeningRequest->fresh()->account->initial_deposit)->toBe('1000.00');
});

test('the initial deposit rejects invalid decimals and non-numbers', function () {
    config(['account_opening.minimum_initial_deposit' => 500]);
    $accountOpeningRequest = startAccountOpening($this);

    submitAccountStep($this, $accountOpeningRequest, ['terms_and_conditions_accepted' => 1, 'initial_deposit' => '500.123'])
        ->assertSessionHasErrors(['initial_deposit' => 'The initial deposit can have at most 2 decimal places.']);

    submitAccountStep($this, $accountOpeningRequest, ['terms_and_conditions_accepted' => 1, 'initial_deposit' => 'five hundred'])
        ->assertSessionHasErrors('initial_deposit');

    submitAccountStep($this, $accountOpeningRequest, ['terms_and_conditions_accepted' => 1, 'initial_deposit' => '500.5'])
        ->assertSessionHasNoErrors();
});

test('the initial deposit stays optional until it is typed', function () {
    $accountOpeningRequest = startAccountOpening($this);

    submitAccountStep($this, $accountOpeningRequest, ['terms_and_conditions_accepted' => 1])->assertSessionHasNoErrors();
});

test('the initial deposit is a typed amount field showing the minimum, not a number spinner', function () {
    config(['account_opening.minimum_initial_deposit' => 750]);
    $accountOpeningRequest = startAccountOpening($this);

    $html = $this->actingAs($this->admin)
        ->get(route('account-openings.steps.edit', [$accountOpeningRequest, 'account']))
        ->assertSuccessful()
        ->getContent();

    expect($html)->toContain('name="initial_deposit"')
        ->toContain('inputmode="decimal"')
        ->toContain('minimum 750.00')
        ->not->toMatch('/name="initial_deposit"[^>]*type="number"|type="number"[^>]*name="initial_deposit"/');
});

/**
 * A real 1x1 PNG, so mime validation passes without the GD extension.
 */
function tinyPng(string $name): UploadedFile
{
    return UploadedFile::fake()->createWithContent(
        $name,
        base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==')
    );
}

/**
 * Create the account (so the holders step can run) and return the customer id.
 */
function accountReadyForHolders(mixed $test, AccountOpeningRequest $request): string
{
    submitAccountStep($test, $request, ['terms_and_conditions_accepted' => 1])->assertSessionHasNoErrors();

    return $request->fresh()->customer->id;
}

/**
 * @param  array<string, mixed>  $holder
 */
function submitHolder(mixed $test, AccountOpeningRequest $request, array $holder, array $extra = []): TestResponse
{
    return $test->actingAs($test->admin)->put(
        route('account-openings.steps.update', [$request, 'holders']),
        ['holders' => [array_merge(['holder_role' => 'primary', 'is_signatory' => 1], $holder)], ...$extra]
    );
}

test('a signatory cannot continue without a specimen signature and a thumb impression', function () {
    Storage::fake('public');
    Storage::fake('local');
    $accountOpeningRequest = startAccountOpening($this);
    $customerId = accountReadyForHolders($this, $accountOpeningRequest);

    submitHolder($this, $accountOpeningRequest, ['customer_id' => $customerId])
        ->assertSessionHasErrors([
            'holders.0.signature_image' => 'Please upload the specimen signature for applicant 1 before continuing.',
            'holders.0.thumb_image' => 'Please upload the thumb impression for applicant 1 before continuing.',
        ]);

    submitHolder($this, $accountOpeningRequest, ['customer_id' => $customerId, 'signature_image' => tinyPng('sig.png')])
        ->assertSessionHasErrors('holders.0.thumb_image')
        ->assertSessionDoesntHaveErrors('holders.0.signature_image');

    expect($accountOpeningRequest->fresh()->account->holders)->toHaveCount(0);
});

test('a signatory with both images continues to the next step', function () {
    Storage::fake('public');
    $accountOpeningRequest = startAccountOpening($this);
    $customerId = accountReadyForHolders($this, $accountOpeningRequest);

    submitHolder($this, $accountOpeningRequest, [
        'customer_id' => $customerId,
        'signature_image' => tinyPng('sig.png'),
        'thumb_image' => tinyPng('thumb.png'),
    ])->assertSessionHasNoErrors()->assertRedirect(route('account-openings.steps.edit', [$accountOpeningRequest, 'cdd']));

    $specimen = $accountOpeningRequest->fresh()->account->holders->first()->specimenSignatures->first();

    expect($specimen->signature_image_path)->not->toBeNull()->and($specimen->thumb_left_image_path)->not->toBeNull();
});

test('signature and thumb photos are stored for the applicant', function () {
    Storage::fake('public');
    $accountOpeningRequest = startAccountOpening($this);
    $customerId = accountReadyForHolders($this, $accountOpeningRequest);

    submitHolder($this, $accountOpeningRequest, [
        'customer_id' => $customerId,
        'signature_image' => UploadedFile::fake()->image('signature.jpg', 1600, 900)->size(1500),
        'thumb_image' => UploadedFile::fake()->image('thumb.jpeg', 800, 800)->size(600),
    ])->assertSessionHasNoErrors();

    $specimen = $accountOpeningRequest->fresh()->account->holders->first()->specimenSignatures->first();

    Storage::disk('local')->assertExists([$specimen->signature_image_path, $specimen->thumb_left_image_path]);
});

test('an image the server rejects for size gets a plain message instead of "failed to upload"', function () {
    Storage::fake('public');
    $accountOpeningRequest = startAccountOpening($this);
    $customerId = accountReadyForHolders($this, $accountOpeningRequest);
    $rejectedByPhp = fn (string $name): UploadedFile => new UploadedFile(
        UploadedFile::fake()->image($name)->getPathname(), $name, 'image/jpeg', UPLOAD_ERR_INI_SIZE, true
    );

    submitHolder($this, $accountOpeningRequest, [
        'customer_id' => $customerId,
        'signature_image' => $rejectedByPhp('signature.jpg'),
        'thumb_image' => $rejectedByPhp('thumb.jpg'),
    ])->assertSessionHasErrors([
        'holders.0.signature_image' => 'The specimen signature image could not be uploaded. Please choose a JPG or PNG image of 2 MB or less.',
        'holders.0.thumb_image' => 'The thumb impression image could not be uploaded. Please choose a JPG or PNG image of 2 MB or less.',
    ]);
});

test('already saved images count, so a later edit does not need them again and keeps both', function () {
    Storage::fake('public');
    $accountOpeningRequest = startAccountOpening($this);
    $customerId = accountReadyForHolders($this, $accountOpeningRequest);

    submitHolder($this, $accountOpeningRequest, ['customer_id' => $customerId, 'signature_image' => tinyPng('sig.png'), 'thumb_image' => tinyPng('thumb.png')]);
    $first = $accountOpeningRequest->fresh()->account->holders->first()->specimenSignatures->first();

    submitHolder($this, $accountOpeningRequest, ['customer_id' => $customerId, 'designation' => 'Manager'])->assertSessionHasNoErrors();
    submitHolder($this, $accountOpeningRequest, ['customer_id' => $customerId, 'signature_image' => tinyPng('new-sig.png')])->assertSessionHasNoErrors();

    $active = $accountOpeningRequest->fresh()->account->holders->first()->specimenSignatures()->where('is_active', true)->sole();

    expect($active->signature_image_path)->not->toBe($first->signature_image_path)
        ->and($active->thumb_left_image_path)->toBe($first->thumb_left_image_path);
});

test('a holder who does not sign needs no signature images, and save and exit keeps a draft', function () {
    Storage::fake('public');
    $accountOpeningRequest = startAccountOpening($this);
    $customerId = accountReadyForHolders($this, $accountOpeningRequest);

    submitHolder($this, $accountOpeningRequest, ['customer_id' => $customerId, 'is_signatory' => 0])->assertSessionHasNoErrors();
    submitHolder($this, $accountOpeningRequest, ['customer_id' => $customerId], ['save_and_exit' => 1])->assertSessionHasNoErrors();
});

/**
 * Start an AOF through the real store endpoint with extra fields.
 *
 * @param  array<string, mixed>  $extra
 */
function startAofWith(mixed $test, string $formType, string $categoryCode, array $extra = []): TestResponse
{
    return $test->actingAs($test->admin)->post(route('account-openings.store'), [
        'branch_id' => $test->branch->id,
        'aof_form_type' => $formType,
        'customer_category_id' => CustomerCategory::code($categoryCode)->firstOrFail()->id,
        'request_date' => now()->toDateString(),
        ...$extra,
    ]);
}

test('the government or organisation form needs a typed economic sector code', function () {
    startAofWith($this, AccountOpeningRequest::FORM_ENTITY, 'GOVT_INSTITUTION')
        ->assertSessionHasErrors(['economic_sector_code' => 'Please enter the Economic Sector Code for a Government / organisation account.']);

    startAofWith($this, AccountOpeningRequest::FORM_ENTITY, 'GOVT_INSTITUTION', ['economic_sector_code' => 'not valid!'])
        ->assertSessionHasErrors('economic_sector_code');

    expect(AccountOpeningRequest::count())->toBe(0);
});

test('a typed economic sector code is stored on the customer for an organisation', function () {
    startAofWith($this, AccountOpeningRequest::FORM_ENTITY, 'GOVT_INSTITUTION', ['economic_sector_code' => '8411'])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    expect(AccountOpeningRequest::firstOrFail()->customer->economic_sector_code)->toBe('8411');
});

test('an individual account does not need an economic sector code and ignores one', function () {
    startAofWith($this, AccountOpeningRequest::FORM_INDIVIDUAL, 'INDIVIDUAL')->assertSessionHasNoErrors();
    startAofWith($this, AccountOpeningRequest::FORM_INDIVIDUAL, 'INDIVIDUAL', ['economic_sector_code' => '8411'])->assertSessionHasNoErrors();

    expect(AccountOpeningRequest::all()->map(fn ($r) => $r->customer->economic_sector_code)->filter()->all())->toBe([]);
});

test('the create form has a typed economic sector code field instead of a dropdown', function () {
    $html = $this->actingAs($this->admin)
        ->get(route('account-openings.create'))
        ->assertSuccessful()
        ->getContent();

    expect($html)->toContain('name="economic_sector_code"')
        ->not->toContain('name="economic_sector_id"')
        ->not->toContain('Select sector');
});

test('the printed form shows the typed economic sector code', function () {
    startAofWith($this, AccountOpeningRequest::FORM_ENTITY, 'GOVT_INSTITUTION', ['economic_sector_code' => '8411']);

    $this->actingAs($this->admin)
        ->get(route('account-openings.print', AccountOpeningRequest::firstOrFail()))
        ->assertSuccessful()
        ->assertSee('8411');
});

test('mandatory field labels show a red star after the label text', function () {
    $accountOpeningRequest = startAccountOpening($this);

    foreach (['cif', 'identification', 'holders'] as $step) {
        $html = $this->actingAs($this->admin)
            ->get(route('account-openings.steps.edit', [$accountOpeningRequest, $step]))
            ->getContent();

        expect($html)->not->toMatch('/<label[^>]*>\s*\*(?!\*)[A-Za-z]/');
    }

    $html = $this->actingAs($this->admin)
        ->get(route('account-openings.steps.edit', [$accountOpeningRequest, 'cif']))
        ->assertSuccessful()
        ->getContent();

    expect($html)->toMatch('/Name \(as per CNIC\)\s*<span class="font-bold text-red-600"[^>]*>\*<\/span>/');
});

test('the same nationality chosen twice is a validation message, not a server error', function () {
    $accountOpeningRequest = startAccountOpening($this);
    $pakistan = Country::where('iso2', 'PK')->firstOrFail()->id;

    $this->actingAs($this->admin)
        ->put(route('account-openings.steps.update', [$accountOpeningRequest, 'cif']), [
            'full_name' => 'Ali Raza', 'date_of_birth' => '1990-05-15',
            'nationalities' => [$pakistan, $pakistan],
        ])
        ->assertSessionHasErrors(['nationalities.1' => 'Each nationality must be a different country.'])
        ->assertSessionDoesntHaveErrors('nationalities.0');
});

test('a U.S. nationality tells the inputter the FATCA step will need U.S. details', function () {
    $accountOpeningRequest = startAccountOpening($this);
    $url = route('account-openings.steps.edit', [$accountOpeningRequest, 'cif']);

    expect($this->actingAs($this->admin)->get($url)->getContent())->toMatch('/data-us-nationality-note\s+hidden/');

    $this->actingAs($this->admin)->put(route('account-openings.steps.update', [$accountOpeningRequest, 'cif']), [
        'full_name' => 'Ali Raza', 'date_of_birth' => '1990-05-15',
        'nationalities' => [Country::where('iso2', 'PK')->firstOrFail()->id, Country::where('iso2', 'US')->firstOrFail()->id],
    ]);

    expect($this->actingAs($this->admin)->get($url)->getContent())->toMatch('/data-us-nationality-note\s*>/');
});

test('the same identification document entered twice is a validation message, not a server error', function () {
    $accountOpeningRequest = startAccountOpening($this);
    $cnic = IdentificationDocumentType::code('CNIC')->firstOrFail()->id;

    $this->actingAs($this->admin)
        ->put(route('account-openings.steps.update', [$accountOpeningRequest, 'identification']), [
            'identifications' => [
                ['identification_document_type_id' => $cnic, 'document_number' => '81303-1234567-1'],
                ['identification_document_type_id' => $cnic, 'document_number' => '81303-1234567-1'],
            ],
            'addresses' => ['permanent_residential' => ['city' => 'Muzaffarabad']],
            'contacts' => ['mobile' => [1 => ['country_code' => '+92', 'value' => '3008169924']]],
        ])
        ->assertSessionHasErrors('identifications.1.document_number');

    expect($accountOpeningRequest->fresh()->customer->identifications)->toHaveCount(0);
});

test('the identification step renders without a broken empty template', function () {
    $accountOpeningRequest = startAccountOpening($this);

    $this->actingAs($this->admin)
        ->get(route('account-openings.steps.edit', [$accountOpeningRequest, 'identification']))
        ->assertSuccessful()
        ->assertDontSee('x-for="index in rows"', false);
});

/**
 * Identification step payload with a valid mobile, plus the given addresses and next of kin.
 *
 * @param  array<string, mixed>  $addresses
 * @param  array<int, array<string, mixed>>  $nextOfKin
 */
function submitIdentificationStep(mixed $test, AccountOpeningRequest $request, array $addresses, array $nextOfKin = []): TestResponse
{
    return $test->actingAs($test->admin)
        ->from(route('account-openings.steps.edit', [$request, 'identification']))
        ->put(route('account-openings.steps.update', [$request, 'identification']), [
            'identifications' => [[
                'identification_document_type_id' => IdentificationDocumentType::code('CNIC')->firstOrFail()->id,
                'document_number' => '81303-1234567-1',
            ]],
            'addresses' => $addresses,
            'contacts' => ['mobile' => [1 => ['country_code' => '+92', 'value' => '3008169924']]],
            'next_of_kin' => $nextOfKin,
        ]);
}

test('tehsil / district and nearest landmark longer than 120 characters save on addresses and next of kin', function () {
    $accountOpeningRequest = startAccountOpening($this);
    $tehsil = trim(str_repeat('Tehsil Muzaffarabad, District Muzaffarabad, ', 5));
    $landmark = trim(str_repeat('Near Government Boys High School, ', 6));
    expect(mb_strlen($tehsil))->toBeGreaterThan(120)->toBeLessThanOrEqual(255)
        ->and(mb_strlen($landmark))->toBeGreaterThan(150)->toBeLessThanOrEqual(255);

    submitIdentificationStep($this, $accountOpeningRequest,
        ['permanent_residential' => ['city' => 'Muzaffarabad', 'tehsil_district' => $tehsil, 'nearest_landmark' => $landmark]],
        [['name' => 'Ali Raza', 'tehsil_district' => $tehsil, 'nearest_landmark' => $landmark]],
    )->assertSessionHasNoErrors();

    $customer = $accountOpeningRequest->fresh()->customer;
    expect($customer->addresses->first()->tehsil_district)->toBe($tehsil)
        ->and($customer->addresses->first()->nearest_landmark)->toBe($landmark)
        ->and($customer->nextOfKin->first()->tehsil_district)->toBe($tehsil)
        ->and($customer->nextOfKin->first()->nearest_landmark)->toBe($landmark);
});

test('tehsil / district and nearest landmark over 255 characters get a readable error', function () {
    $accountOpeningRequest = startAccountOpening($this);
    $tooLong = str_repeat('a', 256);

    submitIdentificationStep($this, $accountOpeningRequest,
        ['permanent_residential' => ['city' => 'Muzaffarabad', 'tehsil_district' => $tooLong]],
        [['name' => 'Ali Raza', 'nearest_landmark' => $tooLong]],
    )->assertSessionHasErrors([
        'addresses.permanent_residential.tehsil_district' => 'The tehsil / district field must not be greater than 255 characters.',
        'next_of_kin.0.nearest_landmark' => 'The nearest landmark field must not be greater than 255 characters.',
    ]);
});

test('step validation errors are tied to their fields so they show under each field', function () {
    $accountOpeningRequest = startAccountOpening($this);

    $response = submitIdentificationStep($this, $accountOpeningRequest,
        ['permanent_residential' => ['city' => 'Muzaffarabad', 'postal_code' => str_repeat('1', 21)]],
        [['name' => 'Ali Raza', 'tehsil_district' => str_repeat('a', 256)]],
    );
    $response->assertSessionHasErrors(['addresses.permanent_residential.postal_code', 'next_of_kin.0.tehsil_district']);

    $this->followRedirects($response)->assertOk()
        ->assertSee('Please correct the 2 fields highlighted below.')
        ->assertSee('data-error-key="addresses.permanent_residential.postal_code"', false)
        ->assertSee('data-error-key="next_of_kin.0.tehsil_district"', false)
        ->assertSee('name="addresses[permanent_residential][postal_code]"', false)
        ->assertSee('name="next_of_kin[0][tehsil_district]"', false)
        ->assertSee('The postal code field must not be greater than 20 characters.')
        ->assertDontSee('next_of_kin.0.tehsil_district field');
});

test('identity numbers follow their document type and a bare 13-digit CNIC gets its dashes; post codes and telephones are checked', function () {
    $accountOpeningRequest = startAccountOpening($this);
    $post = fn (array $identification, array $extra = []) => $this->actingAs($this->admin)
        ->put(route('account-openings.steps.update', [$accountOpeningRequest, 'identification']), [
            'identifications' => [$identification],
            'addresses' => ['permanent_residential' => ['city' => 'Muzaffarabad'] + ($extra['address'] ?? [])],
            'contacts' => ['mobile' => [1 => ['country_code' => '+92', 'value' => '3008169924']]] + ($extra['contacts'] ?? []),
        ]);
    $cnic = IdentificationDocumentType::code('CNIC')->firstOrFail()->id;
    $passport = IdentificationDocumentType::code('PASSPORT')->firstOrFail()->id;

    $post(['identification_document_type_id' => $cnic, 'document_number' => '81303-12345'], ['address' => ['postal_code' => '13100?'], 'contacts' => ['telephone_residence_office' => [1 => ['country_code' => '+92', 'value' => '05822-abc']]]])
        ->assertSessionHasErrors(['identifications.0.document_number', 'addresses.permanent_residential.postal_code', 'contacts.telephone_residence_office.1.value']);
    $post(['identification_document_type_id' => $passport, 'document_number' => 'AB-12'])->assertSessionHasErrors('identifications.0.document_number');

    $post(['identification_document_type_id' => $cnic, 'document_number' => '8130312345671'], ['address' => ['postal_code' => '13100']])->assertSessionHasNoErrors();
    expect($accountOpeningRequest->fresh()->customer->identifications()->value('document_number'))->toBe('81303-1234567-1');
});
