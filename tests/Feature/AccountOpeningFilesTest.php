<?php

use App\Models\AccountOpeningRequest;
use App\Models\Branch;
use App\Models\DocumentType;
use App\Models\User;
use App\Support\AccountOpeningFiles;
use Database\Seeders\BajkAccountOpeningSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\AofActors;

/*
 * Issue #289: customer files (photograph, witness signature, specimen signature, thumb, stamp, due diligence
 * documents) are kept on a private disk and served only through a route behind login that checks the form is visible.
 */
beforeEach(function (): void {
    Storage::fake('public');
    Storage::fake('local');
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(BajkAccountOpeningSeeder::class);
    AofActors::create($this);
    $this->request = completeAof($this, $this->maker);
    $this->specimen = $this->request->account->holders()->first()->specimenSignatures()->first();
});

function attachDocument(AccountOpeningRequest $request, string $path): void
{
    $request->documents()->create([
        'customer_id' => $request->customer_id, 'document_type_id' => DocumentType::query()->firstOrFail()->id,
        'file_path' => $path, 'file_name' => 'cnic.pdf',
    ]);
}

test('new uploads are stored on the private disk, not the public one', function (): void {
    expect(AccountOpeningFiles::disk())->toBe('local');
    Storage::disk('local')->assertExists([$this->specimen->signature_image_path, $this->specimen->thumb_left_image_path]);
    Storage::disk('public')->assertMissing($this->specimen->signature_image_path);
});

test('a user who can see the form opens its files through the protected route', function (): void {
    submitAs($this, $this->maker, $this->request); // the checker sees the form once it is submitted (#322)
    $url = AccountOpeningFiles::url($this->request, $this->specimen->signature_image_path);

    expect($url)->toStartWith(route('account-openings.files.show', $this->request))->not->toContain('/storage/');
    actAs($this, $this->checker)->get($url)->assertOk()->assertHeader('content-type', 'image/png');
});

test('every View link on the form page and the steps uses the protected route', function (): void {
    attachDocument($this->request, UploadedFile::fake()->create('cnic.pdf', 5, 'application/pdf')->store('account-openings/'.$this->request->id.'/documents', 'local'));

    actAs($this, $this->maker)->get(route('account-openings.show', $this->request))->assertOk()
        ->assertSee(route('account-openings.files.show', $this->request), false)->assertDontSee('/storage/account-openings', false);
    actAs($this, $this->maker)->get(route('account-openings.steps.edit', [$this->request, 'holders']))->assertOk()
        ->assertSee(route('account-openings.files.show', $this->request), false)->assertDontSee('/storage/account-openings', false);
    actAs($this, $this->maker)->get(route('account-openings.steps.edit', [$this->request, 'cdd']))->assertOk()
        ->assertSee(route('account-openings.files.show', $this->request), false)->assertDontSee('/storage/account-openings', false);
});

test('a logged-out visitor gets the login page, not the file', function (): void {
    auth()->guard('web')->logout();
    $this->flushSession();
    $this->app['auth']->forgetGuards();

    $this->get(AccountOpeningFiles::url($this->request, $this->specimen->signature_image_path))->assertRedirect(route('login'));
});

test('a user from another branch gets 404', function (): void {
    $other = User::factory()->create(['branch_id' => Branch::factory()->create(['region_id' => $this->region->id])->id]);
    $other->assignRole(['branch', 'aof-branch-checker']);

    actAs($this, $other)->get(AccountOpeningFiles::url($this->request, $this->specimen->signature_image_path))->assertNotFound();
});

test('a path that is not one of this form\'s files gets 404', function (): void {
    Storage::disk('local')->put('secret/other.txt', 'nope');

    actAs($this, $this->maker)->get(route('account-openings.files.show', [$this->request, 'path' => 'secret/other.txt']))->assertNotFound();
    actAs($this, $this->maker)->get(route('account-openings.files.show', [$this->request, 'path' => '../.env']))->assertNotFound();
});

test('files uploaded before the change are still served from the public disk, and the move command moves them', function (): void {
    $legacy = UploadedFile::fake()->create('old.pdf', 5, 'application/pdf')->store('account-openings/'.$this->request->id.'/documents', 'public');
    attachDocument($this->request, $legacy);

    actAs($this, $this->maker)->get(AccountOpeningFiles::url($this->request, $legacy))->assertOk();

    $this->artisan('aof:move-files-to-private')->assertSuccessful();

    Storage::disk('public')->assertMissing($legacy);
    Storage::disk('local')->assertExists($legacy);
    actAs($this, $this->maker)->get(AccountOpeningFiles::url($this->request, $legacy))->assertOk();
});
