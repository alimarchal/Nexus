<?php

use App\Models\AccountOpeningRequest;
use App\Models\Branch;
use App\Models\CustomerCategory;
use App\Models\Gender;
use App\Models\User;
use App\Support\AccountOpeningFiles;
use Database\Seeders\BajkAccountOpeningSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    Storage::fake('public');
    Storage::fake('local');
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(BajkAccountOpeningSeeder::class);

    $this->branch = Branch::factory()->create(['code' => '0001']);
    $this->admin = User::where('email', 'superadmin@example.com')->firstOrFail();

    $this->actingAs($this->admin)->post(route('account-openings.store'), [
        'branch_id' => $this->branch->id,
        'aof_form_type' => AccountOpeningRequest::FORM_INDIVIDUAL,
        'customer_category_id' => CustomerCategory::code('INDIVIDUAL')->firstOrFail()->id,
        'request_date' => now()->toDateString(),
        'economic_sector_code' => '1234',
    ])->assertSessionHasNoErrors();

    $this->aof = AccountOpeningRequest::latest('id')->firstOrFail();
});

function photoCif(mixed $test, array $data): TestResponse
{
    return $test->actingAs($test->admin)->put(route('account-openings.steps.update', [$test->aof, 'cif']), [
        'full_name' => 'Ali Raza',
        'date_of_birth' => '1990-05-04',
        'gender_id' => Gender::code('MALE')->firstOrFail()->id,
        'has_availed_mnp' => 1,
        'mnp_new_provider' => 'Jazz',
        ...$data,
    ]);
}

test('the passport photograph and witness signature upload from the CIF step', function () {
    photoCif($this, [
        'photograph' => UploadedFile::fake()->image('passport.jpg', 600, 800),
        'requires_witness' => 1,
        'witness_name' => 'Witness One',
        'witness_signature' => UploadedFile::fake()->image('signature.png', 400, 150),
    ])->assertSessionHasNoErrors();

    $individual = $this->aof->customer->individual->fresh();

    expect($individual->has_availed_mnp)->toBeTrue()
        ->and($individual->mnp_new_provider)->toBe('Jazz')
        ->and($individual->requires_witness)->toBeTrue();
    Storage::disk('local')->assertExists([$individual->photograph_path, $individual->witness_signature_path]);
});

test('saving the CIF step again without a new file keeps the stored photograph', function () {
    photoCif($this, ['photograph' => UploadedFile::fake()->image('passport.jpg')])->assertSessionHasNoErrors();
    $stored = $this->aof->customer->individual->fresh()->photograph_path;

    photoCif($this, ['mnp_new_provider' => 'Zong'])->assertSessionHasNoErrors();

    expect($this->aof->customer->individual->fresh()->photograph_path)->toBe($stored);
});

test('the CIF step shows a preview of the stored photograph and uses the resizing image picker', function () {
    photoCif($this, ['photograph' => UploadedFile::fake()->image('passport.jpg')])->assertSessionHasNoErrors();
    $url = e(AccountOpeningFiles::url($this->aof, $this->aof->customer->individual->fresh()->photograph_path));

    $this->actingAs($this->admin)->get(route('account-openings.steps.edit', [$this->aof, 'cif']))
        ->assertSuccessful()
        ->assertSee('src="'.$url.'"', false)
        ->assertSee('name="photograph"', false)
        ->assertSee('name="witness_signature"', false)
        ->assertSee('Large photos are resized automatically.');
});

test('a rejected photograph explains what to choose instead', function (UploadedFile $file, string $message) {
    photoCif($this, ['photograph' => $file])->assertSessionHasErrors(['photograph' => $message]);
})->with([
    'too large' => [fn () => UploadedFile::fake()->image('passport.jpg')->size(3000), 'The photograph must be under 2 MB.'],
    'unsupported format' => [fn () => UploadedFile::fake()->create('passport.gif', 10, 'image/gif'), 'The photograph must be a JPG or PNG image.'],
]);
