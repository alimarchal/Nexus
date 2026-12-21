<?php

use App\Models\Account;
use App\Models\AccountOpeningRequest;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\CustomerCategory;
use App\Models\MaritalStatus;
use App\Models\RiskCategory;
use App\Models\User;
use App\Models\WorkflowEvent;
use App\Services\AccountOpeningWorkflow;
use App\Services\Workflow\Subjects\AccountOpeningSubject;
use App\Support\PaperForm\PaperFieldHelp;
use App\Support\PaperForm\PaperFormLayout;
use App\Support\PaperForm\PaperFormSchema;
use App\Support\PaperForm\PaperUploads;
use Database\Seeders\BajkAccountOpeningSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Support\AofActors;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(BajkAccountOpeningSeeder::class);

    $this->admin = User::factory()->create();
    $this->admin->assignRole('super-admin');
    $this->branch = Branch::factory()->create();
    AofActors::create($this, $this->branch);
});

function startOldForm(mixed $test): AccountOpeningRequest
{
    $test->actingAs($test->admin)->post(route('account-openings.store'), [
        'form_edition' => 'old',
        'branch_id' => $test->branch->id,
        'request_date' => now()->toDateString(),
    ])->assertSessionHasNoErrors()->assertRedirect();

    return AccountOpeningRequest::latest('id')->firstOrFail();
}

function saveOldForm(mixed $test, AccountOpeningRequest $request, array $data): TestResponse
{
    return $test->actingAs($test->admin)->put(route('account-openings.paper.update', $request), ['data' => $data]);
}

test('starting an old account opening needs only the branch and date and opens the paper form', function () {
    $request = startOldForm($this);

    expect($request->form_edition)->toBe('old')
        ->and($request->customer_id)->toBeNull()
        ->and($request->paperForm)->not->toBeNull();

    $this->actingAs($this->admin)->get(route('account-openings.steps.edit', [$request, 'cif']))
        ->assertRedirect(route('account-openings.paper.edit', $request));

    $this->actingAs($this->admin)->get(route('account-openings.paper.edit', $request))
        ->assertSuccessful()
        ->assertSee('Old Account Opening Form (BAJK paper form)')
        ->assertSee('Nature of Account');
});

test('the new form cannot open the paper form screen', function () {
    $this->actingAs($this->admin)->post(route('account-openings.store'), [
        'branch_id' => $this->branch->id,
        'aof_form_type' => AccountOpeningRequest::FORM_INDIVIDUAL,
        'customer_category_id' => CustomerCategory::code('INDIVIDUAL')->firstOrFail()->id,
        'request_date' => now()->toDateString(),
    ])->assertRedirect();

    $this->actingAs($this->admin)->get(route('account-openings.paper.edit', AccountOpeningRequest::firstOrFail()))->assertNotFound();
});

test('the paper form saves the key word, languages, hold mail, supplementary card and expected balance', function () {
    $request = startOldForm($this);

    saveOldForm($this, $request, [
        'account_nature' => 'individual',
        'individual_kind' => 'joint',
        'title_of_account' => 'Ali Raza and Sara Raza',
        'key_word' => 'Kashmir2026',
        'hold_mail' => 'yes',
        'preferred_language_1' => 'Urdu',
        'preferred_language_2' => 'English',
        'supplementary_card' => 'no',
        'expected_average_balance' => '250000',
    ])->assertSessionHasNoErrors()->assertRedirect(route('account-openings.show', $request));

    $form = $request->fresh()->paperForm;

    expect($form->key_word)->toBe('Kashmir2026')
        ->and($form->display_name)->toBe('Ali Raza and Sara Raza')
        ->and($form->data)->toMatchArray([
            'hold_mail' => 'yes', 'preferred_language_1' => 'Urdu', 'preferred_language_2' => 'English',
            'supplementary_card' => 'no', 'expected_average_balance' => 250000.0,
        ])
        ->and(DB::table('account_opening_paper_forms')->value('key_word'))->not->toContain('Kashmir2026');
});

test('the key word must be at least 6 characters', function () {
    $request = startOldForm($this);

    saveOldForm($this, $request, ['account_nature' => 'individual', 'individual_kind' => 'single', 'key_word' => 'abc'])
        ->assertSessionHasErrors('data.key_word');
});

test('applicant 2 and individual sections only apply to the matching nature of account', function () {
    $request = startOldForm($this);

    saveOldForm($this, $request, [
        'account_nature' => 'individual', 'individual_kind' => 'single',
        'preferred_language_1' => 'Urdu', 'preferred_language_2' => 'English',
    ])->assertSessionHasNoErrors();

    expect($request->fresh()->paperForm->data)->not->toHaveKey('preferred_language_2');

    saveOldForm($this, $request, [
        'account_nature' => 'business',
        'key_word' => 'secretword', 'son_of' => 'Someone', 'preferred_language_1' => 'Urdu',
    ])->assertSessionHasNoErrors();

    expect($request->fresh()->paperForm->data)->not->toHaveKeys(['son_of', 'preferred_language_1'])
        ->and($request->fresh()->paperForm->key_word)->toBeNull();
});

test('the request page lists the mandatory fields still empty and blocks submitting until they are filled', function () {
    $request = startOldForm($this);
    saveOldForm($this, $request, ['account_nature' => 'individual', 'individual_kind' => 'single'])->assertSessionHasNoErrors();

    $this->actingAs($this->admin)->get(route('account-openings.show', $request))
        ->assertSuccessful()
        ->assertSee('Mandatory fields still empty')
        ->assertSee('Key/Secret Word');

    $this->actingAs($this->admin)->post(route('account-openings.submit', $request))->assertSessionHas('error');
    expect($request->fresh()->status)->toBe('draft');

    saveOldForm($this, $request, completeIndividual())->assertSessionHasNoErrors();

    $this->actingAs($this->admin)->post(route('account-openings.submit', $request))->assertSessionHas('success');
    expect($request->fresh()->status)->toBe('submitted');
});

test('the saved form is shown on the request page and print, and the key word is not printed', function () {
    $request = startOldForm($this);
    saveOldForm($this, $request, [
        'account_nature' => 'individual', 'individual_kind' => 'single', 'title_of_account' => 'Ali Raza',
        'key_word' => 'Kashmir2026', 'supplementary_card' => 'yes', 'expected_average_balance' => '1500',
    ]);

    foreach (['show', 'print'] as $page) {
        $this->actingAs($this->admin)->get(route("account-openings.$page", $request))
            ->assertSuccessful()
            ->assertSee('Ali Raza')
            ->assertSee('Supplementary Card Required')
            ->assertSee('1,500.00')
            ->assertDontSee('Kashmir2026');
    }
});

test('the history records the change without the key word', function () {
    $request = startOldForm($this);
    saveOldForm($this, $request, ['account_nature' => 'individual', 'individual_kind' => 'single', 'title_of_account' => 'Ali Raza', 'key_word' => 'Kashmir2026']);

    $history = WorkflowEvent::query()->where('instance_id', $request->fresh()->workflow_instance_id)->where('event', 'step_saved')->firstOrFail();

    expect(collect($history->changes)->first(fn ($change, $label) => str_starts_with($label, 'Title of Account'))['new'])->toBe('Ali Raza')
        ->and(json_encode($history->changes))->not->toContain('Kashmir2026');
});

test('the old request appears in the list under its title and can be found by it', function () {
    $request = startOldForm($this);
    saveOldForm($this, $request, ['account_nature' => 'individual', 'individual_kind' => 'single', 'title_of_account' => 'Zubair Ahmed']);

    $this->actingAs($this->admin)->get(route('account-openings.index', ['filter' => ['search' => 'Zubair']]))
        ->assertSee('Zubair Ahmed')
        ->assertSee($request->request_number);
});

test('other banks, products of interest and the introducer are saved and shown', function () {
    $request = startOldForm($this);

    saveOldForm($this, $request, [
        'account_nature' => 'individual', 'individual_kind' => 'single', 'title_of_account' => 'Ali Raza',
        'other_banks' => [
            ['bank_name' => 'HBL', 'deposit' => '1', 'credit_cards' => '0', 'loans' => '1', 'other' => ''],
            ['bank_name' => 'UBL', 'deposit' => '0', 'credit_cards' => '1', 'loans' => '0', 'other' => 'Locker'],
        ],
        'other_products' => ['credit_cards', 'other'],
        'other_products_other' => 'Takaful',
        'introducer_name' => 'Imran Khan', 'introducer_cnic' => '82101-1234567-1', 'introducer_telephone' => '0300-1234567',
        'introducer_address' => 'Muzaffarabad', 'introducer_bank_branch' => 'BAJK Main Branch', 'introducer_account_no' => '0012345',
        'introducer_signed' => '1', 'introducer_known_years' => '3', 'introducer_known_months' => '6', 'introducer_verified_by' => 'Branch Manager',
    ])->assertSessionHasNoErrors();

    $data = $request->fresh()->paperForm->data;

    expect($data['other_banks'])->toHaveCount(2)
        ->and($data['other_banks'][0])->toMatchArray(['bank_name' => 'HBL', 'deposit' => true, 'credit_cards' => false, 'loans' => true])
        ->and($data['other_banks'][1])->toMatchArray(['bank_name' => 'UBL', 'credit_cards' => true, 'other' => 'Locker'])
        ->and($data['other_products'])->toBe(['credit_cards', 'other'])
        ->and($data['other_products_other'])->toBe('Takaful')
        ->and($data)->toMatchArray(['introducer_name' => 'Imran Khan', 'introducer_known_years' => 3, 'introducer_known_months' => 6, 'introducer_signed' => true]);

    foreach (['show', 'print'] as $page) {
        $this->actingAs($this->admin)->get(route("account-openings.$page", $request))
            ->assertSuccessful()
            ->assertSee('Your Relationship with Other Banks')
            ->assertSee('HBL')->assertSee('UBL')->assertSee('Locker')
            ->assertSee('Takaful')
            ->assertSee('Imran Khan')->assertSee('BAJK Main Branch');
    }
});

test('the specify box for Other products is dropped when Other is not ticked', function () {
    $request = startOldForm($this);

    saveOldForm($this, $request, ['account_nature' => 'individual', 'individual_kind' => 'single', 'other_products' => ['mortgage'], 'other_products_other' => 'stale'])
        ->assertSessionHasNoErrors();

    expect($request->fresh()->paperForm->data['other_products_other'])->toBeNull();
});

test('contact persons and existing BAJK relationships belong to business accounts only', function () {
    $request = startOldForm($this);

    $business = [
        'account_nature' => 'business',
        'contact_persons' => [
            ['name' => 'Sara', 'designation' => 'Accountant', 'telephone' => '05822-1'],
            ['name' => '', 'designation' => '', 'telephone' => ''],
            ['name' => 'Bilal', 'designation' => 'Director', 'telephone' => '05822-2'],
        ],
        'bajk_relationships' => [['branch_name' => 'Main', 'branch_code' => '0101', 'account_no' => '555', 'account_title' => 'Current']],
    ];

    saveOldForm($this, $request, $business)->assertSessionHasNoErrors();
    $data = $request->fresh()->paperForm->data;

    expect($data['contact_persons'])->toHaveCount(2)
        ->and($data['contact_persons'][1]['name'])->toBe('Bilal')
        ->and($data['bajk_relationships'][0]['branch_code'])->toBe('0101');

    $this->actingAs($this->admin)->get(route('account-openings.show', $request))
        ->assertSee('Contact Persons')->assertSee('Accountant')->assertSee('Your Existing Relationships with BAJK');

    saveOldForm($this, $request, ['account_nature' => 'individual', 'individual_kind' => 'single'] + $business)->assertSessionHasNoErrors();
    expect($request->fresh()->paperForm->data)->not->toHaveKeys(['contact_persons', 'bajk_relationships']);
});

test('no more than four contact persons and two other banks are taken', function () {
    $request = startOldForm($this);

    saveOldForm($this, $request, ['account_nature' => 'business', 'contact_persons' => array_fill(0, 5, ['name' => 'X'])])
        ->assertSessionHasErrors('data.contact_persons');
    saveOldForm($this, $request, ['account_nature' => 'business', 'other_banks' => array_fill(0, 3, ['bank_name' => 'X'])])
        ->assertSessionHasErrors('data.other_banks');
});

test('the introducer name, bank/branch and account number are mandatory before submitting', function () {
    $request = startOldForm($this);
    saveOldForm($this, $request, ['account_nature' => 'individual', 'individual_kind' => 'single', 'title_of_account' => 'Ali Raza', 'key_word' => 'Kashmir2026'])->assertSessionHasNoErrors();

    $this->actingAs($this->admin)->get(route('account-openings.show', $request))
        ->assertSee('Mandatory fields still empty')
        ->assertSee('Bank/Branch')->assertSee('Account No.');

    saveOldForm($this, $request, ['account_nature' => 'individual', 'individual_kind' => 'single', 'introducer_known_months' => '12'])
        ->assertSessionHasErrors('data.introducer_known_months');
});

test('the edit screen lists every section of the paper form in paper order', function () {
    $request = startOldForm($this);

    $html = $this->actingAs($this->admin)->get(route('account-openings.paper.edit', $request))->assertSuccessful()->getContent();

    $keys = ['header', 'currency_type', 'nature', 'particulars', 'personal', 'next_of_kin', 'business', 'bajk_relationships', 'other_banks', 'wallet',
        'zakat', 'products', 'operating', 'special_instructions', 'introducer', 'terms', 'signatures', 'bank_use', 'kyc_individual', 'kyc_business',
        'recommendation', 'authorization', 'documents'];
    $positions = array_map(fn ($key) => strpos($html, 'data-section="'.$key.'"'), $keys);

    expect($positions)->each->not->toBeFalse()
        ->and($positions)->toBe(collect($positions)->sort()->values()->all());
});

test('the header starts with the branch and date of the request', function () {
    $request = startOldForm($this);

    $this->actingAs($this->admin)->get(route('account-openings.paper.edit', $request))
        ->assertSee('value="'.$this->branch->code.'"', false)
        ->assertSee('value="'.now()->toDateString().'"', false);
});

test('a complete individual form saves and then submits for approval', function () {
    $request = startOldForm($this);

    saveOldForm($this, $request, completeIndividual([
        'account_no' => '77-1', 'relationship_id' => 'R-9',
        'account_currency' => 'fcy', 'pkr_account_types' => [], 'fcy_account_types' => ['other'], 'fcy_account_types_other' => 'Roshan', 'currency' => 'jpy',
        'email' => 'ali@example.com', 'mobile' => '0300-1234567', 'a1_dob' => '1990-05-01', 'a1_id_type' => 'cnic', 'a1_id_number' => '82101-1111111-1',
        'nok_name' => 'Sara Raza', 'nok_relationship' => 'Wife',
        'card_type' => 'gold', 'name_on_card' => 'ALI RAZA', 'zakat_deduction' => 'yes',
        'signing_authority' => 'other', 'signing_authority_other' => 'Wife on death', 'special_instructions' => 'Call before 5pm',
        'signatories' => [['name' => 'Ali Raza', 'signed' => '1', 'stamped' => '0']],
        'special_category' => ['illiterate'], 'kyc_customer_type' => 'referred', 'kyc_referred_by' => 'Imran',
        'kyc_source_of_funds' => ['family_business'], 'kyc_transaction_mode' => ['cash', 'other'], 'kyc_transaction_mode_other' => 'Hawala',
        'kyc_purpose' => ['personal_saving'], 'initial_deposit' => '5000',
        'recommendation' => [['name' => 'Staff One', 'employee_no' => 'E-5', 'signed' => '1']],
        'docs_individual' => ['d1', 'd2'],
    ]))->assertSessionHasNoErrors();

    $data = $request->fresh()->paperForm->data;

    expect($data)->toMatchArray([
        'currency' => 'jpy', 'fcy_account_types' => ['other'], 'fcy_account_types_other' => 'Roshan', 'signing_authority_other' => 'Wife on death',
        'kyc_transaction_mode_other' => 'Hawala', 'docs_individual' => ['d1', 'd2'], 'terms_accepted' => true,
    ])->and($data['signatories'][0])->toMatchArray(['name' => 'Ali Raza', 'signed' => true, 'stamped' => false]);

    $this->actingAs($this->admin)->post(route('account-openings.submit', $request))->assertSessionHas('success');
    expect($request->fresh()->status)->toBe('submitted');

    $this->actingAs($this->admin)->get(route('account-openings.print', $request))
        ->assertSee('Illiterate')->assertSee('Roshan')->assertSee('Hawala')->assertSee('Documents/Papers to be Obtained')
        ->assertSee('Attested copy of CNIC/Passport');
});

test('the Other specify text is kept only while Other is chosen', function () {
    $request = startOldForm($this);

    saveOldForm($this, $request, ['account_nature' => 'individual', 'individual_kind' => 'single', 'a1_occupation' => 'student', 'a1_occupation_other' => 'stale text'])
        ->assertSessionHasNoErrors();
    expect($request->fresh()->paperForm->data['a1_occupation_other'])->toBeNull();

    saveOldForm($this, $request, ['account_nature' => 'individual', 'individual_kind' => 'single', 'a1_occupation' => 'other', 'a1_occupation_other' => 'Shopkeeper'])
        ->assertSessionHasNoErrors();
    expect($request->fresh()->paperForm->data['a1_occupation_other'])->toBe('Shopkeeper');
});

test('a joint account needs applicant 2 and a single account ignores applicant 2', function () {
    $request = startOldForm($this);

    saveOldForm($this, $request, completeIndividual(['a2_name' => 'Ignored', 'a2_gender' => 'female']))->assertSessionHasNoErrors();
    expect($request->fresh()->paperForm->data)->not->toHaveKey('a2_name');

    saveOldForm($this, $request, completeIndividual(['individual_kind' => 'joint']))->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->get(route('account-openings.show', $request))->assertSee('Applicant 2: Name');

    $this->actingAs($this->admin)->post(route('account-openings.submit', $request))->assertSessionHas('error');
    expect($request->fresh()->status)->toBe('draft');
});

test('the business sections and mandatory fields apply to business accounts only', function () {
    $request = startOldForm($this);

    saveOldForm($this, $request, ['account_nature' => 'business', 'business_kind' => 'sole_proprietorship', 'title_of_account' => 'Raza Traders', 'business_name' => 'Raza Traders',
        'nature_of_business' => 'import_export', 'business_cnic' => '82101-2222222-2', 'a1_name' => 'Ignored', 'nok_name' => 'Ignored'])
        ->assertSessionHasNoErrors();

    expect($request->fresh()->paperForm->data)->toMatchArray(['business_name' => 'Raza Traders', 'business_cnic' => '82101-2222222-2'])
        ->not->toHaveKeys(['a1_name', 'nok_name']);

    $this->actingAs($this->admin)->get(route('account-openings.show', $request))
        ->assertSee('Particulars of Account (Business Account)')
        ->assertSee('For Bank Use Only: KYC (Business Account)')
        ->assertDontSee('Next of Kin')
        ->assertSee('Office E-mail')->assertSee('Office Fax');
});

test('the documents checklist follows the nature of account', function () {
    $request = startOldForm($this);

    $checklists = [
        ['individual', null, 'Attested copy of CNIC/Passport', 'Partnership deed signed by all partners'],
        ['business', 'partnership', 'Partnership deed signed by all partners', 'Board resolution'],
        ['business', 'joint_stock', 'Certificate of Commencement of Business', 'Partnership deed signed by all partners'],
        ['business', 'sole_proprietorship', 'NTN/Sales Tax Registration certificate (optional)', 'Board resolution'],
        ['business', 'association', 'Instrument of Trust', 'Board resolution'],
        ['business', 'foreign_mission', 'Documents as per the Foreign Exchange manual', 'Instrument of Trust'],
        ['business', 'other', 'Letter of Administration or Probate', 'Instrument of Trust'],
    ];

    foreach ($checklists as [$nature, $kind, $shown, $hidden]) {
        saveOldForm($this, $request, array_filter(['account_nature' => $nature, 'individual_kind' => 'single', 'business_kind' => $kind]))->assertSessionHasNoErrors();

        $this->actingAs($this->admin)->get(route('account-openings.print', $request))->assertSee($shown)->assertDontSee($hidden);
    }
});

test('the Type of ATM/Debit Card field is always shown in the BAJK Wallet section and its value is kept', function () {
    $request = startOldForm($this);

    $html = $this->actingAs($this->admin)->get(route('account-openings.paper.edit', $request))->assertSuccessful()->getContent();
    expect($html)->toContain('data-field="card_type"')->toContain('data-field="name_on_card"')
        ->and($html)->not->toMatch('/data-field="card_type"\s+x-show/');

    saveOldForm($this, $request, ['account_nature' => 'business', 'business_kind' => 'partnership', 'card_type' => 'gold', 'name_on_card' => 'X'])->assertSessionHasNoErrors();
    expect($request->fresh()->paperForm->data)->toMatchArray(['card_type' => 'gold', 'name_on_card' => 'X']);

    saveOldForm($this, $request, ['account_nature' => 'business', 'business_kind' => 'sole_proprietorship', 'card_type' => 'silver', 'name_on_card' => 'RAZA TRADERS'])->assertSessionHasNoErrors();
    expect($request->fresh()->paperForm->data)->toMatchArray(['card_type' => 'silver', 'name_on_card' => 'RAZA TRADERS']);
});

test('field formats are validated', function () {
    $request = startOldForm($this);

    saveOldForm($this, $request, completeIndividual(['email' => 'not-an-email', 'a1_dob' => now()->addDay()->toDateString(), 'card_type' => 'platinum', 'account_currency' => 'fcy', 'pkr_account_types' => [], 'fcy_account_types' => ['saving'], 'currency' => 'yen']))
        ->assertSessionHasErrors(['data.email', 'data.a1_dob', 'data.card_type', 'data.currency']);
});

test('the terms and conditions must be accepted before submitting, and the official text comes from the config files', function () {
    $request = startOldForm($this);
    saveOldForm($this, $request, completeIndividual(['terms_accepted' => '0']))->assertSessionHasNoErrors();

    $this->actingAs($this->admin)->post(route('account-openings.submit', $request))->assertSessionHas('error');
    $this->actingAs($this->admin)->get(route('account-openings.paper.edit', $request))->assertSee('has not been loaded yet');

    config(['paper_form.terms' => ['The customer shall keep the key word secret.', 'The bank may close dormant accounts.'], 'paper_form.indemnity' => 'I indemnify the Bank.']);

    $this->actingAs($this->admin)->get(route('account-openings.paper.edit', $request))
        ->assertSee('The customer shall keep the key word secret.')->assertSee('I indemnify the Bank.')->assertDontSee('has not been loaded yet');
    $this->actingAs($this->admin)->get(route('account-openings.print', $request))->assertSee('The bank may close dormant accounts.');

    saveOldForm($this, $request, completeIndividual())->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->post(route('account-openings.submit', $request))->assertSessionHas('success');
});

test('an approved old form is locked and cannot be edited', function () {
    $request = startOldForm($this);
    saveOldForm($this, $request, completeIndividual())->assertSessionHasNoErrors();
    $request->update(['status' => 'approved', 'locked_at' => now()]);

    $this->actingAs($this->admin)->get(route('account-openings.paper.edit', $request))->assertRedirect(route('account-openings.show', $request));
    saveOldForm($this, $request, completeIndividual(['title_of_account' => 'Changed']))->assertRedirect(route('account-openings.show', $request));

    expect($request->fresh()->paperForm->display_name)->toBe('Ali Raza');
});

test('a stale answer left in a hidden field does not switch other fields on', function () {
    $request = startOldForm($this);

    saveOldForm($this, $request, ['account_nature' => 'individual', 'individual_kind' => 'single', 'business_kind' => 'partnership', 'partnership_kind' => 'registered', 'docs_partnership' => ['d1']])
        ->assertSessionHasNoErrors();

    expect($request->fresh()->paperForm->data)->not->toHaveKeys(['business_kind', 'partnership_kind', 'docs_partnership']);
});

test('no radio group name is used in two sections, because a browser treats them as one group', function () {
    $radios = collect(PaperFormSchema::sections())
        ->flatMap(fn ($section) => collect($section['fields'])->where('type', 'radio')->pluck('name'));

    expect($radios->duplicates()->all())->toBe([]);
});

test('the business hold mail and customer type are saved under their own names', function () {
    $request = startOldForm($this);

    saveOldForm($this, $request, ['account_nature' => 'business', 'business_hold_mail' => 'yes', 'kyc_business_customer_type' => 'referred', 'kyc_business_referred_by' => 'Imran'])
        ->assertSessionHasNoErrors();

    expect($request->fresh()->paperForm->data)->toMatchArray(['business_hold_mail' => 'yes', 'kyc_business_customer_type' => 'referred', 'kyc_business_referred_by' => 'Imran']);
});

test('the form type of an old request follows its nature of account', function () {
    $request = startOldForm($this);
    expect($request->aof_form_type)->toBe(AccountOpeningRequest::FORM_INDIVIDUAL);

    saveOldForm($this, $request, ['account_nature' => 'business', 'business_kind' => 'partnership', 'partnership_kind' => 'registered'])->assertSessionHasNoErrors();
    expect($request->fresh()->aof_form_type)->toBe(AccountOpeningRequest::FORM_ENTITY);

    saveOldForm($this, $request, completeIndividual())->assertSessionHasNoErrors();
    expect($request->fresh()->aof_form_type)->toBe(AccountOpeningRequest::FORM_INDIVIDUAL);
});

test('the list filter by form type shows old and new requests of that type', function () {
    $business = startOldForm($this);
    saveOldForm($this, $business, ['account_nature' => 'business', 'business_kind' => 'joint_stock', 'company_kind' => 'private']);
    $individual = startOldForm($this);
    saveOldForm($this, $individual, completeIndividual());

    $this->actingAs($this->admin)->get(route('account-openings.index', ['filter' => ['aof_form_type' => AccountOpeningRequest::FORM_ENTITY]]))
        ->assertSuccessful()->assertSee($business->request_number)->assertDontSee($individual->request_number);
    $this->actingAs($this->admin)->get(route('account-openings.index', ['filter' => ['aof_form_type' => AccountOpeningRequest::FORM_INDIVIDUAL]]))
        ->assertSuccessful()->assertSee($individual->request_number)->assertDontSee($business->request_number);
});

test('the migration corrects the form type of existing old business requests and leaves the rest alone', function () {
    $business = startOldForm($this);
    $individual = startOldForm($this);
    $empty = startOldForm($this);
    $business->paperForm->update(['data' => ['account_nature' => 'business']]);
    $individual->paperForm->update(['data' => ['account_nature' => 'individual']]);
    AccountOpeningRequest::whereKey($individual->id)->update(['aof_form_type' => AccountOpeningRequest::FORM_ENTITY]);
    AccountOpeningRequest::whereKey($business->id)->update(['aof_form_type' => AccountOpeningRequest::FORM_INDIVIDUAL]);

    (require database_path('migrations/2026_10_26_120000_set_old_account_opening_form_type_from_nature_of_account.php'))->up();

    expect($business->fresh()->aof_form_type)->toBe(AccountOpeningRequest::FORM_ENTITY)
        ->and($individual->fresh()->aof_form_type)->toBe(AccountOpeningRequest::FORM_INDIVIDUAL)
        ->and($empty->fresh()->aof_form_type)->toBe(AccountOpeningRequest::FORM_INDIVIDUAL);
});

/**
 * Save a complete old individual form and take it through submit and approve.
 *
 * @param  array<string, mixed>  $data
 */
function approveOldIndividual(mixed $test, array $data = []): AccountOpeningRequest
{
    $request = startOldForm($test);
    saveOldForm($test, $request, completeIndividual([
        'account_no' => '0101-5550001', 'pkr_account_types' => ['pls_saving'], 'mobile' => '0300-1234567', 'email' => 'ali@example.com',
        'a1_dob' => '1990-05-01', 'a1_id_type' => 'cnic', 'a1_id_number' => '82101-1111111-1', 'signing_authority' => 'singly',
        'mailing_post_code' => '13100', ...$data,
    ]))->assertSessionHasNoErrors();
    $test->actingAs($test->admin)->post(route('account-openings.submit', $request))->assertSessionHas('success');

    return throughTheDesk($test, $request);
}

/**
 * A submitted request through the branch checker, the Operations desk and the desk manager to core banking.
 */
function throughTheDesk(mixed $test, AccountOpeningRequest $request): AccountOpeningRequest
{
    coreBankingAnswers();
    $request = AofActors::act($request, $test->checker, 'approve');
    app(AccountOpeningWorkflow::class)->engine()->pick(app(AccountOpeningWorkflow::class)->instance($request), $test->officer);
    app(AccountOpeningSubject::class)->setRiskCategory($request, $test->officer, RiskCategory::query()->where('code', 'LOW')->sole());
    $request = AofActors::act($request, $test->officer, 'approve');

    return AofActors::act($request, $test->manager, 'push_core_banking');
}

test('approving an old request creates the customer and the account from the paper form', function () {
    $request = approveOldIndividual($this);

    $customer = $request->customer;
    $account = $request->account;

    $this->actingAs($this->admin)->get(route('account-openings.show', $request))
        ->assertSee('Created from this form')->assertSee($customer->cif_number)->assertSee('0101-5550001');

    expect($customer)->not->toBeNull()
        ->and($customer->cif_number)->not->toBeEmpty()
        ->and($customer->status)->toBe('active')
        ->and($customer->individual->full_name)->toBe('Ali Raza')
        ->and($customer->individual->date_of_birth->toDateString())->toBe('1990-05-01')
        ->and($customer->identifications->first()->document_number)->toBe('82101-1111111-1')
        ->and($customer->contacts->pluck('value')->all())->toContain('0300-1234567', 'ali@example.com')
        ->and($customer->addresses->pluck('address_type')->all())->toContain('mailing')
        ->and($account->account_number)->toBe('0101-5550001')
        ->and($account->title_of_account)->toBe('Ali Raza')
        ->and($account->status)->toBe('active')
        ->and($account->product->code)->toBe('PLS')
        ->and($account->currency->code)->toBe('PKR')
        ->and($account->iban)->toStartWith('PK')
        ->and($account->holders)->toHaveCount(1)
        ->and($account->holders->first()->customer_id)->toBe($customer->id)
        ->and($account->holders->first()->holder_role)->toBe('primary');
});

test('the marital status is a drop-down of every status, with Other (specify)', function () {
    $field = collect(PaperFormSchema::sections())->pluck('fields')->flatten(1)->firstWhere('name', 'a1_marital_status');

    expect($field['type'])->toBe('select')
        ->and($field['options'])->toBe(['single' => 'Single', 'married' => 'Married', 'widowed' => 'Widowed', 'divorced' => 'Divorced', 'separated' => 'Separated', 'other' => 'Other (specify)'])
        ->and($field['other'])->toBe('other');

    $request = startOldForm($this);
    saveOldForm($this, $request, completeIndividual(['a1_marital_status' => 'engaged']))->assertSessionHasErrors('data.a1_marital_status');
});

test('Other marital status needs the typed status, which is cleared once another status is chosen', function () {
    $request = startOldForm($this);

    // A draft saves without it, but the form cannot be submitted until the other status is typed.
    saveOldForm($this, $request, completeIndividual(['a1_marital_status' => 'other']))->assertSessionHasNoErrors();
    expect(PaperFormSchema::missingRequired($request->fresh()->paperForm->values()))->toBe(['Applicant 1: Marital Status (Other, specify)']);
    $this->actingAs($this->admin)->post(route('account-openings.submit', $request))
        ->assertSessionHas('error', 'Fill in the mandatory fields before submitting: Applicant 1: Marital Status (Other, specify)');
    expect(collect(PaperFormLayout::requiredBySection()['personal'] ?? [])->firstWhere('name', 'a1_marital_status_other')['show'])
        ->toMatchArray(['a1_marital_status' => ['other']]);

    saveOldForm($this, $request, completeIndividual(['a1_marital_status' => 'other', 'a1_marital_status_other' => 'Engaged']))->assertSessionHasNoErrors();
    expect($request->fresh()->paperForm->data['a1_marital_status_other'])->toBe('Engaged');

    saveOldForm($this, $request, completeIndividual(['a1_marital_status' => 'widowed', 'a1_marital_status_other' => 'Engaged']))->assertSessionHasNoErrors();
    expect($request->fresh()->paperForm->data['a1_marital_status_other'])->toBeNull();
});

test('registering an old form links each new marital status, and Others keeps the typed text', function (string $picked, string $code, ?string $other) {
    $request = approveOldIndividual($this, ['a1_marital_status' => $picked, 'a1_marital_status_other' => $other]);

    expect($request->customer->individual->maritalStatus->code)->toBe($code)
        ->and($request->customer->individual->marital_status_other)->toBe($other);
})->with([
    'widowed' => ['widowed', 'WIDOWED', null],
    'divorced' => ['divorced', 'DIVORCED', null],
    'separated' => ['separated', 'SEPARATED', null],
    'other' => ['other', 'MS_OTHERS', 'Engaged'],
    'married (saved before)' => ['married', 'MARRIED', null],
]);

test('the migration adds the new marital statuses to a database seeded before, once', function () {
    MaritalStatus::query()->whereIn('code', ['WIDOWED', 'DIVORCED', 'SEPARATED'])->delete();
    $migration = require database_path('migrations/2026_12_09_111055_add_widowed_divorced_separated_marital_statuses.php');

    $migration->up();
    $migration->up();

    expect(MaritalStatus::query()->orderBy('sort_order')->pluck('code')->all())->toBe(['MARRIED', 'SINGLE', 'WIDOWED', 'DIVORCED', 'SEPARATED', 'MS_OTHERS']);
});

test('a customer with the same CNIC is linked, not duplicated', function () {
    $first = approveOldIndividual($this);
    $second = approveOldIndividual($this, ['account_no' => '0101-5550002', 'title_of_account' => 'Ali Raza (savings)']);

    expect($second->customer_id)->toBe($first->customer_id)
        ->and($second->account_id)->not->toBe($first->account_id)
        ->and(Customer::count())->toBe(1)
        ->and(Account::count())->toBe(2);

    // The same CNIC typed without dashes is the same customer.
    $third = approveOldIndividual($this, ['account_no' => '0101-5550003', 'a1_id_number' => '8210111111111']);
    expect($third->customer_id)->toBe($first->customer_id)->and(Customer::count())->toBe(1);
});

test('a joint old request creates a customer for each applicant', function () {
    $request = approveOldIndividual($this, [
        'individual_kind' => 'joint',
        'a2_name' => 'Sara Raza', 'a2_parent_relation' => 'do', 'a2_parent_name' => 'Hussain Raza', 'a2_gender' => 'female',
        'a2_marital_status' => 'married', 'a2_nationality' => 'Pakistani', 'a2_country_of_residence' => 'Pakistan', 'a2_occupation' => 'house_wife',
        'a2_id_type' => 'cnic', 'a2_id_number' => '82101-2222222-2',
    ]);

    expect($request->account->holders)->toHaveCount(2)
        ->and($request->account->holders->pluck('holder_role')->all())->toBe(['primary', 'joint'])
        ->and($request->account->holders->map(fn ($holder) => $holder->customer->displayName())->all())->toBe(['Ali Raza', 'Sara Raza']);
});

test('a business old request creates an entity customer linked by its NTN', function () {
    $request = startOldForm($this);
    saveOldForm($this, $request, ['account_nature' => 'business', 'business_kind' => 'partnership', 'partnership_kind' => 'registered', 'business_name' => 'Kashmir Traders', 'title_of_account' => 'Kashmir Traders', 'business_ntn' => '1234567-8', 'pkr_account_types' => ['current']]);
    expect($request->fresh()->aof_form_type)->toBe(AccountOpeningRequest::FORM_ENTITY);

    // Straight to the checker: the business sections are not all filled in, which the route itself does not check.
    app(AccountOpeningWorkflow::class)->perform($request->fresh(), $this->admin, 'submit');
    throughTheDesk($this, $request);

    $customer = $request->fresh()->customer;
    expect($customer->customer_type)->toBe(Customer::TYPE_ENTITY)
        ->and($customer->organization->business_name)->toBe('Kashmir Traders')
        ->and($customer->customerCategory->code)->toBe('PARTNERSHIP')
        ->and($request->fresh()->account->product->code)->toBe('BCA');
});

test('a retried core banking push does not register the paper form twice', function () {
    coreBankingAnswers(Http::response(['status' => 'rejected', 'errors' => ['x' => 'down']], 503));
    $request = startOldForm($this);
    saveOldForm($this, $request, completeIndividual(['account_no' => '0101-5550001', 'a1_id_number' => '82101-1111111-1', 'pkr_account_types' => ['pls_saving']]))->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->post(route('account-openings.submit', $request))->assertSessionHas('success');
    $request = AofActors::act($request, $this->checker, 'approve');
    app(AccountOpeningWorkflow::class)->engine()->pick(app(AccountOpeningWorkflow::class)->instance($request), $this->officer);
    app(AccountOpeningSubject::class)->setRiskCategory($request, $this->officer, RiskCategory::query()->where('code', 'LOW')->sole());
    $request = AofActors::act(AofActors::act($request, $this->officer, 'approve'), $this->manager, 'push_core_banking');
    $accountId = $request->account_id;

    expect($request->cbs_status)->toBe('failed')->and($accountId)->not->toBeNull();

    coreBankingAnswers();
    $request = AofActors::act($request, $this->manager, 'retry_push');

    expect($request->account_id)->toBe($accountId)->and($request->cbs_status)->toBe('acknowledged')
        ->and(Customer::count())->toBe(1)->and(Account::count())->toBe(1);
});

test('a customer created from an old request is found for the holder box of a new form', function () {
    $request = approveOldIndividual($this);

    $results = $this->actingAs($this->admin)->getJson(route('account-openings.customers.search', ['q' => '82101-1111111-1']))->assertSuccessful()->json('results');

    expect($results)->toHaveCount(1)->and($results[0]['id'])->toBe($request->customer_id)->and($results[0]['text'])->toContain('Ali Raza');
});

test('old requests are found in the list by CNIC and account number, before and after approval', function () {
    $pending = startOldForm($this);
    saveOldForm($this, $pending, completeIndividual(['account_no' => '0101-9990001', 'a1_id_number' => '82101-3333333-3']))->assertSessionHasNoErrors();
    $approved = approveOldIndividual($this);

    foreach (['82101-3333333-3', '0101-9990001'] as $term) {
        $this->actingAs($this->admin)->get(route('account-openings.index', ['filter' => ['search' => $term]]))
            ->assertSuccessful()->assertSee($pending->request_number)->assertDontSee($approved->request_number);
    }
    foreach (['82101-1111111-1', '0101-5550001'] as $term) {
        $this->actingAs($this->admin)->get(route('account-openings.index', ['filter' => ['search' => $term]]))
            ->assertSuccessful()->assertSee($approved->request_number)->assertDontSee($pending->request_number);
    }
});

test('a declined old request creates no customer and no account', function () {
    $request = startOldForm($this);
    saveOldForm($this, $request, completeIndividual(['account_no' => '0101-5550001']))->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->post(route('account-openings.submit', $request))->assertSessionHas('success');

    $request = AofActors::act($request, $this->checker, 'decline', ['reason' => 'Customer withdrew']);

    expect($request->status)->toBe('declined')->and($request->customer_id)->toBeNull()->and($request->account_id)->toBeNull()
        ->and(Customer::count())->toBe(0)->and(Account::count())->toBe(0);
});

/**
 * A saved old individual form (two applicants when joint) ready for uploads.
 */
function oldFormForUploads(mixed $test, array $data = []): AccountOpeningRequest
{
    Storage::fake('local');
    Storage::fake('public');

    $request = startOldForm($test);
    saveOldForm($test, $request, completeIndividual($data))->assertSessionHasNoErrors();

    return $request->fresh();
}

function uploadToOldForm(mixed $test, AccountOpeningRequest $request, string $slot, ?UploadedFile $file = null): TestResponse
{
    return $test->actingAs($test->admin)->post(route('account-openings.paper.uploads.store', $request), [
        'slot' => $slot,
        'file' => $file ?? UploadedFile::fake()->image('signature.png', 200, 80),
    ]);
}

test('the signature, the thumb impression and each document of the checklist can be uploaded on the old form', function () {
    $request = oldFormForUploads($this);

    foreach (['signature:applicant_1', 'thumb:applicant_1', 'document:docs_individual.d1'] as $slot) {
        uploadToOldForm($this, $request, $slot)->assertSessionHasNoErrors()->assertSessionHas('success');
    }

    $uploads = $request->fresh()->getMedia('paper_uploads');
    expect($uploads)->toHaveCount(3)
        ->and($uploads->pluck('disk')->unique()->all())->toBe(['local'])
        ->and($uploads->map(fn ($media) => $media->getCustomProperty('slot'))->all())->toBe(['signature:applicant_1', 'thumb:applicant_1', 'document:docs_individual.d1']);
    Storage::disk('local')->assertExists($uploads->first()->getPathRelativeToRoot());
    Storage::disk('public')->assertMissing($uploads->first()->getPathRelativeToRoot());

    $this->actingAs($this->admin)->get(route('account-openings.paper.edit', $request))
        ->assertSuccessful()->assertSee('Specimen signature - Applicant 1 (Ali Raza)')->assertSee('Thumb impression - Applicant 1')->assertSee('Attested copy of CNIC/Passport');
});

test('the uploads are shown on the request page and the print, and a new upload replaces the one in the same place', function () {
    $request = oldFormForUploads($this);
    uploadToOldForm($this, $request, 'signature:applicant_1', UploadedFile::fake()->image('first.png'));
    uploadToOldForm($this, $request, 'signature:applicant_1', UploadedFile::fake()->image('second.png'));

    $uploads = $request->fresh()->getMedia('paper_uploads');
    expect($uploads)->toHaveCount(1)->and($uploads->first()->getCustomProperty('original_filename'))->toBe('second.png');

    foreach (['account-openings.show', 'account-openings.print'] as $route) {
        $this->actingAs($this->admin)->get(route($route, $request))
            ->assertSee('Uploaded signatures and documents')->assertSee('second.png')
            ->assertSee(route('account-openings.paper.uploads.show', [$request, $uploads->first()->id]), false);
    }

    $this->actingAs($this->admin)->get(route('account-openings.print', $request))->assertDontSee('first.png');

    $this->actingAs($this->admin)->get(route('account-openings.paper.uploads.show', [$request, $uploads->first()->id]))->assertSuccessful();
});

test('an upload can be removed, and uploads and removals are written to the history', function () {
    $request = oldFormForUploads($this);
    uploadToOldForm($this, $request, 'document:docs_individual.d2', UploadedFile::fake()->create('service-card.pdf', 40, 'application/pdf'));
    $media = $request->fresh()->getMedia('paper_uploads')->first();

    $this->actingAs($this->admin)->delete(route('account-openings.paper.uploads.destroy', [$request, $media->id]))->assertSessionHas('success');

    expect($request->fresh()->getMedia('paper_uploads'))->toHaveCount(0);
    $changes = WorkflowEvent::query()->where('instance_id', $request->fresh()->workflow_instance_id)->where('step', 'paper')->get()->pluck('changes')->filter()->map(fn ($c) => collect($c)->first())->values();
    expect($changes->contains(fn ($c) => $c['new'] === 'service-card.pdf'))->toBeTrue()
        ->and($changes->contains(fn ($c) => $c['old'] === 'service-card.pdf' && $c['new'] === null))->toBeTrue();
});

test('only the signature and document slots of this form can be uploaded, as images or PDFs', function () {
    $request = oldFormForUploads($this);

    uploadToOldForm($this, $request, 'signature:applicant_2')->assertSessionHasErrors('slot');
    uploadToOldForm($this, $request, 'document:docs_partnership.d1')->assertSessionHasErrors('slot');
    uploadToOldForm($this, $request, 'signature:applicant_1', UploadedFile::fake()->create('virus.exe', 10, 'application/x-msdownload'))->assertSessionHasErrors('file');
    uploadToOldForm($this, $request, 'signature:applicant_1', UploadedFile::fake()->create('big.pdf', 6000, 'application/pdf'))->assertSessionHasErrors('file');

    expect($request->fresh()->getMedia('paper_uploads'))->toHaveCount(0);
});

test('a joint form has a signature and a thumb impression for each applicant', function () {
    $request = oldFormForUploads($this, [
        'individual_kind' => 'joint',
        'a2_name' => 'Sara Raza', 'a2_parent_relation' => 'do', 'a2_parent_name' => 'Hussain Raza', 'a2_gender' => 'female',
        'a2_marital_status' => 'married', 'a2_nationality' => 'Pakistani', 'a2_country_of_residence' => 'Pakistan', 'a2_occupation' => 'house_wife',
    ]);

    uploadToOldForm($this, $request, 'signature:applicant_2')->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->get(route('account-openings.paper.edit', $request))->assertSee('Specimen signature - Applicant 2 (Sara Raza)');
});

test('uploads cannot be added or removed once the request is submitted or approved, but can still be opened', function () {
    $request = oldFormForUploads($this);
    uploadToOldForm($this, $request, 'signature:applicant_1');
    $media = $request->fresh()->getMedia('paper_uploads')->first();

    $this->actingAs($this->admin)->post(route('account-openings.submit', $request))->assertSessionHas('success');

    uploadToOldForm($this, $request, 'thumb:applicant_1')->assertRedirect(route('account-openings.show', $request))->assertSessionHas('error');
    $this->actingAs($this->admin)->delete(route('account-openings.paper.uploads.destroy', [$request, $media->id]))->assertSessionHas('error');
    expect($request->fresh()->getMedia('paper_uploads'))->toHaveCount(1);
    $this->actingAs($this->admin)->get(route('account-openings.paper.uploads.show', [$request, $media->id]))->assertSuccessful();

    throughTheDesk($this, $request);
    uploadToOldForm($this, $request, 'thumb:applicant_1')->assertSessionHas('error');
    expect($request->fresh()->getMedia('paper_uploads'))->toHaveCount(1);
});

test('a user of another branch cannot open or change the uploads', function () {
    $request = oldFormForUploads($this);
    uploadToOldForm($this, $request, 'signature:applicant_1');
    $media = $request->fresh()->getMedia('paper_uploads')->first();

    $outsider = User::factory()->create(['branch_id' => Branch::factory()->create()->id]);
    $outsider->assignRole(['branch', 'aof-branch-maker']);

    $this->flushSession();
    app('auth')->forgetGuards();
    $this->actingAs($outsider)->get(route('account-openings.paper.uploads.show', [$request, $media->id]))->assertNotFound();
    $this->actingAs($outsider)->delete(route('account-openings.paper.uploads.destroy', [$request, $media->id]))->assertNotFound();
});

test('a business form offers a signature for each authorized applicant named on it', function () {
    $request = startOldForm($this);
    saveOldForm($this, $request, ['account_nature' => 'business', 'business_kind' => 'partnership', 'partnership_kind' => 'registered', 'signatories' => [['name' => 'Partner One'], ['name' => 'Partner Two']]]);

    expect(PaperUploads::signatureSlots($request->fresh()->paperForm->values()))->toHaveKeys(['signature:applicant_1', 'thumb:applicant_2'])
        ->and(PaperUploads::documentSlots($request->fresh()->paperForm->values()))->toHaveKey('document:docs_partnership.d1');
});

test('an upload can be made and removed in place with a JSON answer, so the page does not reload and unsaved form data is kept', function () {
    $request = oldFormForUploads($this);

    $response = $this->actingAs($this->admin)->postJson(route('account-openings.paper.uploads.store', $request), [
        'slot' => 'signature:applicant_1',
        'file' => UploadedFile::fake()->image('signature.png', 200, 80),
    ])->assertOk()->assertJsonPath('upload.name', 'signature.png')->assertJsonStructure(['message', 'upload' => ['name', 'show_url', 'destroy_url']]);

    expect($request->fresh()->getMedia('paper_uploads'))->toHaveCount(1);

    $this->actingAs($this->admin)->deleteJson($response->json('upload.destroy_url'))->assertOk()->assertJsonStructure(['message']);
    expect($request->fresh()->getMedia('paper_uploads'))->toHaveCount(0);
});

test('a bad file is answered with JSON validation errors and nothing is stored', function () {
    $request = oldFormForUploads($this);

    $this->actingAs($this->admin)->postJson(route('account-openings.paper.uploads.store', $request), [
        'slot' => 'signature:applicant_1',
        'file' => UploadedFile::fake()->create('malware.exe', 10),
    ])->assertUnprocessable()->assertJsonValidationErrors('file');

    expect($request->fresh()->getMedia('paper_uploads'))->toHaveCount(0);
});

test('the upload screen uploads without reloading the page', function () {
    $request = oldFormForUploads($this);

    $this->actingAs($this->admin)->get(route('account-openings.paper.edit', $request))->assertSuccessful()
        ->assertSee('paperUpload(', false)->assertSee('@change="sendFile($refs.file)"', false)->assertDontSee('<form method="POST" action="'.route('account-openings.paper.uploads.store', $request), false);
});

test('the print of an old form never shows the "text has not been loaded" warning, while the edit screen still does', function () {
    config(['paper_form.terms' => [], 'paper_form.indemnity' => '']);
    $request = startOldForm($this);
    saveOldForm($this, $request, completeIndividual())->assertSessionHasNoErrors();

    $this->actingAs($this->admin)->get(route('account-openings.paper.edit', $request))->assertSee('has not been loaded yet');
    $this->actingAs($this->admin)->get(route('account-openings.print', $request))->assertSuccessful()->assertDontSee('has not been loaded yet');
});

test('each box only takes its own kind of data: CNIC, phone, NTN, post code and names are checked, a bare 13-digit CNIC gets its dashes', function () {
    $request = startOldForm($this);

    saveOldForm($this, $request, ['account_nature' => 'individual', 'individual_kind' => 'single', 'nok_cnic' => '8210-1234', 'mobile' => '0300-12ab567', 'a1_ntn' => 'NTN77', 'a1_name' => 'Ali 123', 'mailing_post_code' => '1025'])
        ->assertSessionHasErrors(['data.nok_cnic', 'data.mobile', 'data.a1_ntn', 'data.a1_name']);

    saveOldForm($this, $request, ['account_nature' => 'individual', 'individual_kind' => 'single', 'nok_cnic' => '8210112345671', 'mobile' => '+92 300 1234567', 'a1_ntn' => '1234567-8', 'a1_name' => 'Ali Raza', 'a1_id_type' => 'passport', 'a1_id_number' => 'AB1234567'])
        ->assertSessionHasNoErrors();

    expect($request->fresh()->paperForm->data)->toMatchArray(['nok_cnic' => '82101-1234567-1', 'a1_id_number' => 'AB1234567']);
});

test('no date on the old form may be in the future, today is accepted (issue #292)', function () {
    $request = startOldForm($this);
    $tomorrow = now()->bank()->addDay()->toDateString();

    saveOldForm($this, $request, ['account_nature' => 'business', 'business_kind' => 'partnership', 'form_date' => $tomorrow, 'commencement_date' => $tomorrow])
        ->assertSessionHasErrors(['data.form_date', 'data.commencement_date']);

    saveOldForm($this, $request, ['account_nature' => 'business', 'business_kind' => 'partnership', 'form_date' => now()->bank()->toDateString(), 'commencement_date' => now()->bank()->toDateString()])
        ->assertSessionHasNoErrors();
});

test('an old request cannot be started with a future date (issue #292)', function () {
    $this->actingAs($this->admin)->post(route('account-openings.store'), [
        'form_edition' => 'old',
        'branch_id' => $this->branch->id,
        'request_date' => now()->bank()->addDay()->toDateString(),
    ])->assertSessionHasErrors('request_date');

    expect(AccountOpeningRequest::count())->toBe(0);
});

test('the date boxes of the old form do not offer a future date', function () {
    $request = startOldForm($this);

    $this->actingAs($this->admin)->get(route('account-openings.paper.edit', $request))
        ->assertSee('id="paper_form_date" type="date" name="data[form_date]" max="'.now()->bank()->toDateString().'"', false)
        ->assertSee('id="paper_commencement_date" type="date" name="data[commencement_date]" max="'.now()->bank()->toDateString().'"', false);
});

test('the branch code and name come from the branch of the request and cannot be changed (issue #293)', function () {
    $request = startOldForm($this);

    saveOldForm($this, $request, ['account_nature' => 'individual', 'branch_code' => '9999', 'branch_name' => 'Somewhere else'])
        ->assertSessionHasNoErrors();

    expect($request->fresh()->paperForm->data)->toMatchArray(['branch_code' => $this->branch->code, 'branch_name' => $this->branch->name]);

    $this->actingAs($this->admin)->get(route('account-openings.paper.edit', $request))
        ->assertSee('id="paper_branch_code" name="data[branch_code]" type="text" value="'.$this->branch->code.'" readonly', false)
        ->assertSee('id="paper_branch_name" name="data[branch_name]" type="text" value="'.e($this->branch->name).'" readonly', false);
});

test('only one account type can be chosen, Pak Rupee or Foreign Currency (issue #294)', function () {
    $request = startOldForm($this);

    saveOldForm($this, $request, ['account_nature' => 'individual', 'account_currency' => 'pkr', 'pkr_account_types' => ['current', 'pls_saving']])
        ->assertSessionHasErrors('data.pkr_account_types');
    saveOldForm($this, $request, ['account_nature' => 'individual', 'pkr_account_types' => ['current'], 'fcy_account_types' => ['saving'], 'currency' => 'usd'])
        ->assertSessionHasErrors('data.fcy_account_types');

    saveOldForm($this, $request, ['account_nature' => 'individual', 'account_currency' => 'fcy', 'fcy_account_types' => ['saving'], 'currency' => 'usd'])->assertSessionHasNoErrors();
    expect($request->fresh()->paperForm->data)->toMatchArray(['account_currency' => 'fcy', 'fcy_account_types' => ['saving'], 'currency' => 'usd'])
        ->not->toHaveKey('pkr_account_types');
});

test('the currency belongs to a foreign currency account and is dropped for a Pak Rupee account (issue #294)', function () {
    $request = startOldForm($this);

    saveOldForm($this, $request, ['account_nature' => 'individual', 'account_currency' => 'pkr', 'pkr_account_types' => ['current'], 'currency' => 'usd'])->assertSessionHasNoErrors();

    expect($request->fresh()->paperForm->data)->toMatchArray(['account_currency' => 'pkr', 'pkr_account_types' => ['current']])->not->toHaveKey('currency');
});

test('the currency of account comes first and the account type must be one of that currency (issue #306)', function (string $currency, string $wrongField) {
    $request = startOldForm($this);

    saveOldForm($this, $request, ['account_nature' => 'individual', 'account_currency' => $currency, $wrongField => ['current']])
        ->assertSessionHasErrors(['data.'.$wrongField => 'Choose an account type of the chosen Currency of Account.']);

    // Without a type yet, the currency of account and the type are both mandatory before submitting.
    saveOldForm($this, $request, completeIndividual(['account_currency' => null, 'pkr_account_types' => []]))->assertSessionHasNoErrors();
    expect(PaperFormSchema::missingRequired($request->fresh()->paperForm->values()))->toBe(['Currency of Account']);
    saveOldForm($this, $request, completeIndividual(['account_currency' => $currency, 'pkr_account_types' => []]))->assertSessionHasNoErrors();
    expect(PaperFormSchema::missingRequired($request->fresh()->paperForm->values()))
        ->toContain($currency === 'pkr' ? 'Type of Account (Pak Rupee A/c)' : 'Type of Account (Foreign Currency A/c)');
})->with([
    'Pak Rupee refuses a Foreign Currency type' => ['pkr', 'fcy_account_types'],
    'Foreign Currency refuses a Pak Rupee type' => ['fcy', 'pkr_account_types'],
]);

test('an Other account type needs its text before submitting, and choosing another type clears it (issue #306)', function () {
    $request = startOldForm($this);

    saveOldForm($this, $request, completeIndividual(['pkr_account_types' => ['other']]))->assertSessionHasNoErrors();
    expect(PaperFormSchema::missingRequired($request->fresh()->paperForm->values()))->toBe(['Type of Account (Pak Rupee A/c) (Other, specify)']);

    saveOldForm($this, $request, completeIndividual(['pkr_account_types' => ['current'], 'pkr_account_types_other' => 'Asaan']))->assertSessionHasNoErrors();
    expect($request->fresh()->paperForm->data['pkr_account_types_other'])->toBeNull();
});

test('a form saved before the currency of account existed opens with it taken from the account type (issue #306)', function (array $saved, string $currency) {
    $request = startOldForm($this);
    $request->paperForm->update(['data' => ['account_nature' => 'individual', ...$saved]]);

    expect($request->fresh()->paperForm->values()['account_currency'])->toBe($currency);

    $this->actingAs($this->admin)->get(route('account-openings.paper.edit', $request))
        ->assertSuccessful()
        ->assertSee('<option value="'.$currency.'" selected', false);

    $this->actingAs($this->admin)->get(route('account-openings.print', $request))
        ->assertSuccessful()
        ->assertSee($currency === 'pkr' ? 'Type of Account (Pak Rupee A/c)' : 'Type of Account (Foreign Currency A/c)');
})->with([
    'Pak Rupee' => [['pkr_account_types' => ['pls_saving']], 'pkr'],
    'Foreign Currency' => [['pkr_account_types' => [], 'fcy_account_types' => ['saving'], 'currency' => 'usd'], 'fcy'],
]);

test('the account type is picked from a drop-down that still posts it as a list (issue #294, #306)', function () {
    $request = startOldForm($this);

    $this->actingAs($this->admin)->get(route('account-openings.paper.edit', $request))
        ->assertSee('id="paper_account_currency" name="data[account_currency]"', false)
        ->assertSee('data-single-choice="account_type"', false)
        ->assertSee('name="data[pkr_account_types][]"', false)
        ->assertSee('id="paper_other_products" name="data[other_products][]" multiple', false)
        ->assertDontSee('type="radio"', false);
});

test('only one special category of account can be chosen, and it can be cleared (issue #299)', function () {
    $request = startOldForm($this);

    saveOldForm($this, $request, ['account_nature' => 'individual', 'special_category' => ['bajk_staff', 'minor']])
        ->assertSessionHasErrors(['data.special_category' => 'Tick only one: Special Category of Account.']);

    saveOldForm($this, $request, ['account_nature' => 'individual', 'special_category' => ['minor']])->assertSessionHasNoErrors();
    expect($request->fresh()->paperForm->data['special_category'])->toBe(['minor']);

    saveOldForm($this, $request, ['account_nature' => 'individual'])->assertSessionHasNoErrors();
    expect($request->fresh()->paperForm->data['special_category'])->toBe([]);

    $this->actingAs($this->admin)->get(route('account-openings.paper.edit', $request))
        ->assertSee('data-single-choice="special_category"', false)
        ->assertSee('name="data[special_category][]"', false);
});

test('without a nature of account, section 19 says to choose it in section 3 (issue #300)', function () {
    $request = startOldForm($this);

    $this->actingAs($this->admin)->get(route('account-openings.paper.edit', $request))
        ->assertSuccessful()
        ->assertSee('data-documents-empty', false)
        ->assertSee('Choose the <b>Nature of Account</b> in section 3 first', false)
        ->assertSee('go(\'nature\')', false)
        ->assertDontSee('data-document-upload', false);
});

test('each document of section 19 is uploaded on its own row next to its tick box (issue #300)', function () {
    $request = oldFormForUploads($this);
    uploadToOldForm($this, $request, 'document:docs_individual.d1')->assertSessionHasNoErrors();

    $response = $this->actingAs($this->admin)->get(route('account-openings.paper.edit', $request))->assertSuccessful();

    foreach (range(1, 6) as $n) {
        $response->assertSee('data-document-slot="document:docs_individual.d'.$n.'"', false);
    }
    // Choosing or dropping a file uploads it at once; the signatures card shows with the Documents step.
    $response->assertSee('@change="sendFile($refs.file)"', false)
        ->assertSee('dropInto($refs.file, $event) && sendFile($refs.file)', false)
        ->assertSee('signature.png')
        ->assertSee('x-show="showAll || current === \'documents\'"', false)
        ->assertDontSee('data-slot="document:', false);
});

test('a checklist that is not saved yet asks to save before uploading (issue #300)', function () {
    $request = oldFormForUploads($this);

    // The business checklists are on the page for when the nature of account changes, but have no upload slots yet.
    $this->actingAs($this->admin)->get(route('account-openings.paper.edit', $request))
        ->assertSee('data-document-checklist="docs_partnership"', false)
        ->assertSee('data-document-save-first', false)
        ->assertDontSee('data-document-slot="document:docs_partnership.d1" x-data', false);
});

test('the old form prints from its own page, and opening the copy is not counted (issue #301)', function () {
    $request = startOldForm($this);

    $this->actingAs($this->admin)->get(route('account-openings.show', $request))
        ->assertSee('x-data="aofPrintButton(', false)->assertSee('data-aof-view-copy', false);
    $this->actingAs($this->admin)->get(route('account-openings.print', $request))
        ->assertSee('data-print-copy', false)->assertSee('.in-frame .no-print', false);
    expect($request->fresh()->print_count)->toBe(0);

    $this->actingAs($this->admin)->postJson(route('account-openings.print.record', $request))->assertSuccessful();
    expect($request->fresh()->print_count)->toBe(1);
});

test('the print shows only the chosen answer of a one-choice question, and every item of the document checklist', function () {
    $request = startOldForm($this);
    saveOldForm($this, $request, [
        'account_nature' => 'business', 'business_kind' => 'partnership', 'partnership_kind' => 'registered',
        'nature_of_business' => 'other_services', 'nature_of_business_other' => 'Courier', 'docs_partnership' => ['d1'],
    ])->assertSessionHasNoErrors();

    $this->actingAs($this->admin)->get(route('account-openings.print', $request))
        ->assertSuccessful()
        ->assertSee('data-value="nature_of_business">Other Services: Courier</td>', false)
        ->assertSee('<li class="on">☑ CNIC copies of all partners</li>', false)
        ->assertSee('<li>☐ Partnership deed signed by all partners</li>', false);
});

test('the old form offers the joint applicant a copy of applicant 1, the field notes on focus and a padlock on the branch boxes', function () {
    $request = startOldForm($this);

    $this->actingAs($this->admin)->get(route('account-openings.paper.edit', $request))
        ->assertSuccessful()
        ->assertSee('data-copy-applicant', false)
        ->assertSee('Same as Applicant 1')
        ->assertSee('data-focus-note', false)
        ->assertSee(PaperFieldHelp::all()['form_date']['note'])
        ->assertSee('data-readonly-lock', false)
        ->assertSee('data-paper-save', false);
});

test('next, previous and ctrl+s save the old form and keep it open, while save goes to the summary', function () {
    $request = startOldForm($this);

    $this->actingAs($this->admin)->put(route('account-openings.paper.update', $request), ['data' => ['account_no' => '1234567'], 'save_and_stay' => '1'])
        ->assertRedirect(route('account-openings.paper.edit', $request))
        ->assertSessionHas('success', 'The old account opening form was saved.');

    expect($request->paperForm()->firstOrFail()->values()['account_no'] ?? null)->toBe('1234567');

    saveOldForm($this, $request, ['a1_name' => 'Ali Raza'])->assertRedirect(route('account-openings.show', $request));
});
