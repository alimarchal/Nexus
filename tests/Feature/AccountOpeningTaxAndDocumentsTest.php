<?php

use App\Models\AccountOpeningRequest;
use App\Models\AccountPurpose;
use App\Models\Country;
use App\Models\DocumentRequirement;
use App\Models\IncomeSource;
use App\Services\AccountOpeningWorkflow;
use App\Support\AccountOpeningFiles;
use Database\Seeders\BajkAccountOpeningSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Support\AofActors;

beforeEach(function (): void {
    Storage::fake('public');
    Storage::fake('local');
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(BajkAccountOpeningSeeder::class);
    AofActors::create($this);
});

function saveTaxStep(mixed $test, AccountOpeningRequest $request, array $data): TestResponse
{
    return actAs($test, $test->maker)->put(route('account-openings.steps.update', [$request, 'compliance']), $data);
}

function countryId(string $iso2): string
{
    return Country::where('iso2', $iso2)->firstOrFail()->id;
}

/** Replaces the file of the first mandatory document, as step 6 sends it. */
function uploadDocument(mixed $test, AccountOpeningRequest $request, string $name): string
{
    $documentTypeId = DocumentRequirement::where('customer_category_id', $request->customer->customer_category_id)->where('is_mandatory', true)->firstOrFail()->document_type_id;

    actAs($test, $test->maker)->put(route('account-openings.steps.update', [$request, 'cdd']), [
        'income_sources' => [IncomeSource::code('SALARIED')->firstOrFail()->id],
        'account_purposes' => [AccountPurpose::code('SAVING')->firstOrFail()->id],
        'documents' => [$documentTypeId => ['status' => 'received', 'file' => UploadedFile::fake()->createWithContent($name, '%PDF-1.4 '.$name)]],
    ])->assertSessionHasNoErrors();

    return $request->documents()->where('document_type_id', $documentTypeId)->sole()->file_path;
}

// ---------------------------------------------------------------- #337

test('a yes to any US question needs a W-9 or W-8 BEN', function (string $question): void {
    $request = completeAof($this, $this->maker);

    saveTaxStep($this, $request, [$question => 1])->assertSessionHasErrors('form_w9_signed');
    saveTaxStep($this, $request, [$question => 1, 'form_w9_signed' => 1])->assertSessionHasNoErrors();
    saveTaxStep($this, $request, [$question => 1, 'form_w8_ben_signed' => 1])->assertSessionHasNoErrors();
})->with(['q1_is_us_person', 'q2_country_of_birth_us', 'q3_has_us_address_or_phone', 'q4_has_us_mandate_or_links']);

test('the country of birth answer must agree with step 1', function (string $birthCountry, int $answer, bool $agrees): void {
    $request = completeAof($this, $this->maker);
    $request->customer->individual->update(['birth_country_id' => countryId($birthCountry)]);

    $response = saveTaxStep($this, $request, ['q2_country_of_birth_us' => $answer, 'form_w9_signed' => 1]);

    $agrees ? $response->assertSessionHasNoErrors() : $response->assertSessionHasErrors('q2_country_of_birth_us');
})->with([
    'born in the US, answered no' => ['US', 0, false],
    'born in the US, answered yes' => ['US', 1, true],
    'born in Pakistan, answered yes' => ['PK', 1, false],
    'born in Pakistan, answered no' => ['PK', 0, true],
]);

test('each foreign tax country needs a TIN or a reason, with the message on its own row', function (): void {
    $request = completeAof($this, $this->maker);
    $rows = [['country_id' => countryId('GB'), 'tin' => 'UK-1'], ['country_id' => countryId('AE')]];

    saveTaxStep($this, $request, ['is_tax_resident_other_country' => 1, 'tax_residencies' => $rows])
        ->assertSessionHasErrors('tax_residencies.1.tin')->assertSessionDoesntHaveErrors('tax_residencies.0.tin');

    $rows[1]['no_tin_reason'] = 'A';
    saveTaxStep($this, $request, ['is_tax_resident_other_country' => 1, 'tax_residencies' => $rows])->assertSessionHasNoErrors();
});

test('save and exit keeps unfinished tax answers, but the form cannot be submitted', function (): void {
    $request = completeAof($this, $this->maker);
    saveTaxStep($this, $request, [
        'q1_is_us_person' => 1, 'is_tax_resident_other_country' => 1,
        'tax_residencies' => [['country_id' => countryId('GB')]], 'save_and_exit' => 1,
    ])->assertSessionHasNoErrors();
    // Step 1 changed after step 3 was saved.
    $request->customer->individual->update(['birth_country_id' => countryId('US')]);

    actAs($this, $this->maker)->post(route('account-openings.submit', $request))->assertSessionHas('error');

    expect(session('error'))->toContain('Signed Form W-9 or W-8 BEN', 'TIN, or the reason there is none, for United Kingdom', 'U.S. country of birth question is answered No')
        ->and($request->fresh()->status)->toBe('draft');
});

// ---------------------------------------------------------------- #342

test('a replaced document keeps the earlier file, with who uploaded each and when', function (): void {
    $request = completeAof($this, $this->maker);
    $first = uploadDocument($this, $request, 'first-copy.pdf');
    submitAs($this, $this->maker, $request);
    AofActors::act($request, $this->checker, 'return', ['reason' => 'Copy is not clear']);
    $second = uploadDocument($this, $request, 'second-copy.pdf');
    submitAs($this, $this->maker, $request, 'New copy attached');

    expect($second)->not->toBe($first);
    foreach ([$first => 'first-copy.pdf', $second => 'second-copy.pdf'] as $path => $name) {
        $response = actAs($this, $this->checker)->get(AccountOpeningFiles::url($request, $path))->assertOk();
        expect($response->streamedContent())->toBe('%PDF-1.4 '.$name)->and($response->headers->get('Content-Disposition'))->toContain($name);
    }

    actAs($this, $this->checker)->get(route('account-openings.show', $request))
        ->assertSee('Latest')->assertSee('2 earlier files')->assertSee('first-copy.pdf')->assertSee('Uploaded by Branch Maker on '.now()->bank()->format('d-m-Y'));
});

test('an earlier file does not open for someone who cannot see the form', function (): void {
    $request = completeAof($this, $this->maker);
    $first = uploadDocument($this, $request, 'first-copy.pdf');
    uploadDocument($this, $request, 'second-copy.pdf');
    $url = AccountOpeningFiles::url($request, $first);

    // A draft is private to the inputter's side: the checker cannot see it yet.
    actAs($this, $this->checker)->get($url)->assertNotFound();
});

test('files already on record become the first version when the table is added', function (): void {
    $request = completeAof($this, $this->maker);
    $path = uploadDocument($this, $request, 'old-copy.pdf');
    $migration = require database_path('migrations/2026_12_22_000001_create_customer_document_versions_table.php');
    Schema::drop('customer_document_versions');

    $migration->up();

    expect(DB::table('customer_document_versions')->where('file_path', $path)->sole()->uploaded_at)->toBeNull();
    actAs($this, $this->maker)->get(route('account-openings.show', $request))->assertOk()->assertDontSee('data-earlier-files', false);
});

// ---------------------------------------------------------------- #344

test('the declined tab shows the reason, the stage, who and when; other tabs do not', function (): void {
    $request = completeAof($this, $this->maker);
    app(AccountOpeningWorkflow::class)->submit($request, $this->maker);
    $reason = str_repeat('The customer could not show the original CNIC. ', 4).'Final words';
    AofActors::act($request, $this->checker, 'decline', ['reason' => $reason]);

    $declined = actAs($this, $this->checker)->get(route('account-openings.index', ['filter' => ['where' => 'declined']]))->assertOk();
    $declined->assertSee('Why and by whom')
        ->assertSee(Str::limit($reason, 80))->assertSee('Final words')
        ->assertSee($request->fresh()->declinedLine());
    expect($request->fresh()->declinedLine())->toBe('Branch Manager · Branch checker · '.$request->fresh()->lastDeclineEvent->created_at->bank()->format('d-m-Y H:i'));

    actAs($this, $this->checker)->get(route('account-openings.index'))->assertOk()->assertDontSee('Why and by whom');
});
