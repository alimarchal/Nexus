<?php

use App\Models\AccountOpeningRequest;
use App\Models\Branch;
use App\Models\CustomerCategory;
use App\Models\DocumentType;
use App\Models\User;
use Database\Seeders\BajkAccountOpeningSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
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

    Storage::fake('public');

    Storage::fake('local');

    $this->actingAs($this->admin)->post(route('account-openings.store'), [
        'branch_id' => Branch::factory()->create()->id,
        'aof_form_type' => AccountOpeningRequest::FORM_INDIVIDUAL,
        'customer_category_id' => CustomerCategory::code('INDIVIDUAL')->firstOrFail()->id,
        'request_date' => now()->toDateString(),
    ])->assertSessionHasNoErrors();

    $this->request = AccountOpeningRequest::latest('id')->firstOrFail();
});

test('the print embeds the uploaded photograph and document pictures', function () {
    $photographPath = UploadedFile::fake()->image('photo.jpg')->store('account-openings/identity', 'public');
    $documentPath = UploadedFile::fake()->image('cnic.png')->store('account-openings/documents', 'public');

    $this->request->customer->individual()->updateOrCreate([], ['full_name' => 'Test Customer', 'photograph_path' => $photographPath]);
    $this->request->documents()->create([
        'customer_id' => $this->request->customer_id,
        'document_type_id' => DocumentType::firstOrFail()->id,
        'file_path' => $documentPath,
        'file_name' => 'cnic.png',
    ]);

    $html = $this->get(route('account-openings.print', $this->request))->assertSuccessful()->getContent();

    expect($html)
        ->toContain('src="data:image/jpeg;base64,'.base64_encode(Storage::disk('public')->get($photographPath)).'"')
        ->toContain('src="data:image/png;base64,'.base64_encode(Storage::disk('public')->get($documentPath)).'"');
});

test('the print leaves out uploads that are missing or are not pictures', function () {
    $pdfPath = UploadedFile::fake()->create('cnic.pdf', 10, 'application/pdf')->store('account-openings/documents', 'public');

    $this->request->customer->individual()->updateOrCreate([], ['full_name' => 'Test Customer', 'photograph_path' => 'account-openings/identity/gone.jpg']);
    $this->request->documents()->create([
        'customer_id' => $this->request->customer_id,
        'document_type_id' => DocumentType::firstOrFail()->id,
        'file_path' => $pdfPath,
        'file_name' => 'cnic.pdf',
    ]);

    $this->get(route('account-openings.print', $this->request))
        ->assertSuccessful()
        ->assertDontSee('data:', false);
});
