<?php

use App\Models\Account;
use App\Models\AccountOpeningRequest;
use App\Models\AccountProduct;
use App\Models\AccountPurpose;
use App\Models\Branch;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\CustomerCategory;
use App\Models\DocumentRequirement;
use App\Models\Gender;
use App\Models\IdentificationDocumentType;
use App\Models\IncomeSource;
use App\Models\OperatingInstruction;
use App\Models\User;
use App\Services\AccountOpeningWorkflow;
use App\Support\AccountOpeningFiles;
use App\Support\PakistanIban;
use Database\Seeders\BajkAccountOpeningSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Storage::fake('public');
    Storage::fake('local');
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(BajkAccountOpeningSeeder::class);

    $this->branch = Branch::factory()->create(['code' => '0001']);
    $this->otherBranch = Branch::factory()->create(['code' => '0002']);
    $this->admin = User::where('email', 'superadmin@example.com')->firstOrFail();
});

function aoiStart(mixed $test, string $categoryCode = 'INDIVIDUAL', string $formType = AccountOpeningRequest::FORM_INDIVIDUAL, ?User $as = null): AccountOpeningRequest
{
    $test->actingAs($as ?? $test->admin)->post(route('account-openings.store'), [
        'branch_id' => $test->branch->id,
        'aof_form_type' => $formType,
        'customer_category_id' => CustomerCategory::code($categoryCode)->firstOrFail()->id,
        'request_date' => now()->toDateString(),
        'economic_sector_code' => '1234',
    ])->assertSessionHasNoErrors();

    return AccountOpeningRequest::latest('id')->firstOrFail();
}

function aoiPut(mixed $test, AccountOpeningRequest $request, string $step, array $data): TestResponse
{
    return $test->actingAs($test->admin)->put(route('account-openings.steps.update', [$request, $step]), $data);
}

function aoiAccount(mixed $test, AccountOpeningRequest $request, array $extra = []): TestResponse
{
    return aoiPut($test, $request, 'account', [
        'title_of_account' => 'Ali Raza',
        'opening_date' => now()->toDateString(),
        'account_product_id' => AccountProduct::code('PLS')->firstOrFail()->id,
        'currency_id' => Currency::code('PKR')->firstOrFail()->id,
        'operating_instruction_id' => OperatingInstruction::code('SINGLY')->firstOrFail()->id,
        'terms_and_conditions_accepted' => 1,
        ...$extra,
    ]);
}

function aoiCustomer(mixed $test, string $cif, ?string $createdAt = null): Customer
{
    $customer = Customer::create([
        'cif_number' => $cif,
        'branch_id' => $test->branch->id,
        'cif_date' => now()->toDateString(),
        'customer_type' => 'individual',
        'aof_form_type' => AccountOpeningRequest::FORM_INDIVIDUAL,
        'customer_category_id' => CustomerCategory::code('INDIVIDUAL')->firstOrFail()->id,
        'status' => 'draft',
    ]);
    $customer->individual()->create(['full_name' => 'Customer '.$cif, 'date_of_birth' => '1990-01-01']);

    if ($createdAt) {
        $customer->forceFill(['created_at' => $createdAt])->saveQuietly();
    }

    return $customer;
}

function aoiPng(string $name): UploadedFile
{
    // The file name is appended after the PNG data so each image can be told apart once stored under a hashed name.
    return UploadedFile::fake()->createWithContent($name, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==').$name);
}

function aoiBranchUser(mixed $test, Branch $branch): User
{
    $user = User::factory()->create(['branch_id' => $branch->id]);
    $user->assignRole(['branch', 'aof-branch-maker']);

    return $user;
}

function aoiBranchChecker(mixed $test): User
{
    $user = User::factory()->create(['branch_id' => $test->branch->id]);
    $user->assignRole(['branch', 'aof-branch-checker']);

    return $user;
}

// ---------------------------------------------------------------- #162 / #167

test('the server accepts only a customer category that applies to the selected form', function () {
    $entityCategory = CustomerCategory::where('applies_to', 'entity')->firstOrFail();

    $this->actingAs($this->admin)->post(route('account-openings.store'), [
        'branch_id' => $this->branch->id,
        'aof_form_type' => AccountOpeningRequest::FORM_INDIVIDUAL,
        'customer_category_id' => $entityCategory->id,
        'request_date' => now()->toDateString(),
    ])->assertSessionHasErrors('customer_category_id');

    expect(AccountOpeningRequest::count())->toBe(0);

    aoiStart($this);
    expect(AccountOpeningRequest::count())->toBe(1);
});

test('a branch user can start a request only for their own branch', function () {
    $user = aoiBranchUser($this, $this->branch);
    $payload = [
        'aof_form_type' => AccountOpeningRequest::FORM_INDIVIDUAL,
        'customer_category_id' => CustomerCategory::code('INDIVIDUAL')->firstOrFail()->id,
        'request_date' => now()->toDateString(),
    ];

    $this->actingAs($user)->post(route('account-openings.store'), $payload + ['branch_id' => $this->otherBranch->id])
        ->assertSessionHasErrors('branch_id');
    expect(AccountOpeningRequest::count())->toBe(0);

    $this->actingAs($user)->post(route('account-openings.store'), $payload + ['branch_id' => $this->branch->id])
        ->assertSessionHasNoErrors();
    expect(AccountOpeningRequest::count())->toBe(1);
});

test('the start page lists only the branches the user may use', function () {
    $user = aoiBranchUser($this, $this->branch);

    $this->actingAs($user)->get(route('account-openings.create'))
        ->assertSuccessful()
        ->assertViewHas('branches', fn ($branches) => $branches->pluck('id')->all() === [$this->branch->id]);

    $this->flushSession();
    $this->actingAs($this->admin)->get(route('account-openings.create'))
        ->assertViewHas('branches', fn ($branches) => $branches->count() >= 2);
});

// ---------------------------------------------------------------- #163

test('the customer information step needs the name that belongs to the form type', function () {
    $individual = aoiStart($this);
    aoiPut($this, $individual, 'cif', ['business_name' => 'Only Business'])->assertSessionHasErrors('full_name');

    $entity = aoiStart($this, 'LIMITED_CO', AccountOpeningRequest::FORM_ENTITY);
    aoiPut($this, $entity, 'cif', ['full_name' => 'Only Person'])->assertSessionHasErrors('business_name');
    aoiPut($this, $entity, 'cif', ['business_name' => 'Acme Ltd'])->assertSessionHasNoErrors();

    $sole = aoiStart($this, 'SOLE_PROP');
    aoiPut($this, $sole, 'cif', ['business_name' => 'Ali Traders'])->assertSessionHasErrors('full_name');
    aoiPut($this, $sole, 'cif', ['full_name' => 'Ali Raza', 'date_of_birth' => '1990-05-04'])->assertSessionHasErrors('business_name');
    aoiPut($this, $sole, 'cif', ['full_name' => 'Ali Raza', 'date_of_birth' => '1990-05-04', 'business_name' => 'Ali Traders'])->assertSessionHasNoErrors();
});

// ---------------------------------------------------------------- #164

test('the document checklist accepts only document types of the customer category', function () {
    $request = aoiStart($this);
    aoiAccount($this, $request)->assertSessionHasNoErrors();

    $requirement = DocumentRequirement::where('customer_category_id', $request->customer->customer_category_id)->firstOrFail();
    $payload = [
        'income_sources' => [IncomeSource::active()->forForm('individual')->firstOrFail()->id],
        'account_purposes' => [AccountPurpose::active()->forForm('individual')->firstOrFail()->id],
    ];

    aoiPut($this, $request, 'cdd', $payload + ['documents' => [(string) Str::uuid() => ['status' => 'received']]])
        ->assertSessionHasErrors();
    expect($request->documents()->count())->toBe(0);

    aoiPut($this, $request, 'cdd', $payload + ['documents' => [$requirement->document_type_id => ['status' => 'received']]])
        ->assertSessionHasNoErrors();
    expect($request->documents()->count())->toBe(1);
});

// ---------------------------------------------------------------- #331

test('only one source of income can be chosen', function () {
    $request = aoiStart($this);
    aoiAccount($this, $request)->assertSessionHasNoErrors();

    [$salaried, $other] = IncomeSource::active()->forForm('individual')->take(2)->pluck('id')->all();
    $purpose = AccountPurpose::active()->forForm('individual')->firstOrFail()->id;

    aoiPut($this, $request, 'cdd', ['income_sources' => [$salaried, $other], 'account_purposes' => [$purpose]])
        ->assertSessionHasErrors(['income_sources' => 'Choose one source of income only.']);

    aoiPut($this, $request, 'cdd', ['income_sources' => [$other], 'account_purposes' => [$purpose]])
        ->assertSessionHasNoErrors();

    $page = $this->actingAs($this->admin)->get(route('account-openings.steps.edit', [$request, 'cdd']))->assertSuccessful()->getContent();

    expect($request->fresh()->account->dueDiligences()->firstOrFail()->incomeSources->pluck('id')->all())->toBe([$other])
        ->and($page)->not->toContain('type="checkbox" name="income_sources[]"')
        ->and(substr_count($page, 'type="radio" name="income_sources[]"'))->toBeGreaterThan(1)
        ->and(preg_match_all('/name="income_sources\[\]" value="[^"]+"\s+checked/', $page))->toBe(1);
});

// ---------------------------------------------------------------- #165

test('the generated IBAN is a valid Pakistan IBAN and never repeats', function () {
    $first = aoiStart($this);
    aoiAccount($this, $first)->assertSessionHasNoErrors();
    $second = aoiStart($this);
    aoiAccount($this, $second)->assertSessionHasNoErrors();

    $ibans = Account::pluck('iban');

    expect($ibans)->toHaveCount(2)
        ->and($ibans->unique())->toHaveCount(2)
        ->and($ibans->every(fn (string $iban): bool => strlen($iban) === 24 && PakistanIban::isValid($iban)))->toBeTrue()
        ->and($ibans->every(fn (string $iban): bool => str_contains(substr($iban, 4, 4), 'BAJK')))->toBeTrue();
});

test('the IBAN check digits detect a wrong number', function () {
    $iban = PakistanIban::make(PakistanIban::accountNumber('0001', 7));

    expect(PakistanIban::isValid($iban))->toBeTrue()
        ->and(PakistanIban::isValid(substr($iban, 0, 23).'9'))->toBeFalse();
});

// ---------------------------------------------------------------- #166

test('only a draft or rejected request can be deleted, and its customer and account go with it', function () {
    $submitted = aoiStart($this);
    $submitted->update(['status' => 'submitted']);

    $this->actingAs($this->admin)->delete(route('account-openings.destroy', $submitted))->assertSessionHas('error');
    expect(AccountOpeningRequest::count())->toBe(1);

    $draft = aoiStart($this);
    aoiAccount($this, $draft)->assertSessionHasNoErrors();
    $customerId = $draft->fresh()->customer_id;
    $accountId = $draft->fresh()->account_id;

    $this->actingAs($this->admin)->delete(route('account-openings.destroy', $draft))->assertSessionHas('success');

    expect(AccountOpeningRequest::find($draft->id))->toBeNull()
        ->and(Customer::find($customerId))->toBeNull()
        ->and(Account::find($accountId))->toBeNull()
        ->and(Customer::find($submitted->customer_id))->not->toBeNull();
});

test('returning a request returns the customer to draft and the account to pending', function () {
    $request = aoiStart($this);
    aoiAccount($this, $request)->assertSessionHasNoErrors();
    app(AccountOpeningWorkflow::class)->perform($request->fresh(), $this->admin, 'submit');
    $request->fresh()->account->update(['status' => 'active']);

    app(AccountOpeningWorkflow::class)->perform($request->fresh(), aoiBranchChecker($this), 'return', ['reason' => 'Fix the address']);

    expect($request->fresh()->status)->toBe('rejected')
        ->and($request->fresh()->customer->status)->toBe('draft')
        ->and($request->fresh()->account->status)->toBe('pending');
});

// ---------------------------------------------------------------- #168

test('clearing an address removes it from the customer', function () {
    $request = aoiStart($this);
    $base = [
        'identifications' => [['identification_document_type_id' => IdentificationDocumentType::code('CNIC')->firstOrFail()->id, 'document_number' => '81303-1234567-1']],
        'contacts' => ['mobile' => [1 => ['country_code' => '+92', 'value' => '3008169924']]],
    ];

    aoiPut($this, $request, 'identification', $base + ['addresses' => [
        'permanent_residential' => ['city' => 'Muzaffarabad', 'street_area' => 'Gojra'],
        'mailing' => ['city' => 'Mirpur', 'street_area' => 'Main Road'],
    ]])->assertSessionHasNoErrors();
    expect($request->fresh()->customer->addresses)->toHaveCount(2);

    aoiPut($this, $request, 'identification', $base + ['addresses' => [
        'permanent_residential' => ['city' => 'Muzaffarabad', 'street_area' => 'Gojra'],
        'mailing' => ['city' => '', 'street_area' => ''],
    ]])->assertSessionHasNoErrors();

    expect($request->fresh()->customer->addresses()->pluck('address_type')->all())->toBe(['permanent_residential']);
});

test('the same customer cannot be entered twice with the same role', function () {
    $request = aoiStart($this);
    aoiAccount($this, $request)->assertSessionHasNoErrors();
    $customerId = $request->fresh()->customer_id;

    aoiPut($this, $request, 'holders', ['holders' => [
        ['customer_id' => $customerId, 'holder_role' => 'primary', 'is_signatory' => 0],
        ['customer_id' => $customerId, 'holder_role' => 'primary', 'is_signatory' => 0],
    ]])->assertSessionHasErrors('holders.1.customer_id');
});

test('signature images are saved against the holder of the same row even when rows are reordered', function () {
    $request = aoiStart($this);
    aoiAccount($this, $request)->assertSessionHasNoErrors();
    $primary = $request->fresh()->customer;
    $joint = aoiCustomer($this, 'CIF-JOINT');

    aoiPut($this, $request, 'holders', ['holders' => [
        1 => ['customer_id' => $joint->id, 'holder_role' => 'joint', 'is_signatory' => 1, 'signature_image' => aoiPng('joint-sign.png'), 'thumb_image' => aoiPng('joint-thumb.png')],
        0 => ['customer_id' => $primary->id, 'holder_role' => 'primary', 'is_signatory' => 1, 'signature_image' => aoiPng('primary-sign.png'), 'thumb_image' => aoiPng('primary-thumb.png')],
    ]])->assertSessionHasNoErrors();

    $account = $request->fresh()->account;
    $jointHolder = $account->holders()->where('customer_id', $joint->id)->firstOrFail();
    $primaryHolder = $account->holders()->where('customer_id', $primary->id)->firstOrFail();

    $stored = fn ($holder, string $column): string => Storage::disk('local')->get($holder->specimenSignatures()->first()->{$column});

    expect($stored($jointHolder, 'signature_image_path'))->toEndWith('joint-sign.png')
        ->and($stored($jointHolder, 'thumb_left_image_path'))->toEndWith('joint-thumb.png')
        ->and($stored($primaryHolder, 'signature_image_path'))->toEndWith('primary-sign.png')
        ->and($stored($primaryHolder, 'thumb_left_image_path'))->toEndWith('primary-thumb.png');
});

// ---------------------------------------------------------------- #169

test('any customer can be found by CIF number, name or CNIC, however old', function () {
    $oldest = aoiCustomer($this, 'CIF-OLDEST', now()->subYears(5)->toDateTimeString());
    $oldest->identifications()->create([
        'identification_document_type_id' => IdentificationDocumentType::code('CNIC')->firstOrFail()->id,
        'document_number' => '81303-7777777-7',
        'is_primary' => true,
    ]);

    $rows = [];
    foreach (range(1, 205) as $number) {
        $rows[] = [
            'id' => (string) Str::uuid(), 'cif_number' => 'CIF-NEW-'.$number, 'branch_id' => $this->branch->id, 'cif_date' => now()->toDateString(),
            'customer_type' => 'individual', 'aof_form_type' => AccountOpeningRequest::FORM_INDIVIDUAL,
            'customer_category_id' => $oldest->customer_category_id, 'status' => 'draft', 'created_at' => now(), 'updated_at' => now(),
        ];
    }
    Customer::insert($rows);

    foreach (['CIF-OLDEST', 'Customer CIF-OLDEST', '7777777'] as $term) {
        $this->actingAs($this->admin)->getJson(route('account-openings.customers.search', ['q' => $term]))
            ->assertSuccessful()
            ->assertJsonPath('results.0.id', $oldest->id);
    }

    $request = aoiStart($this);
    aoiAccount($this, $request)->assertSessionHasNoErrors();
    expect($this->actingAs($this->admin)->get(route('account-openings.steps.edit', [$request, 'holders']))->assertSuccessful()->getContent())
        ->not->toContain('CIF-NEW-100');
});

test('a branch user finds only customers of their own branch', function () {
    $other = aoiCustomer($this, 'CIF-OTHER');
    $other->update(['branch_id' => $this->otherBranch->id]);
    aoiCustomer($this, 'CIF-MINE');

    $this->actingAs(aoiBranchUser($this, $this->branch))->getJson(route('account-openings.customers.search', ['q' => 'CIF-']))
        ->assertSuccessful()
        ->assertJsonCount(1, 'results');
});

// ---------------------------------------------------------------- #170

test('a blank identification gives a clear field error', function () {
    $request = aoiStart($this);

    aoiPut($this, $request, 'identification', [
        'identifications' => [['document_number' => '']],
        'addresses' => ['permanent_residential' => ['city' => 'Muzaffarabad']],
        'contacts' => ['mobile' => [1 => ['country_code' => '+92', 'value' => '3008169924']]],
    ])->assertSessionHasErrors(['identifications.0.document_number' => 'Enter at least one identification document.']);
});

test('the identification expiry must follow the issue date and an expired document needs the accepted tick', function () {
    $request = aoiStart($this);
    $row = fn (array $extra): array => [
        'identifications' => [['identification_document_type_id' => IdentificationDocumentType::code('CNIC')->firstOrFail()->id, 'document_number' => '81303-1234567-1', ...$extra]],
        'addresses' => ['permanent_residential' => ['city' => 'Muzaffarabad']],
        'contacts' => ['mobile' => [1 => ['country_code' => '+92', 'value' => '3008169924']]],
    ];

    aoiPut($this, $request, 'identification', $row(['issue_date' => '2025-01-01', 'expiry_date' => '2024-01-01']))
        ->assertSessionHasErrors('identifications.0.expiry_date');
    aoiPut($this, $request, 'identification', $row(['expiry_date' => '2020-01-01']))
        ->assertSessionHasErrors('identifications.0.is_expired_accepted');
    aoiPut($this, $request, 'identification', $row(['expiry_date' => '2020-01-01', 'is_expired_accepted' => 1]))
        ->assertSessionHasNoErrors();
});

test('the minor tick must match the date of birth', function () {
    $request = aoiStart($this);
    $gender = Gender::code('MALE')->firstOrFail()->id;

    aoiPut($this, $request, 'cif', ['full_name' => 'Ali', 'gender_id' => $gender, 'date_of_birth' => '1990-05-04', 'is_minor' => 1, 'guardian_name' => 'Guardian'])
        ->assertSessionHasErrors('is_minor');
    aoiPut($this, $request, 'cif', ['full_name' => 'Ali', 'gender_id' => $gender, 'date_of_birth' => now()->subYears(10)->toDateString()])
        ->assertSessionHasErrors('is_minor');
    aoiPut($this, $request, 'cif', ['full_name' => 'Ali', 'gender_id' => $gender, 'date_of_birth' => now()->subYears(10)->toDateString(), 'is_minor' => 1, 'guardian_name' => 'Guardian'])
        ->assertSessionHasNoErrors();
});

test('the minimum initial deposit applies to local currency only and is checked on the account step', function () {
    config(['account_opening.minimum_initial_deposit' => 1000]);
    $request = aoiStart($this);

    aoiAccount($this, $request, ['initial_deposit' => '10'])->assertSessionHasErrors('initial_deposit');
    aoiAccount($this, $request, ['initial_deposit' => '10', 'currency_id' => Currency::code('USD')->firstOrFail()->id])
        ->assertSessionHasNoErrors();
    aoiAccount($this, $request, ['initial_deposit' => '1500'])->assertSessionHasNoErrors();

    aoiPut($this, $request, 'cdd', [
        'income_sources' => [IncomeSource::active()->forForm('individual')->firstOrFail()->id],
        'account_purposes' => [AccountPurpose::active()->forForm('individual')->firstOrFail()->id],
        'initial_deposit' => '10',
    ])->assertSessionDoesntHaveErrors('initial_deposit');
});

test('the server accepts only income sources and account purposes of the selected form', function () {
    $request = aoiStart($this);
    aoiAccount($this, $request)->assertSessionHasNoErrors();

    $entityOnlyIncome = IncomeSource::active()->forForm('entity')->whereNotIn('id', IncomeSource::active()->forForm('individual')->select('id'))->first();
    $entityOnlyPurpose = AccountPurpose::active()->forForm('entity')->whereNotIn('id', AccountPurpose::active()->forForm('individual')->select('id'))->first();

    expect($entityOnlyIncome ?? $entityOnlyPurpose)->not->toBeNull();

    aoiPut($this, $request, 'cdd', [
        'income_sources' => [$entityOnlyIncome?->id ?? IncomeSource::active()->forForm('individual')->firstOrFail()->id],
        'account_purposes' => [$entityOnlyPurpose?->id ?? AccountPurpose::active()->forForm('individual')->firstOrFail()->id],
    ])->assertSessionHasErrors();
});

test('a checker who opens a submitted request only reads it: the status stays until they act', function () {
    $request = aoiStart($this);
    aoiAccount($this, $request)->assertSessionHasNoErrors();
    app(AccountOpeningWorkflow::class)->perform($request->fresh(), $this->admin, 'submit');

    actAs($this, aoiBranchChecker($this))->get(route('account-openings.show', $request))->assertSuccessful();
    expect($request->fresh()->status)->toBe('submitted');
});

test('submitting needs the maker permission only', function () {
    $request = aoiStart($this, as: aoiBranchUser($this, $this->branch));
    $role = Role::firstOrCreate(['name' => 'make-only', 'guard_name' => 'web']);
    $role->syncPermissions(['view account openings', 'make account openings']);
    $user = User::factory()->create(['branch_id' => $this->branch->id]);
    $user->assignRole($role);

    $this->flushSession();
    $response = $this->actingAs($user)->post(route('account-openings.submit', $request));

    expect($response->status())->not->toBe(403);
});

// ---------------------------------------------------------------- #159

test('submitting warns when the branch has no other branch checker', function () {
    $maker = aoiBranchUser($this, $this->branch);
    $request = completeAof($this, $maker);

    actAs($this, $maker)->post(route('account-openings.submit', $request))->assertSessionHas('success', fn ($message) => str_contains($message, 'no other user at this branch is a branch checker'));

    aoiBranchChecker($this);
    $second = completeAof($this, $maker);
    actAs($this, $maker)->post(route('account-openings.submit', $second))->assertSessionHas('success', fn ($message) => ! str_contains($message, 'Warning'));
});

test('the wizard sections follow the order of the print: special category before the customer details, documents before due diligence', function () {
    $request = aoiStart($this);

    $cif = $this->actingAs($this->admin)->get(route('account-openings.steps.edit', [$request, 'cif']))->assertSuccessful()->getContent();
    expect(strpos($cif, 'Special Category of Account'))->toBeLessThan(strpos($cif, 'Customer Details For Individuals'));

    aoiAccount($this, $request)->assertSessionHasNoErrors();

    $cdd = $this->actingAs($this->admin)->get(route('account-openings.steps.edit', [$request, 'cdd']))->assertSuccessful()->getContent();
    expect(strpos($cdd, 'Minimum Documentation to be Obtained'))->toBeLessThan(strpos($cdd, 'Type of Customer'))
        ->and(strpos($cdd, 'Type of Customer'))->toBeLessThan(strpos($cdd, 'Recommendation'));
});

// ---------------------------------------------------------------- #321

test('an applicant row with images but no customer is an error on that row, not dropped silently', function () {
    $request = aoiStart($this);
    aoiAccount($this, $request)->assertSessionHasNoErrors();

    aoiPut($this, $request, 'holders', ['holders' => [
        ['customer_id' => $request->customer_id, 'holder_role' => 'primary', 'is_signatory' => 1, 'signature_image' => aoiPng('sign.png'), 'thumb_image' => aoiPng('thumb.png')],
        ['customer_id' => '', 'holder_role' => 'joint', 'is_signatory' => 1, 'designation' => 'Partner', 'signature_image' => aoiPng('lost-sign.png')],
    ]])->assertSessionHasErrors(['holders.1.customer_id' => 'Select the customer for applicant 2, or clear this row.']);

    aoiPut($this, $request, 'holders', ['holders' => [
        ['customer_id' => $request->customer_id, 'holder_role' => 'primary', 'is_signatory' => 1, 'signature_image' => aoiPng('sign.png'), 'thumb_image' => aoiPng('thumb.png')],
        ['customer_id' => '', 'holder_role' => 'joint', 'is_signatory' => 1],
    ]])->assertSessionHasNoErrors();
});

test('the applicants step previews saved images and shows a missing image error under its picker', function () {
    $request = aoiStart($this);
    aoiAccount($this, $request)->assertSessionHasNoErrors();

    aoiPut($this, $request, 'holders', ['holders' => [
        ['customer_id' => $request->customer_id, 'holder_role' => 'primary', 'is_signatory' => 1],
    ]])->assertSessionHasErrors('holders.0.signature_image');

    $this->actingAs($this->admin)
        ->get(route('account-openings.steps.edit', [$request, 'holders']))
        ->assertSee('data-error-for="holders.0.signature_image"', false);

    aoiPut($this, $request, 'holders', ['holders' => [
        ['customer_id' => $request->customer_id, 'holder_role' => 'primary', 'is_signatory' => 1, 'signature_image' => aoiPng('sign.png'), 'thumb_image' => aoiPng('thumb.png')],
    ]])->assertSessionHasNoErrors();

    $specimen = $request->fresh()->account->holders()->firstOrFail()->specimenSignatures()->firstOrFail();

    $this->actingAs($this->admin)->get(route('account-openings.steps.edit', [$request, 'holders']))
        ->assertSee('src="'.e(AccountOpeningFiles::url($request, $specimen->signature_image_path)).'"', false)
        ->assertSee('src="'.e(AccountOpeningFiles::url($request, $specimen->thumb_left_image_path)).'"', false);
});

test('an account has only one primary account holder', function () {
    $request = aoiStart($this);
    aoiAccount($this, $request)->assertSessionHasNoErrors();
    $joint = aoiCustomer($this, 'CIF-JOINT');

    aoiPut($this, $request, 'holders', ['holders' => [
        ['customer_id' => $request->customer_id, 'holder_role' => 'primary', 'is_signatory' => 0],
        ['customer_id' => $joint->id, 'holder_role' => 'primary', 'is_signatory' => 0],
    ]])->assertSessionHasErrors(['holders.1.holder_role' => 'Only one applicant can be the primary account holder. Choose another role for applicant 2.']);

    expect($request->fresh()->account->holders)->toHaveCount(0);
});

// ---------------------------------------------------------------- #324

test('applicant 1 is always the request customer, whatever the browser sends', function () {
    $request = aoiStart($this);
    aoiAccount($this, $request)->assertSessionHasNoErrors();
    $someoneElse = aoiCustomer($this, 'CIF-SWAP');

    aoiPut($this, $request, 'holders', ['holders' => [
        ['customer_id' => $someoneElse->id, 'holder_role' => 'primary', 'is_signatory' => 0],
    ]])->assertSessionHasNoErrors();

    expect($request->fresh()->account->holders()->pluck('customer_id')->all())->toBe([$request->customer_id]);
});

test('step 1 does not change the start page answers', function () {
    $this->actingAs($this->admin)->post(route('account-openings.store'), [
        'branch_id' => $this->branch->id,
        'aof_form_type' => AccountOpeningRequest::FORM_INDIVIDUAL,
        'customer_category_id' => CustomerCategory::code('IND_OTHERS')->firstOrFail()->id,
        'customer_category_other' => 'Minor guardian account',
        'category_code_description' => 'IND-07 Guardian',
        'request_date' => now()->toDateString(),
    ])->assertSessionHasNoErrors();
    $request = AccountOpeningRequest::latest('id')->firstOrFail();

    aoiPut($this, $request, 'cif', [
        'full_name' => 'Ali Raza', 'date_of_birth' => '1990-05-04', 'gender_id' => Gender::code('MALE')->firstOrFail()->id,
        'customer_category_other' => 'Changed in step 1',
        'category_code_description' => 'Changed in step 1',
        'economic_sector_code' => '9999',
    ])->assertSessionHasNoErrors();

    $customer = $request->fresh()->customer;
    expect($customer->customer_category_other)->toBe('Minor guardian account')
        ->and($customer->category_code_description)->toBe('IND-07 Guardian')
        ->and($customer->economic_sector_code)->toBeNull();

    $this->actingAs($this->admin)->get(route('account-openings.steps.edit', [$request, 'cif']))->assertSuccessful()
        ->assertSee('data-edit-start-details', false)
        ->assertSee(route('account-openings.start-details.update', $request), false);
});

test('Edit start details corrects the start page answers of a draft, with the start page rules', function () {
    $this->actingAs($this->admin)->post(route('account-openings.store'), [
        'branch_id' => $this->branch->id,
        'aof_form_type' => AccountOpeningRequest::FORM_INDIVIDUAL,
        'customer_category_id' => CustomerCategory::code('IND_OTHERS')->firstOrFail()->id,
        'customer_category_other' => 'Typo acount',
        'request_date' => now()->toDateString(),
    ])->assertSessionHasNoErrors();
    $request = AccountOpeningRequest::latest('id')->firstOrFail();
    $update = fn (array $data) => $this->actingAs($this->admin)->put(route('account-openings.start-details.update', $request), $data);

    $update(['customer_category_other' => '', 'category_code_description' => 'IND-07'])
        ->assertSessionHasErrors(['customer_category_other' => 'Please specify the customer category when Others is chosen.']);

    $update(['customer_category_other' => 'Guardian account', 'category_code_description' => 'IND-07', 'economic_sector_code' => '8411'])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('account-openings.steps.edit', [$request, 'cif']));

    $customer = $request->fresh()->customer;
    expect($customer->customer_category_other)->toBe('Guardian account')
        ->and($customer->category_code_description)->toBe('IND-07')
        ->and($customer->economic_sector_code)->toBeNull(); // not used on the individual form
});

test('Edit start details is refused once the form is with the checker', function () {
    $request = completeAof($this, $this->admin);
    submitAs($this, $this->admin, $request);

    $this->actingAs($this->admin)->put(route('account-openings.start-details.update', $request), ['category_code_description' => 'Changed after submit'])
        ->assertRedirect(route('account-openings.show', $request))
        ->assertSessionHas('error');

    expect($request->fresh()->customer->category_code_description)->toBeNull();
});

// ---------------------------------------------------------------- #330

test('images chosen on a save that fails validation are kept and shown again, and the next save uses them', function () {
    $request = aoiStart($this);
    aoiAccount($this, $request)->assertSessionHasNoErrors();

    aoiPut($this, $request, 'holders', ['holders' => [
        ['customer_id' => $request->customer_id, 'holder_role' => 'primary', 'is_signatory' => 1, 'signature_image' => aoiPng('sign.png'), 'thumb_image' => aoiPng('thumb.png')],
        ['customer_id' => '', 'holder_role' => 'joint', 'designation' => 'Partner'],
    ]])->assertSessionHasErrors('holders.1.customer_id');

    $held = session()->getOldInput('holders.0');
    expect(Storage::disk('local')->get($held['signature_image_held']))->toEndWith('sign.png')
        ->and(Storage::disk('local')->get($held['thumb_image_held']))->toEndWith('thumb.png');

    $this->actingAs($this->admin)->get(route('account-openings.steps.edit', [$request, 'holders']))->assertSuccessful()
        ->assertSee('<input type="hidden" name="holders[0][signature_image_held]" value="'.$held['signature_image_held'].'" data-held-image>', false)
        ->assertSee('src="'.e(AccountOpeningFiles::url($request, $held['signature_image_held'])).'"', false)
        ->assertSee('Kept from your last try');
    $this->actingAs($this->admin)->get(AccountOpeningFiles::url($request, $held['thumb_image_held']))->assertSuccessful();

    // Fixed and saved again without choosing the images: the held ones are saved, and nothing stays held.
    aoiPut($this, $request, 'holders', ['holders' => [
        ['customer_id' => $request->customer_id, 'holder_role' => 'primary', 'is_signatory' => 1, ...$held],
    ]])->assertSessionHasNoErrors();

    $specimen = $request->fresh()->account->holders()->firstOrFail()->specimenSignatures()->where('is_active', true)->firstOrFail();
    expect(Storage::disk('local')->get($specimen->signature_image_path))->toEndWith('sign.png')
        ->and(Storage::disk('local')->get($specimen->thumb_left_image_path))->toEndWith('thumb.png')
        ->and($specimen->signature_image_path)->toStartWith('account-openings/'.$request->fresh()->account->id.'/signatures/')
        ->and(Storage::disk('local')->allFiles(AccountOpeningFiles::heldFolder($request)))->toBe([]);
});

test('an image that fails its own check is not kept', function () {
    $request = aoiStart($this);
    aoiAccount($this, $request)->assertSessionHasNoErrors();

    aoiPut($this, $request, 'holders', ['holders' => [
        ['customer_id' => $request->customer_id, 'holder_role' => 'primary', 'is_signatory' => 1, 'signature_image' => UploadedFile::fake()->create('sign.pdf', 10, 'application/pdf'), 'thumb_image' => aoiPng('thumb.png')],
    ]])->assertSessionHasErrors('holders.0.signature_image');

    expect(session()->getOldInput('holders.0'))->not->toHaveKey('signature_image_held')
        ->and(session()->getOldInput('holders.0'))->toHaveKey('thumb_image_held');
});

test('the photograph and witness signature chosen on a failed customer information save are kept and used by the next save', function () {
    $request = aoiStart($this);

    aoiPut($this, $request, 'cif', ['photograph' => aoiPng('photo.png'), 'witness_signature' => aoiPng('witness.png')])
        ->assertSessionHasErrors('full_name');

    $photo = session()->getOldInput('photograph_held');
    $witness = session()->getOldInput('witness_signature_held');
    expect(Storage::disk('local')->get($photo))->toEndWith('photo.png')
        ->and(Storage::disk('local')->get($witness))->toEndWith('witness.png');

    $this->actingAs($this->admin)->get(route('account-openings.steps.edit', [$request, 'cif']))->assertSuccessful()
        ->assertSee('<input type="hidden" name="photograph_held" value="'.$photo.'" data-held-image>', false)
        ->assertSee('<input type="hidden" name="witness_signature_held" value="'.$witness.'" data-held-image>', false);

    aoiPut($this, $request, 'cif', ['full_name' => 'Ali Raza', 'date_of_birth' => '1990-05-04', 'photograph_held' => $photo, 'witness_signature_held' => $witness])
        ->assertSessionHasNoErrors();

    $individual = $request->fresh()->customer->individual;
    expect(Storage::disk('local')->get($individual->photograph_path))->toEndWith('photo.png')
        ->and(Storage::disk('local')->get($individual->witness_signature_path))->toEndWith('witness.png')
        ->and($individual->photograph_path)->toStartWith('account-openings/'.$request->customer_id.'/identity/')
        ->and(Storage::disk('local')->allFiles(AccountOpeningFiles::heldFolder($request)))->toBe([]);
});

test('a checklist file chosen on a failed due diligence save is kept with its name and used by the next save', function () {
    $request = aoiStart($this);
    aoiAccount($this, $request)->assertSessionHasNoErrors();
    $typeId = DocumentRequirement::where('customer_category_id', $request->customer->customer_category_id)->firstOrFail()->document_type_id;

    aoiPut($this, $request, 'cdd', ['documents' => [$typeId => ['status' => 'received', 'file' => UploadedFile::fake()->create('id-card.pdf', 20, 'application/pdf')]]])
        ->assertSessionHasErrors('income_sources');

    $held = session()->getOldInput("documents.{$typeId}");
    expect($held['file_held_name'])->toBe('id-card.pdf')
        ->and(Storage::disk('local')->exists($held['file_held']))->toBeTrue();

    $this->actingAs($this->admin)->get(route('account-openings.steps.edit', [$request, 'cdd']))->assertSuccessful()
        ->assertSee('<input type="hidden" name="documents['.$typeId.'][file_held]" value="'.$held['file_held'].'" data-held-file>', false)
        ->assertSee('kept from your last try')
        ->assertSee('<option value="received" selected', false);

    aoiPut($this, $request, 'cdd', [
        'income_sources' => [IncomeSource::active()->forForm('individual')->firstOrFail()->id],
        'account_purposes' => [AccountPurpose::active()->forForm('individual')->firstOrFail()->id],
        'documents' => [$typeId => ['status' => 'received', 'file_held' => $held['file_held'], 'file_held_name' => 'id-card.pdf']],
    ])->assertSessionHasNoErrors();

    $document = $request->documents()->where('document_type_id', $typeId)->firstOrFail();
    expect($document->file_name)->toBe('id-card.pdf')
        ->and($document->file_path)->toStartWith('account-openings/'.$request->id.'/documents/')
        ->and(Storage::disk('local')->exists($document->file_path))->toBeTrue()
        ->and(Storage::disk('local')->allFiles(AccountOpeningFiles::heldFolder($request)))->toBe([]);
});

test('the applicants page shows the images saved last, not the first ones', function () {
    $request = aoiStart($this);
    aoiAccount($this, $request)->assertSessionHasNoErrors();
    $row = ['customer_id' => $request->customer_id, 'holder_role' => 'primary', 'is_signatory' => 1];

    aoiPut($this, $request, 'holders', ['holders' => [$row + ['signature_image' => aoiPng('first-sign.png'), 'thumb_image' => aoiPng('thumb.png')]]])
        ->assertSessionHasNoErrors();
    aoiPut($this, $request, 'holders', ['holders' => [$row + ['signature_image' => aoiPng('new-sign.png')]]])
        ->assertSessionHasNoErrors();

    $specimens = $request->fresh()->account->holders()->firstOrFail()->specimenSignatures()->get();
    $active = $specimens->firstWhere('is_active', true);
    $retired = $specimens->firstWhere('is_active', false);
    expect(Storage::disk('local')->get($active->signature_image_path))->toEndWith('new-sign.png');

    $this->actingAs($this->admin)->get(route('account-openings.steps.edit', [$request, 'holders']))->assertSuccessful()
        ->assertSee('src="'.e(AccountOpeningFiles::url($request, $active->signature_image_path)).'"', false)
        ->assertSee('src="'.e(AccountOpeningFiles::url($request, $active->thumb_left_image_path)).'"', false)
        ->assertDontSee(e(AccountOpeningFiles::url($request, $retired->signature_image_path)), false);
});

test('a held image of another request does not count and is not saved', function () {
    $other = aoiStart($this);
    aoiAccount($this, $other)->assertSessionHasNoErrors();
    $theirs = AccountOpeningFiles::hold($other, aoiPng('their-sign.png'));

    $request = aoiStart($this);
    aoiAccount($this, $request)->assertSessionHasNoErrors();

    aoiPut($this, $request, 'holders', ['holders' => [
        ['customer_id' => $request->customer_id, 'holder_role' => 'primary', 'is_signatory' => 1, 'signature_image_held' => $theirs, 'thumb_image' => aoiPng('thumb.png')],
    ]])->assertSessionHasErrors(['holders.0.signature_image' => 'Please upload the specimen signature for applicant 1 before continuing.']);

    expect(Storage::disk('local')->exists($theirs))->toBeTrue();
});
