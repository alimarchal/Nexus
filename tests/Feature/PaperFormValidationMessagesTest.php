<?php

use App\Models\AccountOpeningRequest;
use App\Models\Branch;
use App\Models\User;
use Database\Seeders\BajkAccountOpeningSeeder;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    foreach (['view account openings', 'create account openings', 'edit account openings'] as $permission) {
        Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
    }

    Role::firstOrCreate(['name' => 'super-admin'])->givePermissionTo(Permission::all());
    $this->seed(BajkAccountOpeningSeeder::class);

    $this->admin = User::factory()->create();
    $this->admin->assignRole('super-admin');

    $this->actingAs($this->admin)->post(route('account-openings.store'), [
        'form_edition' => 'old',
        'branch_id' => Branch::factory()->create()->id,
        'request_date' => now()->toDateString(),
    ])->assertSessionHasNoErrors();

    $this->paperRequest = AccountOpeningRequest::latest('id')->firstOrFail();
});

/**
 * @param  array<string, mixed>  $data
 */
function savePaperForm(mixed $test, array $data): TestResponse
{
    return $test->actingAs($test->admin)
        ->from(route('account-openings.paper.edit', $test->paperRequest))
        ->put(route('account-openings.paper.update', $test->paperRequest), ['data' => $data]);
}

test('validation messages name each field by its label, never by a raw key', function () {
    savePaperForm($this, [
        'account_nature' => 'individual', 'individual_kind' => 'single',
        'introducer_known_years' => 150,
        'kyc_source_of_funds' => ['salary', 'bitcoin'],
        'recommendation' => [['employee_no' => str_repeat('9', 31)]],
    ])->assertSessionHasErrors([
        'data.introducer_known_years' => 'The How long has the introducer known the applicant: Years field must not be greater than 99.',
        'data.kyc_source_of_funds.1' => 'Source of Funds: the selected option is not valid.',
        'data.recommendation.0.employee_no' => 'The Sales Staff/Relationship Manager (1) and (2): Employee No. field must not be greater than 30 characters.',
    ]);

    expect(implode(' ', session('errors')->all()))->not->toContain('data.');
});

test('a source of funds or transaction mode ticked under the other nature of account is dropped, not rejected', function () {
    savePaperForm($this, [
        'account_nature' => 'business', 'business_kind' => 'sole_proprietorship',
        'kyc_source_of_funds' => ['export_proceeds', 'salary'],
        'kyc_transaction_mode' => ['cash', 'clearing'],
    ])->assertSessionHasNoErrors();

    expect($this->paperRequest->fresh()->paperForm->data)
        ->kyc_source_of_funds->toBe(['export_proceeds'])
        ->kyc_transaction_mode->toBe(['cash', 'clearing']);
});

test('each failed field shows its message under it and the top box only summarises', function () {
    savePaperForm($this, ['account_nature' => 'individual', 'individual_kind' => 'single', 'email' => 'not-an-email', 'kyc_source_of_funds' => ['bitcoin']]);

    $this->get(route('account-openings.paper.edit', $this->paperRequest))
        ->assertOk()
        ->assertDontSee('Whoops! Something went wrong.')
        ->assertSee('Please correct the highlighted fields (2).')
        ->assertSeeInOrder(['data-field="email"', 'data-invalid', 'The E-mail (mandatory for Internet Banking) field must be a valid email address.'], false)
        ->assertSeeInOrder(['data-field="kyc_source_of_funds"', 'data-invalid', 'Source of Funds: the selected option is not valid.'], false);
});
