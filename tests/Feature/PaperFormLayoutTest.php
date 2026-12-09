<?php

use App\Models\AccountOpeningRequest;
use App\Models\Branch;
use App\Models\User;
use App\Support\AccountOpeningEditTarget;
use App\Support\PaperForm\PaperFieldHelp;
use App\Support\PaperForm\PaperFormHelp;
use App\Support\PaperForm\PaperFormLayout;
use App\Support\PaperForm\PaperFormSchema;
use Database\Seeders\BajkAccountOpeningSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;

function paperSection(string $key): array
{
    return collect(PaperFormSchema::sections())->firstWhere('key', $key);
}

test('the boxes of each applicant are framed under the applicant, in the paper order, with short labels and numbers', function () {
    $groups = PaperFormLayout::groups(paperSection('personal'));
    $applicant1 = collect($groups)->firstWhere('legend', 'Applicant 1');

    expect(collect($groups)->pluck('legend')->all())->toBe(['Applicant 1', 'Applicant 2'])
        ->and(array_column($applicant1['items'], 'label'))->toContain('Name', 'Date of Birth', 'Preferred Language')
        ->and($applicant1['items'][0]['number'])->toBe(1)
        ->and(collect($groups)->firstWhere('legend', 'Applicant 2')['show'])->toBe(['individual_kind' => 'joint']);

    // Nothing is lost or moved: the boxes come out in the order of the paper form.
    $names = collect($groups)->flatMap(fn ($group) => array_map(fn ($item) => $item['field']['name'], $group['items']))->all();
    $paper = collect(paperSection('personal')['fields'])->where('type', '!=', 'heading')->pluck('name')->all();
    expect($names)->toBe($paper);
});

test('a box after an address that does not belong to it stands on its own', function () {
    $groups = PaperFormLayout::groups(paperSection('particulars'));

    expect(collect($groups)->firstWhere('legend', 'Mailing Address')['required'])->toBeTrue()
        ->and(array_column(collect($groups)->firstWhere('legend', 'Mailing Address')['items'], 'label'))->toBe(['Tehsil/District', 'City/Village/Raqba', 'Post Code', 'Telephone'])
        ->and(collect($groups)->first(fn ($group) => $group['legend'] === null && $group['items'][0]['field']['name'] === 'email'))->not->toBeNull();
});

test('every box of the form has its own help in English: a note on what to write and its rules', function () {
    $help = PaperFieldHelp::all();

    expect(collect($help)->filter(fn ($item) => blank($item['note']))->keys()->all())->toBe([]);

    // A bank form: the help is English only, with no Urdu (Arabic script) anywhere.
    $text = collect($help)->flatMap(fn ($item) => [$item['title'], $item['note'], ...$item['rules']])
        ->merge(PaperFormHelp::SECTIONS)->implode(' ');
    expect(preg_match('/\p{Arabic}/u', $text))->toBe(0);

    expect($help['form_date']['rules'])->toContain('Today or an earlier date; never a future date.')
        ->and($help['title_of_account']['rules'][0])->toStartWith('Mandatory')
        ->and($help['branch_code']['rules'])->toContain('Filled in for you and cannot be changed.')
        ->and(implode(' ', $help['pkr_account_types']['rules']))->toContain('Choose one only')
        ->and($help['a1_name']['note'])->toBe($help['a2_name']['note'])
        ->and(implode(' ', $help['a1_id_number']['rules']))->toContain('CNIC, 13 digits', 'passport, 6 to 15');
});

test('every choice question is a drop-down, several-choice ones a multi-select, and the document checklist stays as ticks', function () {
    $fields = collect(PaperFormSchema::sections())->flatMap(fn ($section) => $section['fields'])->keyBy('name');

    foreach (['account_currency', 'currency', 'account_nature', 'individual_kind', 'hold_mail', 'a1_gender', 'a1_marital_status', 'card_type', 'supplementary_card', 'zakat_deduction', 'signing_authority', 'kyc_customer_type', 'kyc_public_figure', 'pkr_account_types', 'fcy_account_types', 'special_category'] as $name) {
        expect(PaperFormLayout::isDropdown($fields[$name]))->toBeTrue("{$name} should be a drop-down")
            ->and(PaperFormLayout::isMultiDropdown($fields[$name]))->toBeFalse();
    }

    foreach (['other_products', 'kyc_source_of_funds', 'kyc_transaction_mode', 'kyc_purpose'] as $name) {
        expect(PaperFormLayout::isMultiDropdown($fields[$name]))->toBeTrue("{$name} should be a multi-select")
            ->and(PaperFormLayout::isDropdown($fields[$name]))->toBeFalse();
    }

    foreach (['docs_individual', 'terms_accepted', 'introducer_signed'] as $name) {
        expect(PaperFormLayout::isDropdown($fields[$name]) || PaperFormLayout::isMultiDropdown($fields[$name]))->toBeFalse();
    }
});

test('each box knows when it applies, so the screen can clear an answer that an earlier answer hides', function () {
    $conditions = PaperFormLayout::conditions();

    expect($conditions['a2_name']['when'])->toContain([['account_nature' => 'individual'], ['individual_kind' => 'joint']])
        ->and($conditions['currency']['when'][0])->toBe([['account_currency' => 'fcy']])
        ->and($conditions['pkr_account_types']['when'][0])->toBe([['account_currency' => 'pkr']])
        ->and($conditions['pkr_account_types']['empty'])->toBe([])
        ->and($conditions['introducer_signed']['empty'])->toBeFalse()
        ->and($conditions)->not->toHaveKeys(['branch_code', 'branch_name', 'contact_persons']);

    // A box defined for both natures of account applies when either applies.
    expect($conditions['title_of_account']['when'])->toHaveCount(2)
        ->and($conditions['a1_occupation']['other'])->not->toBeNull();
});

test('the edit screen gives each box its own help button and one help window', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(BajkAccountOpeningSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');
    $branch = Branch::factory()->create();

    $this->actingAs($admin)->post(route('account-openings.store'), ['form_edition' => 'old', 'branch_id' => $branch->id, 'request_date' => now()->toDateString()]);
    $request = AccountOpeningRequest::firstOrFail();

    $response = $this->actingAs($admin)->get(route('account-openings.paper.edit', $request))->assertSuccessful();

    foreach (['branch_code', 'form_date', 'pkr_account_types', 'a1_name', 'a2_name', 'introducer_name'] as $name) {
        $response->assertSee('data-field-help="'.$name.'"', false);
    }

    $response->assertSee('data-field-help-window', false)
        ->assertSee('data-group="applicant-1"', false)
        ->assertSee('data-paper-left', false)
        ->assertSee('data-paper-dropdown', false)
        ->assertSee(PaperFormHelp::SECTIONS['currency_type']);
});

test('the old form has seven steps of neighbouring sections, in the paper order (issue #308)', function () {
    $steps = PaperFormLayout::steps();

    expect(array_column($steps, 'title'))->toBe(['Account Details', 'Customer Details', 'Banking & Services', 'Instructions & Introducer', 'Terms & Signature', 'For Bank Use Only', 'Documents'])
        ->and(array_column($steps, 'numbers'))->toBe(['1–3', '4–8', '9–12', '13–15', '16–17', '18', '19'])
        ->and(array_column($steps, 'number'))->toBe([1, 2, 3, 4, 5, 6, 7]);

    // Every section is in exactly one step, and reading the steps in order gives the sections in the paper's order.
    expect(array_merge(...array_column($steps, 'sections')))->toBe(array_column(PaperFormSchema::sections(), 'key'));
});

test('a section that an Edit link opens belongs to a grouped step, and the screen opens that step at the section (issue #308)', function () {
    expect(PaperFormLayout::stepOf('personal'))->toBe('customer')
        ->and(PaperFormLayout::stepOf('kyc_business'))->toBe('for_bank')
        ->and(PaperFormLayout::stepOf('no_such_section'))->toBeNull();

    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(BajkAccountOpeningSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');
    $branch = Branch::factory()->create();
    $this->actingAs($admin)->post(route('account-openings.store'), ['form_edition' => 'old', 'branch_id' => $branch->id, 'request_date' => now()->toDateString()]);
    $request = AccountOpeningRequest::firstOrFail();

    expect(AccountOpeningEditTarget::forField($request, 'a1_name')['url'])->toEndWith('#personal');

    // Each section keeps its own anchor, heading and number inside the step.
    $this->actingAs($admin)->get(route('account-openings.paper.edit', $request))
        ->assertSuccessful()
        ->assertSee('id="step-personal"', false)
        ->assertSee('5. Personal Information')
        ->assertSee('\\u0022personal\\u0022:\\u0022customer\\u0022', false);
});
