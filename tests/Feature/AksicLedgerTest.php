<?php

use App\Models\Aksic;
use App\Models\AksicClaim;
use App\Models\AksicRepayment;
use App\Models\Branch;
use App\Models\District;
use App\Models\Region;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/*
 * AKSIC ledger for claimed cases (issue #238): claims post against exact
 * instalments, repayments split principal first, and the ledger / reports
 * reconcile to the amortization schedule.
 */
beforeEach(function (): void {
    $permissions = ['view aksics', 'view all aksic cases', 'view aksic claims', 'lodge aksic claims', 'settle aksic claims', 'record aksic repayments'];
    foreach ($permissions as $permission) {
        Permission::firstOrCreate(['name' => $permission]);
    }
    Role::firstOrCreate(['name' => 'head-office'])->givePermissionTo($permissions);
    Role::firstOrCreate(['name' => 'region'])->givePermissionTo(['view aksics', 'view aksic claims',
        'view aksic upcoming schedule report', 'view aksic overdue report', 'view aksic claim reconciliation report']);

    $this->district = District::factory()->create();
    $this->regionA = Region::create(['name' => 'Region A']);
    $this->regionB = Region::create(['name' => 'Region B']);
    $this->branchA = Branch::factory()->create(['region_id' => $this->regionA->id, 'district_id' => $this->district->id]);
    $this->branchB = Branch::factory()->create(['region_id' => $this->regionB->id, 'district_id' => $this->district->id]);

    $this->headOffice = User::factory()->create();
    $this->headOffice->assignRole('head-office');

    $this->travelTo('2026-04-15');
});

/**
 * Approved case of Rs 3,000 with a three-instalment schedule:
 * #1 31.01 markup 10 only, #2 28.02 principal 1,500 + markup 30, #3 31.03 principal 1,500 + markup 15.
 */
function ledgerCase(Branch $branch): Aksic
{
    $aksic = Aksic::factory()->create([
        'status' => 'Approved',
        'principal_amount' => 3000,
        'disbursement_date' => '2026-01-10',
        'branch_id' => $branch->id,
        'district_id' => $branch->district_id,
        'gender' => 'Male',
    ]);

    $rows = [
        [1, '2026-01-10', '2026-01-31', 3000, 0, 10, 3000],
        [2, '2026-02-01', '2026-02-28', 3000, 1500, 30, 1500],
        [3, '2026-03-01', '2026-03-31', 1500, 1500, 15, 0],
    ];

    foreach ($rows as [$no, $start, $due, $opening, $principal, $markup, $closing]) {
        $aksic->amortizations()->create([
            'installment_no' => $no, 'period_start_date' => $start, 'due_date' => $due, 'days' => 30,
            'principal_amount_os' => $opening, 'installment_per_month' => $principal, 'product' => 0,
            'interest_rate_per_month' => 0, 'total_interest' => $markup, 'total_rate' => 14.04,
            'total_installment' => $principal + $markup, 'principal_balance_after_installment' => $closing,
        ]);
    }

    return $aksic;
}

function lodgeClaim(User $user, string $from, string $to): ?AksicClaim
{
    test()->actingAs($user)->post(route('aksic-claims.store'), [
        'claim_date' => '15.04.2026', 'period_from' => $from, 'period_to' => $to,
    ]);

    return AksicClaim::query()->latest('claim_no')->first();
}

test('ledger runs principal balance and mark-up receivable from the schedule, claims and settlement', function (): void {
    $aksic = ledgerCase($this->branchA);

    $claim = lodgeClaim($this->headOffice, '01.01.2026', '28.02.2026');
    expect($claim->items->first()->installments->pluck('installment_no')->all())->toBe([1, 2]);

    $this->post(route('aksic-claims.status', $claim), ['status' => 'Settled', 'status_date' => '20.04.2026'])->assertRedirect();
    $this->post(route('aksic-ledger.repayments.store', $aksic), [
        'payment_date' => '05.03.2026', 'amount' => 1000, 'mode' => 'Cash',
    ])->assertRedirect(route('aksic-ledger.show', $aksic));

    $response = $this->get(route('aksic-ledger.show', $aksic))->assertOk();
    $rows = $response->viewData('rows');
    $totals = $response->viewData('totals');

    expect($rows->pluck('type')->all())->toBe(['opening', 'installment', 'installment', 'repayment', 'installment'])
        ->and($rows->pluck('principal_balance')->all())->toBe([3000.0, 3000.0, 3000.0, 2000.0, 2000.0])
        ->and($rows->pluck('markup_receivable')->all())->toBe([0.0, 0.0, 0.0, 0.0, 15.0])
        ->and($rows[1]->claim_no)->toBe($claim->claim_no)
        ->and($rows[4]->claim_no)->toBeNull()
        ->and($totals)->toMatchArray([
            'principal_scheduled' => 3000.0,
            'principal_paid' => 1000.0,
            'principal_balance' => 2000.0,
            'principal_overdue' => 2000.0,
            'markup_scheduled' => 55.0,
            'markup_claimed' => 40.0,
            'markup_received' => 40.0,
            'markup_receivable' => 15.0,
            'markup_unclaimed_due' => 15.0,
        ]);
});

test('a lodged claim shows as claimed but not received', function (): void {
    $aksic = ledgerCase($this->branchA);
    lodgeClaim($this->headOffice, '01.01.2026', '31.03.2026');

    $totals = $this->get(route('aksic-ledger.show', $aksic))->viewData('totals');

    expect($totals['markup_claimed'])->toBe(55.0)
        ->and($totals['markup_received'])->toBe(0.0)
        ->and($totals['markup_claim_pending'])->toBe(55.0);
});

test('an instalment cannot be claimed twice but is claimable again after rejection', function (): void {
    ledgerCase($this->branchA);
    $first = lodgeClaim($this->headOffice, '01.01.2026', '28.02.2026');

    // Overlapping period: only instalment 3 is still unclaimed.
    $second = lodgeClaim($this->headOffice, '01.02.2026', '31.03.2026');
    expect($second->items->first()->installments->pluck('installment_no')->all())->toBe([3])
        ->and((float) $second->total_markup)->toBe(15.0);

    // Everything claimed: nothing left to lodge.
    $this->post(route('aksic-claims.store'), ['claim_date' => '15.04.2026', 'period_from' => '01.01.2026', 'period_to' => '31.03.2026'])
        ->assertSessionHasErrors('period_from');

    $this->post(route('aksic-claims.status', $first), ['status' => 'Rejected', 'status_date' => '16.04.2026']);

    $third = lodgeClaim($this->headOffice, '01.01.2026', '31.03.2026');
    expect($third->items->first()->installments->pluck('installment_no')->all())->toBe([1, 2])
        ->and((float) $third->total_markup)->toBe(40.0);
});

test('repayments go to principal first and the excess to customer share', function (): void {
    $aksic = ledgerCase($this->branchA);
    $this->actingAs($this->headOffice);

    $this->post(route('aksic-ledger.repayments.store', $aksic), ['payment_date' => '01.03.2026', 'amount' => 2500, 'mode' => 'Cash']);
    $this->post(route('aksic-ledger.repayments.store', $aksic), ['payment_date' => '01.04.2026', 'amount' => 700, 'mode' => 'Cheque', 'reference' => 'CHQ-1']);

    $repayments = $aksic->repayments()->orderBy('id')->get();

    expect($repayments->map(fn (AksicRepayment $r) => [(float) $r->principal_amount, (float) $r->customer_share_amount])->all())
        ->toBe([[2500.0, 0.0], [500.0, 200.0]]);

    $totals = $this->get(route('aksic-ledger.show', $aksic))->viewData('totals');
    expect($totals['principal_balance'])->toBe(0.0)->and($totals['customer_paid'])->toBe(200.0);
});

test('repayment entry is validated and needs the record permission', function (): void {
    $aksic = ledgerCase($this->branchA);

    $this->actingAs($this->headOffice)
        ->post(route('aksic-ledger.repayments.store', $aksic), ['payment_date' => 'not a date', 'amount' => 0, 'mode' => 'Barter'])
        ->assertSessionHasErrors(['payment_date', 'amount', 'mode']);

    $viewer = User::factory()->create();
    $viewer->assignRole('region');

    $this->actingAs($viewer)
        ->post(route('aksic-ledger.repayments.store', $aksic), ['payment_date' => '01.03.2026', 'amount' => 100, 'mode' => 'Cash'])
        ->assertForbidden();

    expect($aksic->repayments()->count())->toBe(0);
});

test('only the latest repayment can be deleted', function (): void {
    $aksic = ledgerCase($this->branchA);
    $this->actingAs($this->headOffice);
    $this->post(route('aksic-ledger.repayments.store', $aksic), ['payment_date' => '01.03.2026', 'amount' => 100, 'mode' => 'Cash']);
    $this->post(route('aksic-ledger.repayments.store', $aksic), ['payment_date' => '01.04.2026', 'amount' => 100, 'mode' => 'Cash']);
    [$older, $latest] = $aksic->repayments()->orderBy('id')->get()->all();

    $this->delete(route('aksic-ledger.repayments.destroy', [$aksic, $older]))->assertStatus(422);
    $this->delete(route('aksic-ledger.repayments.destroy', [$aksic, $latest]))->assertRedirect();

    expect($aksic->repayments()->pluck('id')->all())->toBe([$older->id]);
});

test('repayments can be uploaded in bulk from Excel', function (): void {
    config(['aksic.excel_import' => true]);
    $aksic = ledgerCase($this->branchA);

    $spreadsheet = new Spreadsheet;
    $spreadsheet->getActiveSheet()->fromArray([
        ['Application No', 'Payment Date (D.M.Y)', 'Amount', 'Mode', 'Reference', 'Remarks'],
        [$aksic->application_no, '01.03.2026', 3100, 'Cash', 'V-1', null],
        ['UNKNOWN-1', '01.03.2026', 100, 'Cash', null, null],
    ]);
    $path = tempnam(sys_get_temp_dir(), 'rep').'.xlsx';
    (new Xlsx($spreadsheet))->save($path);

    $this->actingAs($this->headOffice)
        ->post(route('aksic-ledger.repayments.import'), ['file' => new UploadedFile($path, 'repayments.xlsx', null, null, true)])
        ->assertSessionHas('success', '1 repayments imported. 1 rows skipped.');

    $repayment = $aksic->repayments()->sole();
    expect((float) $repayment->principal_amount)->toBe(3000.0)
        ->and((float) $repayment->customer_share_amount)->toBe(100.0);
});

test('upcoming, overdue and reconciliation reports respect office scope', function (): void {
    $caseA = ledgerCase($this->branchA);
    $caseB = ledgerCase($this->branchB);
    $claim = lodgeClaim($this->headOffice, '01.01.2026', '31.01.2026');
    $this->post(route('aksic-claims.status', $claim), ['status' => 'Settled', 'status_date' => '20.04.2026']);

    $regionUser = User::factory()->create(['region_id' => $this->regionA->id]);
    $regionUser->assignRole('region');
    $this->actingAs($regionUser);

    $upcoming = $this->get(route('reports.aksic.upcoming-schedule', ['date_from' => '01.03.2026', 'date_to' => '31.03.2026']))->assertOk();
    expect($upcoming->viewData('rows')->pluck('aksic_id')->all())->toBe([$caseA->id])
        ->and((float) $upcoming->viewData('totals')->principal_due)->toBe(1500.0)
        ->and((float) $upcoming->viewData('totals')->markup_claimable)->toBe(15.0);

    $overdue = $this->get(route('reports.aksic.overdue', ['as_of' => '15.04.2026']))->assertOk();
    expect($overdue->viewData('principal')->pluck('id')->all())->toBe([$caseA->id])
        ->and($overdue->viewData('principal_total'))->toBe(3000.0)
        ->and($overdue->viewData('markup')->pluck('installment_no')->all())->toBe([2, 3])
        ->and((float) $overdue->viewData('markup_totals')->markup)->toBe(45.0);

    $reconciliation = $this->get(route('reports.aksic.claim-reconciliation'))->assertOk();
    expect($reconciliation->viewData('cases')->pluck('id')->all())->toBe([$caseA->id])
        ->and((float) $reconciliation->viewData('totals')->claimed)->toBe(10.0)
        ->and((float) $reconciliation->viewData('totals')->settled)->toBe(10.0)
        ->and((float) $reconciliation->viewData('totals')->outstanding)->toBe(0.0);

    $this->get(route('aksic-ledger.show', $caseB))->assertNotFound();
});

test('ledger can be printed and exported', function (): void {
    $aksic = ledgerCase($this->branchA);
    $this->actingAs($this->headOffice);

    $this->get(route('aksic-ledger.print', $aksic))->assertOk()->assertSee('Ledger Statement');

    $csv = $this->get(route('aksic-ledger.export', $aksic))->assertOk()->streamedContent();
    expect($csv)->toContain('Principal Balance')->toContain('Instalment 3');
});

test('a case without a disbursement date is never claimed', function (): void {
    $notDisbursed = ledgerCase($this->branchA);
    $notDisbursed->forceFill(['disbursement_date' => null])->saveQuietly();
    $disbursed = ledgerCase($this->branchA);

    $claim = lodgeClaim($this->headOffice, '01.01.2026', '31.03.2026');

    expect($claim->items->pluck('aksic_id')->all())->toBe([$disbursed->id]);
});
