<?php

use App\Models\Aksic;
use App\Models\Branch;
use App\Models\District;
use App\Models\Region;
use App\Models\User;
use App\Services\AksicBudgetService;
use App\Services\AksicClaimService;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * @param  list<list<string|null>>  $rows
 */
function correctionsFile(array $rows): string
{
    $book = new Spreadsheet;
    $book->getActiveSheet()->fromArray([['Application No', 'CNIC', 'New CNIC', 'Branch Code', 'Quota', 'Mobile No', 'Account No', 'Approved as Fresh'], ...$rows]);
    $path = tempnam(sys_get_temp_dir(), 'aksic').'.xlsx';
    IOFactory::createWriter($book, 'Xlsx')->save($path);

    return $path;
}

/** A disbursed loan of 3,000 with instalments of 1,500 due on 30-06 and 30-09. */
function claimedLoan(array $attributes = []): Aksic
{
    $region = Region::firstOrCreate(['name' => 'Region A']);
    $district = District::query()->first() ?? District::factory()->create(['region_id' => $region->id]);
    $branch = Branch::query()->first() ?? Branch::factory()->create(['region_id' => $region->id, 'district_id' => $district->id]);
    $aksic = Aksic::factory()->create($attributes + [
        'status' => 'Approved', 'principal_amount' => 3000, 'total_interest' => 45, 'disbursement_date' => '2026-05-10',
        'branch_id' => $branch->id, 'district_id' => $district->id, 'business_type' => 'Existing', 'quota' => 'Male',
    ]);

    foreach ([[1, '2026-05-10', '2026-06-30', 30, 1500], [2, '2026-07-01', '2026-09-30', 15, 0]] as [$no, $start, $due, $markup, $balance]) {
        $aksic->amortizations()->create([
            'installment_no' => $no, 'period_start_date' => $start, 'due_date' => $due, 'days' => 30,
            'principal_amount_os' => $balance + 1500, 'installment_per_month' => 1500, 'product' => 0,
            'interest_rate_per_month' => 0, 'total_interest' => $markup, 'total_rate' => 14,
            'total_installment' => 1500 + $markup, 'principal_balance_after_installment' => $balance,
        ]);
    }

    return $aksic;
}

function claimReportUser(): User
{
    $permissions = ['view aksic claims', 'view all aksic cases', 'view aksic claim reconciliation report'];
    array_map(fn (string $name) => Permission::firstOrCreate(['name' => $name]), $permissions);
    $user = User::factory()->create();
    $user->assignRole(Role::firstOrCreate(['name' => 'head-office'])->givePermissionTo($permissions));

    return $user;
}

test('the corrections file updates the matching cases and moves the claim lines to the new branch', function (): void {
    $aksic = claimedLoan(['application_no' => '900', 'cnic' => '82203-1111111-1', 'phone' => null, 'account_no' => null]);
    app(AksicClaimService::class)->recordReceived([$aksic->getKey() => 30.0], '2026-04-01', '2026-06-30', 'June');
    $region = Region::create(['name' => 'Region B']);
    $branch = Branch::factory()->create(['code' => '0073', 'region_id' => $region->id]);
    $file = correctionsFile([['900', '82203-1111111-1', '82203-1111112-1', '0073', 'Disabled', '0341-1234567', '19260001', 'Yes']]);

    $this->artisan('aksic:apply-corrections', ['file' => $file, '--dry-run' => true])->assertSuccessful();
    expect($aksic->refresh()->phone)->toBeNull();

    $this->artisan('aksic:apply-corrections', ['file' => $file])->assertSuccessful();
    $this->artisan('aksic:apply-corrections', ['file' => $file])->expectsOutputToContain('0 case(s) changed')->assertSuccessful();

    expect($aksic->refresh())
        ->cnic->toBe('82203-1111112-1')
        ->branch_id->toBe($branch->id)
        ->quota->toBe('Disabled')
        ->phone->toBe('03411234567')
        ->account_no->toBe('19260001')
        ->approved_as_fresh->toBeTrue()
        ->and($aksic->claimItems()->first())->branch_id->toBe($branch->id)->region_id->toBe($region->id);
});

test('one wrong row in the corrections file saves nothing', function (array $wrongRow): void {
    $good = claimedLoan(['application_no' => '900', 'cnic' => '82203-1111111-1', 'phone' => null]);
    claimedLoan(['application_no' => '901', 'cnic' => '82203-2222222-2', 'phone' => '03000000000']);

    $this->artisan('aksic:apply-corrections', ['file' => correctionsFile([
        ['900', '82203-1111111-1', null, null, null, '0341-1234567', null, null],
        $wrongRow,
    ])])->assertFailed();

    expect($good->refresh()->phone)->toBeNull();
})->with([
    'CNIC of another person' => [['901', '82203-9999999-9', null, null, 'Female', null, null, null]],
    'mobile already recorded' => [['901', '82203-2222222-2', null, null, null, '0341-7654321', null, null]],
    'unknown branch' => [['901', '82203-2222222-2', null, '9999', null, null, null, null]],
    'new CNIC in use' => [['901', '82203-2222222-2', '82203-1111111-1', null, null, null, null, null]],
]);

test('a loan in two claims is counted once, with its balance on the report date', function (): void {
    $aksic = claimedLoan();
    $claims = app(AksicClaimService::class);
    $claims->recordReceived([$aksic->getKey() => 30.0], '2026-04-01', '2026-06-30', 'June');
    $claims->recordReceived([$aksic->getKey() => 15.0], '2026-07-01', '2026-09-30', 'September');

    expect($claims->summary('district', [])->sole())
        ->loans->toBe(1)->claims->toBe(2)->markup->toBe(45.0)
        ->and($claims->summary('district', ['date_to' => '2026-06-30'])->sole())
        ->loans->toBe(1)->claims->toBe(1)->principal->toBe(1500.0);
});

test('the claim reconciliation shows the unallocated amount as a separate line and in its total', function (): void {
    $aksic = claimedLoan();
    app(AksicClaimService::class)->recordReceived([$aksic->getKey() => 30.0], '2026-04-01', '2026-06-30', 'June', null, [],
        [['name' => 'UNKNOWN', 'cnic' => null, 'row' => 9, 'amount' => 5.5, 'remarks' => null]]);

    $response = $this->actingAs(claimReportUser())->get(route('reports.aksic.claim-reconciliation'))
        ->assertOk()->assertSee('Unallocated (case not identified yet)');

    expect((float) $response->viewData('totals')->claimed)->toBe(35.5)
        ->and((float) $response->viewData('totals')->settled)->toBe(35.5);
});

test('an Existing business approved as Fresh counts as new business', function (): void {
    expect(AksicBudgetService::natureKey('Existing', true))->toBe('new')
        ->and(AksicBudgetService::natureKey('Existing'))->toBe('existing');
});
