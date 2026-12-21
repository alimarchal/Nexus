<?php

use App\Models\AccountOpeningRequest;
use App\Models\Aksic;
use App\Models\Branch;
use App\Models\District;
use App\Models\FileCategory;
use App\Models\FileManagementSystem;
use App\Models\FileManagementTransfer;
use App\Models\Region;
use App\Models\User;
use App\Services\DashboardService;
use App\Support\OfficeAccess;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/*
 * Home dashboard: AKSIC, file management and account opening figures are
 * limited to the user's own office; "view all aksic cases" opens every
 * branch's AKSIC figures; each section also needs its dashboard permission.
 */
beforeEach(function (): void {
    // A real (serializing) store, as in production: cached figures must be plain data.
    config(['cache.default' => 'file']);
    Cache::flush();
    $sections = ['view aksic dashboard', 'view file management dashboard', 'view account opening dashboard'];
    foreach (['view dashboard', 'view aksics', OfficeAccess::VIEW_ALL_PERMISSION, 'view file management systems', 'create file management systems', 'view account openings', ...$sections] as $p) {
        Permission::firstOrCreate(['name' => $p]);
    }
    Role::firstOrCreate(['name' => 'branch'])->givePermissionTo(['view dashboard', 'view aksics', 'view file management systems', 'view account openings', ...$sections]);
    Role::firstOrCreate(['name' => 'head-office'])->givePermissionTo(['view dashboard', 'view aksics', OfficeAccess::VIEW_ALL_PERMISSION, 'view account openings', 'view aksic dashboard', 'view account opening dashboard']);

    $region = Region::create(['name' => 'Region A']);
    $district = District::factory()->create(['name' => 'Bagh']);
    $this->own = Branch::factory()->create(['region_id' => $region->id, 'district_id' => $district->id]);
    $this->other = Branch::factory()->create(['region_id' => $region->id, 'district_id' => $district->id]);

    Aksic::factory()->count(3)->create(['branch_id' => $this->own->id, 'district_id' => $district->id, 'status' => 'Pending', 'quota' => 'Female']);
    Aksic::factory()->count(5)->create(['branch_id' => $this->other->id, 'district_id' => $district->id, 'status' => 'Pending', 'quota' => 'Male']);

    $category = FileCategory::factory()->create();
    FileManagementSystem::factory()->count(2)->create(['fileable_type' => 'branch', 'fileable_id' => $this->own->id, 'file_category_id' => $category->id]);
    $otherFile = FileManagementSystem::factory()->create(['fileable_type' => 'branch', 'fileable_id' => $this->other->id, 'file_category_id' => $category->id]);
    FileManagementTransfer::query()->create([
        'file_management_system_id' => $otherFile->id,
        'source_fileable_type' => 'branch', 'source_fileable_id' => $this->other->id,
        'destination_fileable_type' => 'branch', 'destination_fileable_id' => $this->own->id,
        'requested_by' => ($requester = User::factory()->create())->id, 'recipient_id' => $requester->id, 'reason' => 'Audit', 'status' => 'pending',
    ]);

    $n = 0;
    foreach ([[$this->own, 'submitted'], [$this->own, 'approved'], [$this->own, 'draft'], [$this->other, 'submitted'], [$this->other, 'rejected']] as [$branch, $status]) {
        AccountOpeningRequest::query()->create([
            'request_number' => 'AOF-TEST-'.++$n, 'aof_form_type' => AccountOpeningRequest::FORM_INDIVIDUAL,
            'branch_id' => $branch->id, 'request_date' => now()->toDateString(), 'status' => $status,
        ]);
    }
});

test('branch user dashboard shows only own branch aksic and file figures', function (): void {
    $user = User::factory()->create(['branch_id' => $this->own->id]);
    $user->assignRole('branch');

    $aksic = app(DashboardService::class)->aksic($user);
    $files = app(DashboardService::class)->files($user);

    expect($aksic['totals']['cases'])->toBe(3)
        ->and($aksic['totals']['pending'])->toBe(3)
        ->and($aksic['totals']['female_share'])->toEqual(100.0)
        ->and($aksic['breakdown_by'])->toBe('category')
        ->and($aksic['budget'])->toBeNull()
        ->and(array_sum($aksic['monthly']['total']))->toBe(3)
        ->and($files['totals']['files'])->toBe(2)
        ->and($files['totals']['incoming'])->toBe(1)
        ->and($files['totals']['outgoing'])->toBe(0);

    $this->actingAs($user)->followingRedirects()->get(route('dashboard'))->assertOk();
    // Second request is served from the cache.
    $this->actingAs($user)->followingRedirects()->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Monthly disbursements')
        ->assertSee('File management')
        ->assertSee('db-aksic-monthly', false);
    $this->actingAs($user)->get(route('dashboard.section', 'file-management'))->assertOk()->assertSee('db-files-category', false);

    if ($dump = getenv('DUMP_DASHBOARD_HTML')) {
        file_put_contents($dump, $this->actingAs($user)->get(route('dashboard'))->getContent());
    }
});

test('view all aksic cases permission shows every branch on the dashboard', function (): void {
    $user = User::factory()->create();
    $user->assignRole('head-office');

    $aksic = app(DashboardService::class)->aksic($user);

    expect($aksic['totals']['cases'])->toBe(8)
        ->and($aksic['breakdown_by'])->toBe('district')
        ->and($aksic['breakdown'][0])->toMatchArray(['label' => 'Bagh', 'pending' => 8]);
    // head office has no file permission here, so the files section is left out.
    expect(app(DashboardService::class)->files($user))->toBeNull();

    $this->actingAs($user)->followingRedirects()->get(route('dashboard'))->assertOk()->assertDontSee('id="db-files"', false);
});

test('user without aksic permission gets no aksic section', function (): void {
    Role::findByName('branch')->revokePermissionTo('view aksics');
    $user = User::factory()->create(['branch_id' => $this->own->id]);
    $user->assignRole('branch');

    expect(app(DashboardService::class)->aksic($user))->toBeNull();
    $this->actingAs($user)->followingRedirects()->get(route('dashboard'))->assertOk()->assertDontSee('id="db-aksic"', false)->assertSee('File management');
});

test('account opening section shows only the branch own requests', function (): void {
    $user = User::factory()->create(['branch_id' => $this->own->id]);
    $user->assignRole('branch');

    $aof = app(DashboardService::class)->accountOpenings($user);

    expect($aof['totals'])->toMatchArray(['requests' => 3, 'awaiting' => 1, 'approved' => 1, 'in_progress' => 1, 'rejected' => 0, 'individual' => 3])
        ->and($aof['breakdown_by'])->toBe('category')
        ->and(array_sum($aof['monthly']['total']))->toBe(3)
        ->and($aof['monthly']['approved'][11])->toBe(1)
        ->and($aof['awaiting'])->toHaveCount(1)
        ->and($aof['awaiting'][0]['number'])->toBe('AOF-TEST-1');

    $this->actingAs($user)->get(route('dashboard.section', 'account-opening'))->assertOk()
        ->assertSee('id="db-aof"', false)->assertSee('db-aof-status', false)->assertSee('AOF-TEST-1')->assertDontSee('AOF-TEST-4');
});

test('head office sees every branch in the account opening section', function (): void {
    $user = User::factory()->create();
    $user->assignRole('head-office');

    $aof = app(DashboardService::class)->accountOpenings($user);

    expect($aof['totals']['requests'])->toBe(5)
        ->and($aof['totals']['awaiting'])->toBe(2)
        ->and($aof['breakdown_by'])->toBe('branch');
});

test('a section is hidden when its dashboard permission is removed', function (): void {
    Role::findByName('branch')->revokePermissionTo(['view account opening dashboard', 'view aksic dashboard']);
    $user = User::factory()->create(['branch_id' => $this->own->id]);
    $user->assignRole('branch');

    expect(app(DashboardService::class)->accountOpenings($user))->toBeNull()
        ->and(app(DashboardService::class)->aksic($user))->toBeNull();

    // The module itself stays open: only the dashboard section is hidden.
    $this->actingAs($user)->followingRedirects()->get(route('dashboard'))->assertOk()
        ->assertDontSee('id="db-aof"', false)->assertDontSee('id="db-aksic"', false)->assertSee('id="db-files"', false);
    $this->actingAs($user)->get(route('account-openings.index'))->assertOk();
});

test('a user with no module on the dashboard is sent to a module and sees no dashboard link', function (): void {
    Role::findByName('branch', 'web')->revokePermissionTo(['view aksics', 'view account openings']);
    $user = User::factory()->create(['branch_id' => $this->own->id]);
    $user->assignRole('branch');
    // Only files left: the dashboard still shows (files section).
    $this->actingAs($user)->followingRedirects()->get(route('dashboard'))->assertOk()->assertSee('id="db-files"', false);

    Role::findByName('branch', 'web')->revokePermissionTo('view file management dashboard');
    $user = $user->fresh();

    expect(app(DashboardService::class)->isVisibleTo($user))->toBeFalse();
    $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('file-management-systems.index'));
    $this->actingAs($user)->get(route('file-management-systems.index'))->assertOk()
        ->assertDontSee('href="'.route('dashboard').'"', false);
});

test('a user with the permissions but no office posting gets no dashboard', function (): void {
    $user = User::factory()->create(); // branch role, but no branch set
    $user->assignRole('branch');

    expect(app(DashboardService::class)->sectionsFor($user))->toBe([]);
    $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('aksic.index'));
});

test('a user without any module permission lands on the profile page', function (): void {
    $user = User::factory()->create(['branch_id' => $this->own->id]);

    $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('profile.show'));
});

test('super admin always sees the dashboard', function (): void {
    Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'web']);
    $user = User::factory()->create();
    $user->assignRole('super-admin');

    $this->actingAs($user)->followingRedirects()->get(route('dashboard'))->assertOk()
        ->assertSee('id="db-aksic"', false)
        ->assertSee('href="'.route('dashboard.section', 'account-opening').'"', false)
        ->assertSee('href="'.route('dashboard.section', 'file-management').'"', false)
        ->assertDontSee('Overview');
    $this->actingAs($user)->get(route('dashboard.section', 'account-opening'))->assertOk()->assertSee('id="db-aof"', false);
    $this->actingAs($user)->get(route('dashboard.section', 'file-management'))->assertOk()->assertSee('id="db-files"', false);
});

test('the dashboard opens the first tab in the saved order and each user sees only the tabs they may open', function (): void {
    $user = User::factory()->create(['branch_id' => $this->own->id]);
    $user->assignRole('branch');

    // Default order: AKSIC, account opening, file management.
    $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('dashboard.section', 'aksic'));
    expect(array_keys(app(DashboardService::class)->tabsFor($user)))->toBe(['aksic', 'account_openings', 'files']);

    DashboardService::saveSectionOrder(['files', 'aksic', 'account_openings']);
    $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('dashboard.section', 'file-management'));
    expect(array_keys(app(DashboardService::class)->tabsFor($user)))->toBe(['files', 'aksic', 'account_openings']);

    // Without the AKSIC dashboard permission only the other two are shown, still in the saved order.
    Role::findByName('branch', 'web')->revokePermissionTo('view aksic dashboard');
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    expect(array_keys(app(DashboardService::class)->tabsFor($user->fresh())))->toBe(['files', 'account_openings']);
});

test('only users with the permission can change the dashboard order', function (): void {
    Permission::firstOrCreate(['name' => 'manage dashboard order']);
    $plain = User::factory()->create();
    $manager = User::factory()->create();
    $manager->givePermissionTo('manage dashboard order');

    $this->actingAs($plain)->get(route('settings.dashboard-order.show'))->assertForbidden();
    $this->actingAs($plain)->put(route('settings.dashboard-order.update'), ['order' => ['files', 'aksic', 'account_openings']])->assertForbidden();

    $this->actingAs($manager)->get(route('settings.dashboard-order.show'))->assertOk()->assertSee('Dashboard order');
    $this->actingAs($manager)->put(route('settings.dashboard-order.update'), ['order' => ['account_openings', 'files', 'aksic']])
        ->assertRedirect(route('settings.dashboard-order.show'));
    expect(DashboardService::sectionOrder())->toBe(['account_openings', 'files', 'aksic']);

    $this->actingAs($manager)->put(route('settings.dashboard-order.update'), ['order' => ['aksic', 'aksic', 'files']])->assertSessionHasErrors('order.1');
    expect(DashboardService::sectionOrder())->toBe(['account_openings', 'files', 'aksic']);
});

test('before the dashboard permissions are migrated a branch user with a module still gets the dashboard', function (): void {
    Permission::query()->whereIn('name', ['view aksic dashboard', 'view file management dashboard', 'view account opening dashboard'])->delete();
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $user = User::factory()->create(['branch_id' => $this->own->id]);
    $user->assignRole('branch');

    expect(app(DashboardService::class)->sectionsFor($user))->toBe(['aksic', 'account_openings', 'files']);
    $this->actingAs($user)->followingRedirects()->get(route('dashboard'))->assertOk()->assertSee('id="db-aksic"', false);
});

test('super admin is warned about migrations that have not been run', function (): void {
    Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'web']);
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');

    // All migrations ran in the test database: no warning.
    $this->actingAs($admin)->followingRedirects()->get(route('dashboard'))->assertOk()->assertDontSee('not applied yet');

    DB::table('migrations')->where('migration', '2026_09_23_000004_seed_access_permissions')->delete();

    $this->actingAs($admin)->followingRedirects()->get(route('dashboard'))->assertOk()
        ->assertSee('1 database update not applied yet')->assertSee('2026_09_23_000004_seed_access_permissions');
});

test('each module has its own dashboard page showing only that module', function (): void {
    $user = User::factory()->create(['branch_id' => $this->own->id]);
    $user->assignRole('branch');

    $this->actingAs($user)->get(route('dashboard.section', 'aksic'))->assertOk()
        ->assertSee('id="db-aksic"', false)
        ->assertDontSee('id="db-files"', false)
        ->assertDontSee('id="db-aof"', false);

    $this->actingAs($user)->get(route('dashboard.section', 'file-management'))->assertOk()
        ->assertSee('id="db-files"', false)
        ->assertDontSee('id="db-aksic"', false);

    $this->actingAs($user)->get(route('dashboard.section', 'account-opening'))->assertOk()
        ->assertSee('id="db-aof"', false)
        ->assertDontSee('id="db-aksic"', false);
});

test('a dashboard page and its tab need that dashboard permission', function (): void {
    $user = User::factory()->create(['branch_id' => $this->own->id]);
    $user->assignRole('branch');
    Role::findByName('branch')->revokePermissionTo('view aksic dashboard');
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $this->actingAs($user->fresh())->get(route('dashboard.section', 'aksic'))->assertForbidden();

    $this->actingAs($user->fresh())->followingRedirects()->get(route('dashboard'))->assertOk()
        ->assertDontSee('href="'.route('dashboard.section', 'aksic').'"', false)
        ->assertSee('href="'.route('dashboard.section', 'file-management').'"', false);
});

test('the account opening dashboard links to open requests without a duplicate new request button', function (): void {
    Permission::firstOrCreate(['name' => 'make account openings']);
    $user = User::factory()->create(['branch_id' => $this->own->id]);
    $user->assignRole('branch');
    $user->givePermissionTo('make account openings');

    $this->actingAs($user)->get(route('dashboard.section', 'account-opening'))->assertOk()
        ->assertSee('href="'.route('account-openings.index').'"', false)
        ->assertDontSee('＋ New request');

    $this->actingAs($user)->get(route('account-openings.index'))->assertOk()
        ->assertSee('href="'.route('account-openings.create').'"', false);
});

test('account opening section measures turnaround, first-time right and core banking posting', function (): void {
    $this->freezeTime();
    $user = User::factory()->create(['branch_id' => $this->own->id]);
    $user->assignRole('branch');
    $riskId = DB::table('risk_categories')->insertGetId(['code' => 'TST-LOW', 'name' => 'Test low risk', 'level' => 1, 'created_at' => now(), 'updated_at' => now()]);

    AccountOpeningRequest::query()->where('request_number', 'AOF-TEST-1')->update(['submitted_at' => now()]);
    AccountOpeningRequest::query()->where('request_number', 'AOF-TEST-2')->update([
        'submitted_at' => now()->subDays(4), 'verified_at' => now()->subDay(), 'approved_at' => now(),
        'return_count' => 1, 'cbs_status' => 'failed',
    ]);
    AccountOpeningRequest::query()->create([
        'request_number' => 'AOF-TEST-6', 'aof_form_type' => AccountOpeningRequest::FORM_INDIVIDUAL,
        'branch_id' => $this->own->id, 'request_date' => now()->toDateString(), 'status' => 'approved',
        'submitted_at' => now()->subHours(3), 'approved_at' => now(), 'return_count' => 0,
        'cbs_status' => 'acknowledged', 'risk_category_id' => $riskId,
    ]);
    // Another branch's fast approval must not reach this branch's figures.
    AccountOpeningRequest::query()->create([
        'request_number' => 'AOF-TEST-7', 'aof_form_type' => AccountOpeningRequest::FORM_INDIVIDUAL,
        'branch_id' => $this->other->id, 'request_date' => now()->toDateString(), 'status' => 'approved',
        'submitted_at' => now()->subHour(), 'approved_at' => now(), 'cbs_status' => 'acknowledged', 'risk_category_id' => $riskId,
    ]);

    $aof = app(DashboardService::class)->accountOpenings($user);

    expect($aof['funnel'])->toBe(['Started' => 4, 'Submitted' => 3, 'Verified' => 2, 'Approved' => 2, 'Posted to core banking' => 1])
        ->and($aof['turnaround'])->toBe(['Same day' => 1, '1-2 days' => 0, '3-7 days' => 1, 'Over a week' => 0])
        ->and($aof['totals']['avg_turnaround_days'])->toEqual(2.1)
        ->and($aof['totals']['first_time_right'])->toEqual(66.7)
        ->and($aof['totals']['cbs_acknowledged'])->toBe(1)
        ->and($aof['cbs'])->toBe(['not_sent' => 0, 'sent' => 0, 'acknowledged' => 1, 'failed' => 1])
        ->and($aof['risk'])->toBe(['Test low risk' => 1])
        ->and($aof['daily']['total'])->toHaveCount(30)
        ->and(array_sum($aof['daily']['total']))->toBe(4);

    $this->actingAs($user)->get(route('dashboard.section', 'account-opening'))->assertOk()
        ->assertSee('db-aof-funnel', false)->assertSee('db-aof-turnaround', false)->assertSee('db-aof-cbs', false)
        ->assertSee('db-aof-risk', false)->assertSee('1 failed');
});

test('account opening section sums only the accounts opened from visible approved requests', function (): void {
    $user = User::factory()->create(['branch_id' => $this->own->id]);
    $user->assignRole('branch');

    $lookup = fn (string $table, array $row) => tap((string) Str::uuid(), fn ($id) => DB::table($table)->insert(['id' => $id, 'created_at' => now(), 'updated_at' => now()] + $row));
    $productId = $lookup('account_products', ['code' => 'TST-SAV', 'name' => 'Test saving', 'product_class' => 'saving', 'currency_type' => 'local', 'available_for' => 'both']);
    $currencyId = $lookup('currencies', ['code' => 'ZZZ', 'name' => 'Test currency']);
    $instructionId = $lookup('operating_instructions', ['code' => 'TST-SINGLY', 'name' => 'Singly']);
    $cardTypeId = $lookup('card_types', ['code' => 'TST-CARD', 'name' => 'Test card']);

    $account = function (Branch $branch, string $class, float $deposit, array $extra = []) use ($lookup, $productId, $currencyId, $instructionId): string {
        static $n = 0;

        return $lookup('accounts', [
            'account_number' => 'TEST-'.++$n, 'title_of_account' => 'Test holder', 'branch_id' => $branch->id, 'opening_date' => now()->toDateString(),
            'account_product_id' => $productId, 'currency_id' => $currencyId, 'operating_instruction_id' => $instructionId,
            'account_class' => $class, 'initial_deposit' => $deposit, 'status' => 'active',
        ] + $extra);
    };

    $saving = $account($this->own, 'saving', 5000, ['sms_alerts_subscribed' => true]);
    $current = $account($this->own, 'current', 15000, ['digital_channels_opted' => true]);
    DB::table('account_debit_cards')->insert(['id' => (string) Str::uuid(), 'account_id' => $current, 'card_type_id' => $cardTypeId, 'name_on_card' => 'TEST HOLDER']);

    AccountOpeningRequest::query()->where('request_number', 'AOF-TEST-2')->update(['account_id' => $saving]);
    AccountOpeningRequest::query()->create([
        'request_number' => 'AOF-TEST-6', 'aof_form_type' => AccountOpeningRequest::FORM_INDIVIDUAL,
        'branch_id' => $this->own->id, 'request_date' => now()->toDateString(), 'status' => 'approved', 'account_id' => $current,
    ]);
    // Not counted: an account still on a draft, and one opened at another branch.
    AccountOpeningRequest::query()->where('request_number', 'AOF-TEST-3')->update(['account_id' => $account($this->own, 'saving', 70000)]);
    AccountOpeningRequest::query()->create([
        'request_number' => 'AOF-TEST-7', 'aof_form_type' => AccountOpeningRequest::FORM_INDIVIDUAL,
        'branch_id' => $this->other->id, 'request_date' => now()->toDateString(), 'status' => 'approved',
        'account_id' => $account($this->other, 'current', 90000),
    ]);

    $aof = app(DashboardService::class)->accountOpenings($user);

    expect($aof['opened_accounts'])->toBe(2)
        ->and($aof['totals']['initial_deposits'])->toEqual(20000.0)
        ->and($aof['account_classes'])->toBe(['Current' => 1, 'Saving' => 1])
        ->and($aof['services'])->toBe(['SMS alerts' => 1, 'Digital banking' => 1, 'Debit card' => 1, 'Cheque book' => 0]);

    $this->actingAs($user)->get(route('dashboard.section', 'account-opening'))->assertOk()
        ->assertSee('db-aof-classes', false)->assertSee('db-aof-services', false)->assertSee('across 2 accounts opened');
});
