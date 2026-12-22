<?php

use App\Models\Aksic;
use App\Models\AksicClaim;
use App\Models\Branch;
use App\Models\District;
use App\Models\Region;
use App\Models\User;
use App\Services\AksicAmortizationScheduleGenerator;
use App\Services\AksicClaimService;
use App\Services\AksicLedgerService;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/*
 * Markup received from the department: an earlier claim is recorded as settled and posted against the case's
 * instalments; the case page shows Markup Received / Remaining and the schedule has a Markup Received column.
 */
function receivedMarkupCase(): Aksic
{
    $region = Region::create(['name' => 'Region A']);
    $district = District::factory()->create(['region_id' => $region->id]);
    $branch = Branch::factory()->create(['region_id' => $region->id, 'district_id' => $district->id]);

    $aksic = Aksic::factory()->create([
        'status' => 'Approved', 'principal_amount' => 3000, 'total_interest' => 55,
        'disbursement_date' => '2026-05-10', 'branch_id' => $branch->id, 'district_id' => $district->id,
        'tehsil_name' => null,
    ]);

    foreach ([[1, '2026-05-10', '2026-05-31', 0, 10], [2, '2026-06-01', '2026-06-30', 1500, 30], [3, '2026-07-01', '2026-07-31', 1500, 15]] as [$no, $start, $due, $principal, $markup]) {
        $aksic->amortizations()->create([
            'installment_no' => $no, 'period_start_date' => $start, 'due_date' => $due, 'days' => 30,
            'principal_amount_os' => 3000, 'installment_per_month' => $principal, 'product' => 0,
            'interest_rate_per_month' => 0, 'total_interest' => $markup, 'total_rate' => 14.04,
            'total_installment' => $principal + $markup, 'principal_balance_after_installment' => 3000 - $principal,
        ]);
    }

    return $aksic;
}

test('a received claim is settled, split over the instalments due and shown as markup received', function (): void {
    $aksic = receivedMarkupCase();

    $result = app(AksicClaimService::class)->recordReceived([$aksic->getKey() => 36.0], '2026-04-01', '2026-06-30', 'Test');

    expect($result['recorded'])->toBe(1)
        ->and($result['claim']->status)->toBe('Settled')
        ->and((float) $result['claim']->total_markup)->toBe(36.0);

    $ledger = app(AksicLedgerService::class)->forCase($aksic)['rows']->where('type', 'installment')->keyBy('installment_no');

    // 36 over instalments 1 and 2 (markup 10 and 30): 9.00 and 27.00; instalment 3 (due July) is untouched.
    expect($ledger[1]->markup_received)->toBe(9.0)
        ->and($ledger[2]->markup_received)->toBe(27.0)
        ->and($ledger[3]->markup_received)->toBe(0.0);

    $again = app(AksicClaimService::class)->recordReceived([$aksic->getKey() => 10.0], '2026-04-01', '2026-06-30', 'Test');
    expect($again['recorded'])->toBe(0)->and($again['skipped'])->toHaveCount(1);
});

test('the case page shows markup received and remaining, hides blank fields and the guideline markup', function (): void {
    foreach (['view aksics', 'view all aksic cases'] as $permission) {
        Permission::firstOrCreate(['name' => $permission]);
    }
    $user = User::factory()->create();
    $user->assignRole(Role::firstOrCreate(['name' => 'head-office'])->givePermissionTo(['view aksics', 'view all aksic cases']));

    $aksic = receivedMarkupCase();
    app(AksicClaimService::class)->recordReceived([$aksic->getKey() => 36.0], '2026-04-01', '2026-06-30', 'Test');

    $this->actingAs($user)->get(route('aksic.show', $aksic))
        ->assertOk()
        ->assertSee('Markup Received')
        ->assertSee('Remaining:')
        ->assertDontSee('Scheme guideline markup')
        ->assertDontSee('Tehsil');
});

test('tier follows the financing amount', function (): void {
    expect(Aksic::tierForAmount(500000))->toBe(1)
        ->and(Aksic::tierForAmount(500001))->toBe(2)
        ->and(Aksic::tierForAmount(1000000))->toBe(2)
        ->and(Aksic::tierForAmount(1000001))->toBe(3)
        ->and(Aksic::tierForAmount(2000000))->toBe(3)
        ->and(Aksic::tierForAmount(null))->toBeNull();

    expect(Aksic::factory()->create(['principal_amount' => 750000])->tier)->toBe(2);
});

test('the received-claims data file is posted once, by application number, and unknown cases are ignored', function (): void {
    $aksic = receivedMarkupCase();
    $path = tempnam(sys_get_temp_dir(), 'received');
    file_put_contents($path, json_encode([[
        'period_from' => '2026-04-01', 'period_to' => '2026-06-30', 'remarks' => 'Data file claim',
        'amounts' => [$aksic->application_no => 36.0, 'NOT-A-CASE' => 500.0],
    ]]));

    $first = app(AksicClaimService::class)->loadReceivedFromDataFile($path);
    $second = app(AksicClaimService::class)->loadReceivedFromDataFile($path);

    expect($first)->toHaveCount(1)
        ->and($first[0]['in_file'])->toBe(2)
        ->and($first[0]['found'])->toBe(1)
        ->and($first[0]['recorded'])->toBe(1)
        ->and($second)->toBe([])
        ->and(AksicClaim::query()->where('remarks', 'Data file claim')->count())->toBe(1)
        ->and((float) AksicClaim::query()->where('remarks', 'Data file claim')->value('total_markup'))->toBe(36.0);

    unlink($path);
});

test('a case whose Bank date is after the quarter end is posted against its first instalment after the given date only when advance is allowed', function (): void {
    $aksic = receivedMarkupCase();
    $service = app(AksicClaimService::class);

    $refused = $service->recordReceived([$aksic->getKey() => 20.0], '2026-03-01', '2026-04-30', 'No advance');
    $advance = $service->recordReceived([$aksic->getKey() => 20.0], '2026-03-01', '2026-04-30', 'With advance', '2026-04-30');

    expect($refused['recorded'])->toBe(0)
        ->and($refused['skipped'])->toHaveCount(1)
        ->and($advance['recorded'])->toBe(1)
        ->and((float) $advance['claim']->total_markup)->toBe(20.0)
        ->and($advance['claim']->items->first()->installments)->toHaveCount(1)
        ->and($advance['claim']->items->first()->installments->first()->installment_no)->toBe(1);
});

test('received amounts without a case are kept as unallocated, count in the claim total and show on the claim pages', function (): void {
    foreach (['view aksic claims', 'view all aksic cases'] as $permission) {
        Permission::firstOrCreate(['name' => $permission]);
    }
    $user = User::factory()->create();
    $user->assignRole(Role::firstOrCreate(['name' => 'head-office'])->givePermissionTo(['view aksic claims', 'view all aksic cases']));

    $aksic = receivedMarkupCase();

    $result = app(AksicClaimService::class)->recordReceived(
        [$aksic->getKey() => 36.0], '2026-04-01', '2026-06-30', 'With unallocated', null,
        [$aksic->getKey() => 'Identity to be confirmed'],
        [['name' => 'UNKNOWN BORROWER', 'cnic' => '12345-1234567-1', 'row' => 9, 'amount' => 5.5, 'remarks' => 'Case number to follow']],
    );

    expect((float) $result['claim']->total_markup)->toBe(41.5)
        ->and($result['claim']->unallocatedReceipts)->toHaveCount(1)
        ->and($result['claim']->items->first()->remarks)->toBe('Identity to be confirmed');

    $this->actingAs($user)->get(route('aksic-claims.show', $result['claim']))
        ->assertOk()
        ->assertSee('Unallocated received')
        ->assertSee('UNKNOWN BORROWER')
        ->assertSee('Identity to be confirmed')
        ->assertSee('41.50');

    $this->actingAs($user)->get(route('aksic-claims.index'))
        ->assertOk()
        ->assertSee('Unallocated (case not identified yet)')
        ->assertSee('41.50');
});

test('the Bank corrections change the CNIC and the disbursement date, and only the first instalment of the schedule', function (): void {
    $dated = receivedMarkupCase();
    $dated->update(['application_no' => '38244', 'name' => 'Mehvish Example', 'principal_amount' => 500000, 'tenure' => 60, 'disbursement_date' => '2026-05-29', 'kibor_rate' => 12.31, 'spread_rate' => 2, 'total_rate' => 14.31]);
    $dated->amortizations()->forceDelete();
    $dated->amortizations()->createMany(app(AksicAmortizationScheduleGenerator::class)->generate('500000', 60, '2026-05-29', '12.31', '2'));
    $later = $dated->amortizations()->where('installment_no', '>', 1)->orderBy('installment_no')->pluck('total_interest', 'id')->all();
    $renumbered = Aksic::factory()->create(['application_no' => '2193', 'cnic' => '28401-1234567-1']);

    (require database_path('migrations/2026_12_22_160000_apply_bank_corrections_to_aksic_cases.php'))->up();

    $dated->refresh();
    $first = $dated->amortizations()->where('installment_no', 1)->first();

    expect($renumbered->refresh()->cnic)->toBe('82401-1234567-1')
        ->and($dated->name)->toBe('Mehwish Example')
        ->and($dated->disbursement_date->toDateString())->toBe('2026-05-13')
        ->and((int) $first->days)->toBe(19)
        ->and(round((float) $dated->total_interest, 2))->toBe(185580.77)
        ->and($dated->amortizations()->where('installment_no', '>', 1)->orderBy('installment_no')->pluck('total_interest', 'id')->all())->toBe($later);
});
