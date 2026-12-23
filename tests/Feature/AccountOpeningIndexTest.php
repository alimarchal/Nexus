<?php

use App\Models\AccountOpeningRequest;
use App\Models\Branch;
use App\Models\CustomerCategory;
use App\Models\IdentificationDocumentType;
use App\Models\User;
use Database\Seeders\BajkAccountOpeningSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    foreach (['view account openings', 'create account openings', 'edit account openings', 'delete account openings', 'approve account openings'] as $permission) {
        Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
    }

    Role::firstOrCreate(['name' => 'super-admin'])->givePermissionTo(Permission::all());
    Role::firstOrCreate(['name' => 'branch'])->givePermissionTo(['view account openings', 'create account openings', 'edit account openings']);

    $this->seed(BajkAccountOpeningSeeder::class);

    $this->admin = User::factory()->create();
    $this->admin->assignRole('super-admin');
    $this->branchA = Branch::factory()->create();
    $this->branchB = Branch::factory()->create();
});

/**
 * Start an AOF through the real endpoint and optionally force its status.
 */
function makeAof(mixed $test, Branch $branch, string $status = 'draft', string $category = 'INDIVIDUAL'): AccountOpeningRequest
{
    $response = $test->actingAs($test->admin)->post(route('account-openings.store'), [
        'branch_id' => $branch->id,
        'aof_form_type' => AccountOpeningRequest::FORM_INDIVIDUAL,
        'customer_category_id' => CustomerCategory::code($category)->firstOrFail()->id,
        'request_date' => now()->toDateString(),
    ])->assertRedirect();

    preg_match('/account-openings\/([0-9a-f-]{36})\//', $response->headers->get('Location'), $matches);
    $request = AccountOpeningRequest::findOrFail($matches[1]);
    $request->update(['status' => $status]);

    return $request;
}

test('the tabs say where each request is, and a new request starts with the inputter', function () {
    makeAof($this, $this->branchA);
    makeAof($this, $this->branchA);

    $response = $this->actingAs($this->admin)->get(route('account-openings.index'))->assertSuccessful();

    expect($response->viewData('stats')['total'])->toBe(2)
        ->and($response->viewData('stats')['by_place'])->toBe(['inputter' => 2, 'checker' => 0, 'desk' => 0, 'compliance' => 0, 'manager' => 0, 'core_banking' => 0, 'completed' => 0, 'declined' => 0]);

    $response->assertSee('With inputter')->assertSee('With branch checker')->assertSee('With Operations Manager')
        ->assertDontSee('data-place="compliance"', false)->assertDontSee('data-place="core_banking"', false);
});

test('a status link from elsewhere still filters the list and shows as a removable chip', function () {
    $draft = makeAof($this, $this->branchA, 'draft');
    $approved = makeAof($this, $this->branchA, 'approved');

    $this->actingAs($this->admin)->get(route('account-openings.index', ['filter' => ['status' => 'approved']]))->assertSuccessful()
        ->assertSee($approved->request_number)->assertDontSee($draft->request_number)
        ->assertSee('Remove filter Status', false)
        ->assertSee('<input type="hidden" name="filter[status]" value="approved">', false);
});

test('one search box finds a request by number, CIF or customer name', function () {
    $first = makeAof($this, $this->branchA);
    $second = makeAof($this, $this->branchB);
    $first->customer->individual()->create(['full_name' => 'Zainab Fatima', 'date_of_birth' => '1990-01-01']);

    $byNumber = $this->actingAs($this->admin)->get(route('account-openings.index', ['filter' => ['search' => $second->request_number]]));
    $byNumber->assertSee($second->request_number)->assertDontSee($first->request_number);

    $byCif = $this->actingAs($this->admin)->get(route('account-openings.index', ['filter' => ['search' => $first->customer->cif_number]]));
    $byCif->assertSee($first->request_number)->assertDontSee($second->request_number);

    $byName = $this->actingAs($this->admin)->get(route('account-openings.index', ['filter' => ['search' => 'Zainab']]));
    $byName->assertSee($first->request_number)->assertDontSee($second->request_number);
});

test('active filters appear as removable chips', function () {
    makeAof($this, $this->branchA);

    $this->actingAs($this->admin)
        ->get(route('account-openings.index', ['filter' => ['search' => 'abc', 'aof_form_type' => 'entity']]))
        ->assertSee('Filtered by')
        ->assertSee('Remove filter Search', false)
        ->assertSee('Remove filter Form', false)
        ->assertSee('Clear all')
        ->assertSee('No requests match these filters');
});

test('the request date control names the preset whose dates are in use, and calls any other range custom', function (array $dates, string $preset) {
    $this->travelTo(now()->setDate(2026, 12, 16)->setTime(9, 0));

    $page = $this->actingAs($this->admin)
        ->get(route('account-openings.index', ['filter' => $dates]))
        ->assertOk()
        ->getContent();

    expect($page)->toMatch('/<option value="'.$preset.'"\s+selected/');
})->with([
    'this month' => [['request_date_from' => '2026-12-01', 'request_date_to' => '2026-12-16'], 'month'],
    'today' => [['request_date_from' => '2026-12-16', 'request_date_to' => '2026-12-16'], 'today'],
    'another range' => [['request_date_from' => '2026-11-03', 'request_date_to' => '2026-11-20'], 'custom'],
]);

test('the filter panel stays closed for a search alone and opens while one of its filters is in use', function () {
    $this->actingAs($this->admin)->get(route('account-openings.index', ['filter' => ['search' => 'abc']]))
        ->assertSee('aria-controls="list-filters" aria-expanded="false"', false);

    $this->actingAs($this->admin)->get(route('account-openings.index', ['filter' => ['tat' => 'overdue']]))
        ->assertSee('aria-controls="list-filters" aria-expanded="true"', false)
        ->assertSee('name="filter[tat]" value="overdue" checked', false);
});

test('the resubmitted filter chip says resubmitted, not returned', function () {
    $this->actingAs($this->admin)->get(route('account-openings.index', ['filter' => ['returned' => 'resubmitted']]))
        ->assertSee('Resubmitted, back with an approver')
        ->assertDontSee('Returned at least once');
});

test('rows per page and sorting are applied', function () {
    foreach (range(1, 12) as $i) {
        makeAof($this, $this->branchA);
    }

    $response = $this->actingAs($this->admin)->get(route('account-openings.index', ['per_page' => 10, 'sort' => 'request_number']))->assertSuccessful();

    expect($response->viewData('accountOpeningRequests')->perPage())->toBe(10)
        ->and($response->viewData('accountOpeningRequests')->total())->toBe(12)
        ->and($response->viewData('accountOpeningRequests')->first()->request_number)
        ->toBe(AccountOpeningRequest::orderBy('request_number')->first()->request_number);

    $fallback = $this->actingAs($this->admin)->get(route('account-openings.index', ['per_page' => 7]));
    expect($fallback->viewData('perPage'))->toBe(25);
});

test('a branch user sees only their own branch and the counts follow', function () {
    $mine = makeAof($this, $this->branchA, 'submitted');
    $theirs = makeAof($this, $this->branchB, 'submitted');

    $user = User::factory()->create(['branch_id' => $this->branchA->id]);
    $user->assignRole('branch');

    // The "request started" flash from creating the rows would otherwise be echoed on this page.
    $this->flushSession();

    $response = $this->actingAs($user)->get(route('account-openings.index'))->assertSuccessful();

    $response->assertSee($mine->request_number)->assertDontSee($theirs->request_number);
    expect($response->viewData('stats')['total'])->toBe(1);
});

test('row actions follow the permissions and the empty state offers a first request', function () {
    $maker = User::factory()->create(['branch_id' => $this->branchA->id]);
    $maker->assignRole(['branch', 'aof-branch-maker']);
    $reader = User::factory()->create(['branch_id' => $this->branchA->id]);
    $reader->assignRole('branch');

    actAs($this, $maker)->get(route('account-openings.index'))
        ->assertSuccessful()
        ->assertSee('No account opening requests yet')
        ->assertSee('New account opening');
    actAs($this, $reader)->get(route('account-openings.index'))->assertDontSee('New account opening');

    $request = makeAof($this, $this->branchA);
    $request->update(['created_by' => $maker->id]);
    $submitted = makeAof($this, $this->branchA, 'submitted');

    actAs($this, $reader)->get(route('account-openings.index'))
        ->assertSee(route('account-openings.print', $submitted), false)
        ->assertDontSee('Delete '.$submitted->request_number)
        ->assertDontSee($request->request_number); // someone else's unsubmitted draft (#322)

    actAs($this, $maker)->get(route('account-openings.index'))
        ->assertSee(route('account-openings.steps.edit', [$request, 'next']), false)
        ->assertSee('Delete '.$request->request_number)
        ->assertDontSee('Delete '.$submitted->request_number);
});

test('the create screen follows the users form pattern and keeps every field name', function () {
    $html = $this->actingAs($this->admin)
        ->get(route('account-openings.create'))
        ->assertSuccessful()
        ->assertSee('1. Account opening form')
        ->assertSee('2. Customer category')
        ->assertSee('Summary')
        ->assertSee('Start form')
        ->assertSee('Back to list')
        ->getContent();

    foreach (['aof_form_type', 'request_date', 'branch_id', 'economic_sector_code', 'customer_category_id', 'customer_category_other', 'category_code_description'] as $field) {
        expect($html)->toContain('name="'.$field.'"');
    }
});

test('the create screen redisplays the errors and the typed values after a failed start', function () {
    $this->actingAs($this->admin)
        ->from(route('account-openings.create'))
        ->followingRedirects()
        ->post(route('account-openings.store'), [
            'aof_form_type' => AccountOpeningRequest::FORM_ENTITY,
            'request_date' => now()->toDateString(),
            'customer_category_other' => 'Typed before failing',
        ])
        ->assertSee('Please fix the following before continuing:')
        ->assertSee('Typed before failing')
        ->assertSee('Please enter the Economic Sector Code for a Government / organisation account.');
});

test('a started form continues into the wizard from the redesigned screen', function () {
    $this->actingAs($this->admin)->post(route('account-openings.store'), [
        'branch_id' => $this->branchA->id,
        'aof_form_type' => AccountOpeningRequest::FORM_ENTITY,
        'customer_category_id' => CustomerCategory::code('GOVT_INSTITUTION')->firstOrFail()->id,
        'request_date' => now()->toDateString(),
        'economic_sector_code' => '8411',
    ])->assertRedirect();

    $request = AccountOpeningRequest::firstOrFail();

    expect($request->customer->economic_sector_code)->toBe('8411')
        ->and($request->aof_form_type)->toBe(AccountOpeningRequest::FORM_ENTITY);
});

test('a business account row on the list shows the CNIC of its proprietor, a new request from the customer and an old one from its paper form', function () {
    $this->actingAs($this->admin)->post(route('account-openings.store'), [
        'branch_id' => $this->branchA->id,
        'aof_form_type' => AccountOpeningRequest::FORM_ENTITY,
        'customer_category_id' => CustomerCategory::code('GOVT_INSTITUTION')->firstOrFail()->id,
        'request_date' => now()->toDateString(),
        'economic_sector_code' => '8411',
    ])->assertRedirect();

    $new = AccountOpeningRequest::latest('id')->firstOrFail();
    $new->customer->identifications()->create([
        'identification_document_type_id' => IdentificationDocumentType::query()->where('code', 'CNIC')->value('id'),
        'document_number' => '35202-1234567-1',
        'is_primary' => true,
    ]);

    $this->actingAs($this->admin)->post(route('account-openings.store'), [
        'form_edition' => 'old',
        'branch_id' => $this->branchA->id,
        'request_date' => now()->toDateString(),
    ])->assertRedirect();

    $old = AccountOpeningRequest::latest('id')->firstOrFail();
    $old->update(['aof_form_type' => AccountOpeningRequest::FORM_ENTITY]);
    $old->paperForm->update(['data' => ['account_nature' => 'business', 'business_kind' => 'sole_proprietorship', 'business_cnic' => '42101-7654321-9']]);

    $this->actingAs($this->admin)->get(route('account-openings.index'))
        ->assertSuccessful()
        ->assertSee('CNIC 35202-1234567-1')
        ->assertSee('CNIC 42101-7654321-9');
});

test('an individual account row does not get a CNIC line on the list', function () {
    $request = makeAof($this, $this->branchA);
    $request->customer->identifications()->create([
        'identification_document_type_id' => IdentificationDocumentType::query()->where('code', 'CNIC')->value('id'),
        'document_number' => '35202-1111111-1',
        'is_primary' => true,
    ]);

    $this->actingAs($this->admin)->get(route('account-openings.index'))->assertSuccessful()->assertDontSee('CNIC 35202-1111111-1');
});

test('each open request on the list says which stage it waits at and for how long', function () {
    $request = makeAof($this, $this->branchA);
    $stage = $request->workflowInstance()->firstOrFail()->stage->name;

    $this->travel(2)->days();

    $this->actingAs($this->admin)->get(route('account-openings.index'))
        ->assertSuccessful()
        ->assertSee('data-waiting', false)
        ->assertSee($stage.' · waiting 2d');
});

test('sorting by date flips the order even when the requests share a date', function () {
    $older = makeAof($this, $this->branchA);
    $newer = makeAof($this, $this->branchA);
    $older->forceFill(['created_at' => now()->subHour()])->saveQuietly();

    $this->actingAs($this->admin)->get(route('account-openings.index', ['sort' => '-request_date']))
        ->assertSeeInOrder([$newer->request_number, $older->request_number]);

    $this->actingAs($this->admin)->get(route('account-openings.index', ['sort' => 'request_date']))
        ->assertSeeInOrder([$older->request_number, $newer->request_number]);
});

test('the list sorts by customer name, with requests that have no name yet last', function () {
    $zainab = makeAof($this, $this->branchA);
    $ahmed = makeAof($this, $this->branchA);
    $unnamed = makeAof($this, $this->branchA);
    $zainab->customer->individual()->create(['full_name' => 'Zainab Fatima', 'date_of_birth' => '1990-01-01']);
    $ahmed->customer->individual()->create(['full_name' => 'Ahmed Khan', 'date_of_birth' => '1990-01-01']);

    $this->actingAs($this->admin)->get(route('account-openings.index', ['sort' => 'customer']))
        ->assertSeeInOrder([$ahmed->request_number, $zainab->request_number, $unnamed->request_number]);

    $this->actingAs($this->admin)->get(route('account-openings.index', ['sort' => '-customer']))
        ->assertSeeInOrder([$zainab->request_number, $ahmed->request_number, $unnamed->request_number]);
});

test('the list sorts by due date, running requests first and the rest after', function () {
    $dueLater = makeAof($this, $this->branchA, 'submitted');
    $dueSoon = makeAof($this, $this->branchA, 'under_review');
    $draft = makeAof($this, $this->branchA);
    $dueLater->forceFill(['due_on' => now()->addDays(5)])->saveQuietly();
    $dueSoon->forceFill(['due_on' => now()->addDay()])->saveQuietly();
    $draft->forceFill(['due_on' => now()->subDays(3)])->saveQuietly();

    $this->actingAs($this->admin)->get(route('account-openings.index', ['sort' => 'due_on']))
        ->assertSeeInOrder([$dueSoon->request_number, $dueLater->request_number, $draft->request_number]);

    $this->actingAs($this->admin)->get(route('account-openings.index', ['sort' => '-due_on']))
        ->assertSeeInOrder([$dueLater->request_number, $dueSoon->request_number, $draft->request_number]);
});

test('the list sorts by account type, with requests that have no account yet last', function () {
    $lookup = fn (string $table, array $row) => tap((string) Str::uuid(), fn ($id) => DB::table($table)->insert(['id' => $id, 'created_at' => now(), 'updated_at' => now()] + $row));
    $productId = $lookup('account_products', ['code' => 'TST-SAV', 'name' => 'Test saving', 'product_class' => 'saving', 'currency_type' => 'local', 'available_for' => 'both']);
    $currencyId = $lookup('currencies', ['code' => 'ZZZ', 'name' => 'Test currency']);
    $instructionId = $lookup('operating_instructions', ['code' => 'TST-SINGLY', 'name' => 'Singly']);
    $openAccount = fn (string $class, string $number) => $lookup('accounts', [
        'account_number' => $number, 'title_of_account' => 'Test holder', 'branch_id' => $this->branchA->id, 'opening_date' => now()->toDateString(),
        'account_product_id' => $productId, 'currency_id' => $currencyId, 'operating_instruction_id' => $instructionId,
        'account_class' => $class, 'status' => 'active',
    ]);

    $saving = makeAof($this, $this->branchA);
    $current = makeAof($this, $this->branchA);
    $noAccount = makeAof($this, $this->branchA);
    $saving->forceFill(['account_id' => $openAccount('saving', 'TEST-1')])->saveQuietly();
    $current->forceFill(['account_id' => $openAccount('current', 'TEST-2')])->saveQuietly();
    $noAccount->forceFill(['account_id' => null])->saveQuietly();

    $this->actingAs($this->admin)->get(route('account-openings.index', ['sort' => 'account_class']))
        ->assertSeeInOrder([$current->request_number, $saving->request_number, $noAccount->request_number])
        ->assertSee('TST-SAV · Saving');

    $this->actingAs($this->admin)->get(route('account-openings.index', ['sort' => '-account_class']))
        ->assertSeeInOrder([$saving->request_number, $current->request_number, $noAccount->request_number]);
});
