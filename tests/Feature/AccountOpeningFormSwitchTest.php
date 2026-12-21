<?php

use App\Models\AccountOpeningRequest;
use App\Models\AppSetting;
use App\Models\Branch;
use App\Models\CustomerCategory;
use App\Models\IdentificationDocumentType;
use App\Models\User;
use App\Support\AccountOpeningForms;
use Database\Seeders\BajkAccountOpeningSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(BajkAccountOpeningSeeder::class);

    $this->admin = User::factory()->create();
    $this->admin->assignRole('super-admin');
    $this->branch = Branch::factory()->create();
});

function startFormOfEdition(mixed $test, string $edition, ?string $date = null): TestResponse
{
    return $test->actingAs($test->admin)->post(route('account-openings.store'), [
        'form_edition' => $edition,
        'branch_id' => $test->branch->id,
        'request_date' => $date ?? now()->toDateString(),
        ...($edition === 'new' ? [
            'aof_form_type' => AccountOpeningRequest::FORM_INDIVIDUAL,
            'customer_category_id' => CustomerCategory::code('INDIVIDUAL')->firstOrFail()->id,
        ] : []),
    ]);
}

test('both forms are on by default and each can be switched off in .env', function () {
    expect(AccountOpeningForms::isEnabled('new'))->toBeTrue()
        ->and(AccountOpeningForms::isEnabled('old'))->toBeTrue();

    config(['account_opening.forms.old' => false]);

    expect(AccountOpeningForms::isEnabled('old'))->toBeFalse()
        ->and(AccountOpeningForms::enabled())->toBe(['new']);
});

test('the setting saved on the Settings page wins over .env', function () {
    config(['account_opening.forms.old' => false]);

    $this->actingAs($this->admin)->get(route('settings.account-opening-forms.show'))
        ->assertSuccessful()->assertSee('Account opening forms');

    $this->actingAs($this->admin)->put(route('settings.account-opening-forms.update'), ['new' => '0', 'old' => '1'])
        ->assertRedirect(route('settings.account-opening-forms.show'))->assertSessionHas('success');

    expect(AccountOpeningForms::isEnabled('new'))->toBeFalse()
        ->and(AccountOpeningForms::isEnabled('old'))->toBeTrue()
        ->and(AppSetting::value('account_opening.forms.new'))->toBe('0');
});

test('only a user who manages the account opening workflows can change the switch', function () {
    $maker = User::factory()->create(['branch_id' => $this->branch->id]);
    $maker->givePermissionTo('make account openings');

    $this->actingAs($maker)->get(route('settings.account-opening-forms.show'))->assertForbidden();
    $this->actingAs($maker)->put(route('settings.account-opening-forms.update'), ['new' => '0', 'old' => '0'])->assertForbidden();

    expect(AccountOpeningForms::enabled())->toBe(['new', 'old']);
});

test('a switched-off form cannot be started, and its button is hidden', function () {
    AppSetting::put('account_opening.forms.old', false);

    startFormOfEdition($this, 'old')->assertSessionHasErrors('form_edition');
    expect(AccountOpeningRequest::count())->toBe(0);

    $this->actingAs($this->admin)->get(route('account-openings.create', ['edition' => 'old']))
        ->assertRedirect(route('account-openings.create'));

    $this->actingAs($this->admin)->get(route('account-openings.index'))
        ->assertSee('New account opening')->assertDontSee('Old account opening</a>', false);

    startFormOfEdition($this, 'new')->assertSessionHasNoErrors()->assertRedirect();
});

test('when both forms are off no form can be started and the list says why', function () {
    AppSetting::put('account_opening.forms.old', false);
    AppSetting::put('account_opening.forms.new', false);

    $this->actingAs($this->admin)->get(route('account-openings.create'))
        ->assertRedirect(route('account-openings.index'))->assertSessionHas('error');

    $this->actingAs($this->admin)->get(route('account-openings.index'))
        ->assertSee('Starting a new account opening is switched off');
});

test('a request already started on a switched-off form can still be worked on', function () {
    startFormOfEdition($this, 'old')->assertRedirect();
    $request = AccountOpeningRequest::firstOrFail();

    AppSetting::put('account_opening.forms.old', false);

    $this->actingAs($this->admin)->get(route('account-openings.paper.edit', $request))->assertSuccessful();
    $this->actingAs($this->admin)->put(route('account-openings.paper.update', $request), ['data' => ['account_nature' => 'individual']])
        ->assertSessionHasNoErrors();
});

test('a new request cannot be started with a future date', function () {
    startFormOfEdition($this, 'new', now()->bank()->addDay()->toDateString())->assertSessionHasErrors('request_date');
});

test('dates that have already happened cannot be in the future on the new form', function () {
    startFormOfEdition($this, 'new')->assertRedirect();
    $request = AccountOpeningRequest::firstOrFail();
    $tomorrow = now()->bank()->addDay()->toDateString();

    $this->actingAs($this->admin)->put(route('account-openings.steps.update', [$request, 'identification']), [
        'identifications' => [['identification_document_type_id' => IdentificationDocumentType::code('CNIC')->firstOrFail()->id, 'document_number' => '81303-1234567-1', 'issue_date' => $tomorrow, 'expiry_date' => now()->addYears(5)->toDateString()]],
        'addresses' => ['permanent_residential' => ['city' => 'Muzaffarabad']],
        'contacts' => ['mobile' => [1 => ['country_code' => '+92', 'value' => '3008169924']]],
        'cz50_submitted_on' => $tomorrow,
    ])->assertSessionHasErrors(['identifications.0.issue_date', 'cz50_submitted_on'])
        ->assertSessionDoesntHaveErrors('identifications.0.expiry_date');

    $this->actingAs($this->admin)->put(route('account-openings.steps.update', [$request, 'account']), [
        'title_of_account' => 'Ali Raza', 'opening_date' => $tomorrow,
    ])->assertSessionHasErrors('opening_date');

    $this->actingAs($this->admin)->put(route('account-openings.steps.update', [$request, 'cif']), [
        'full_name' => 'Ali Raza', 'date_of_birth' => '1990-05-04',
        'issued_date' => $tomorrow, 'business_commencement_date' => $tomorrow, 'business_incorporation_date' => $tomorrow,
    ])->assertSessionHasErrors(['issued_date', 'business_commencement_date', 'business_incorporation_date']);

    $this->actingAs($this->admin)->put(route('account-openings.steps.update', [$request, 'compliance']), [
        'self_certification_date' => $tomorrow,
    ])->assertSessionHasErrors('self_certification_date');
});
