<?php

use App\Models\Aksic;
use App\Models\AksicRule;
use App\Models\Branch;
use App\Models\District;
use App\Models\Region;
use App\Models\User;
use App\Services\AksicBudgetService;
use App\Support\AksicReports;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/*
 * Reports -> AKSIC -> Mark-up Quota & Utilisation pack (issue #236).
 *
 * Two regions, one district each: North (60% population) and South (40%),
 * budget Rs 1,000,000 -> quotas 600,000 / 400,000; categories 48/48/2/2,
 * fresh/existing 75/25.
 */
beforeEach(function (): void {
    foreach (['view reports', 'view all aksic cases'] as $permission) {
        Permission::firstOrCreate(['name' => $permission]);
    }

    $this->north = Region::create(['name' => 'North']);
    $this->south = Region::create(['name' => 'South']);

    foreach (['north' => 60, 'south' => 40] as $key => $population) {
        $district = District::factory()->create(['region_id' => $this->{$key}->id, 'name' => ucfirst($key).' District']);
        $this->{$key.'District'} = $district;
        $this->{$key.'Branch'} = Branch::factory()->create(['region_id' => $this->{$key}->id, 'district_id' => $district->id]);
        AksicRule::create([
            'district_id' => $district->id, 'district_name' => $district->name, 'population_percentage' => $population,
            'proposed_beneficiaries' => 100, 'male_percentage' => 48, 'female_percentage' => 48,
            'special_person_percentage' => 2, 'transgender_percentage' => 2,
            'requires_site_visit' => false, 'requires_business_nature' => false, 'is_active' => true,
        ]);
    }

    app(AksicBudgetService::class)->create([
        'title' => 'Markup budget', 'total_amount' => 1000000,
        'existing_business_percentage' => 25, 'new_business_percentage' => 75, 'enforcement' => 'report',
    ], true);

    $case = fn (string $key, array $attributes): Aksic => Aksic::factory()->create($attributes + [
        'district_id' => $this->{$key.'District'}->id,
        'branch_id' => $this->{$key.'Branch'}->id,
    ]);

    // Disbursed and approved: mark-up comes from the ledger total.
    $case('north', ['quota' => 'Male', 'business_type' => 'New', 'status' => 'Approved', 'disbursement_date' => '2026-06-10', 'total_interest' => 300000]);
    $case('north', ['quota' => 'Male', 'business_type' => 'Existing', 'status' => 'Approved', 'disbursement_date' => '2026-06-10', 'total_interest' => 20000]);
    $case('south', ['quota' => 'Female', 'business_type' => 'Existing', 'status' => 'Approved', 'disbursement_date' => '2026-07-01', 'total_interest' => 50000]);
    $case('south', ['quota' => 'Disabled', 'business_type' => 'New', 'status' => 'Approved', 'disbursement_date' => '2026-07-01', 'total_interest' => 4000]);
    // Pipeline: consent received, not disbursed -> principal x rate x ledger factor.
    $case('south', ['quota' => 'Female', 'business_type' => 'New', 'disbursement_date' => null, 'consent_entry' => 'Yes', 'consent_date' => '2026-11-01',
        'principal_amount' => 500000, 'tenure' => 36, 'kibor_rate' => 11, 'spread_rate' => 2]);
    // Neither disbursed nor consented -> not utilised.
    $case('north', ['quota' => 'Male', 'business_type' => 'New', 'disbursement_date' => null, 'consent_entry' => 'No', 'total_interest' => null]);

    // Ledger factor = disbursed ledger mark-up / sum(principal x rate): 374,000 / (4 x 1,000,000 x 14.04%).
    $this->ledgerFactor = 374000 / (4 * 1000000 * 0.1404);
    $this->pipelineMarkup = 500000 * 0.13 * $this->ledgerFactor;

    $this->user = User::factory()->create();
    $this->user->givePermissionTo(['view all aksic cases', ...AksicReports::permissions()]);
});

function markupReport(User $user, array $filter = [], string $key = 'quota-utilisation'): array
{
    return test()->actingAs($user)
        ->get(route(AksicReports::route($key), ['filter' => $filter + ['as_on' => '30.11.2026']]))
        ->assertOk()
        ->viewData('report');
}

test('quota maths, region subtotals and grand total reconcile across reports', function (): void {
    $report = markupReport($this->user);
    [$north, $south] = $report['regions'];

    expect($north['totals']['quota'])->toEqualWithDelta(600000, 0.01)
        ->and($north['totals']['utilised'])->toEqualWithDelta(320000, 0.01)
        ->and($north['districts'][0]['categories']['male']['quota'])->toEqualWithDelta(288000, 0.01)
        ->and($north['districts'][0]['categories']['special']['quota'])->toEqualWithDelta(12000, 0.01)
        ->and($south['totals']['quota'])->toEqualWithDelta(400000, 0.01)
        ->and($south['totals']['utilised'])->toEqualWithDelta(54000 + $this->pipelineMarkup, 0.01)
        ->and($south['totals']['categories']['female']['utilised'])->toEqualWithDelta(50000 + $this->pipelineMarkup, 0.01);

    $grand = $report['totals'];
    $categoryUtilised = collect($grand['categories'])->sum('utilised');
    $categoryQuota = collect($grand['categories'])->sum('quota');

    // Report 1 grand total = report 2 / report 5 category total.
    expect($grand['quota'])->toEqualWithDelta(1000000, 0.01)
        ->and($grand['utilised'])->toEqualWithDelta(374000 + $this->pipelineMarkup, 0.01)
        ->and($categoryUtilised)->toEqualWithDelta($grand['utilised'], 0.01)
        ->and($categoryQuota)->toEqualWithDelta($grand['quota'], 0.01);

    // North male is over-utilised: remaining shows negative.
    expect($north['districts'][0]['categories']['male']['quota'] - $north['districts'][0]['categories']['male']['utilised'])->toBeLessThan(0);
});

test('fresh and existing split follows business nature and the budget shares', function (): void {
    $male = markupReport($this->user)['totals']['categories']['male'];

    expect($male['fresh_quota'])->toEqualWithDelta(480000 * 0.75, 0.01)
        ->and($male['existing_quota'])->toEqualWithDelta(480000 * 0.25, 0.01)
        ->and($male['fresh_utilised'])->toEqualWithDelta(300000, 0.01)
        ->and($male['existing_utilised'])->toEqualWithDelta(20000, 0.01);
});

test('undisbursed summary splits principal and rates', function (): void {
    $report = markupReport($this->user);
    $summary = $report['undisbursed'];

    expect($report['totals']['undisbursed_cases'])->toBe(1)
        ->and($report['totals']['undisbursed_amount'])->toEqualWithDelta(500000, 0.01)
        ->and($summary['disbursed']['cases'])->toBe(4)
        ->and($summary['undisbursed']['principal'])->toEqualWithDelta(500000, 0.01)
        ->and($summary['undisbursed']['rate'])->toEqualWithDelta(13.0, 0.0001)
        ->and($summary['ledger_factor'])->toEqualWithDelta($this->ledgerFactor, 0.000001)
        ->and($summary['undisbursed']['markup'])->toEqualWithDelta($this->pipelineMarkup, 0.01)
        ->and($summary['total']['principal'])->toEqualWithDelta($summary['disbursed']['principal'] + 500000, 0.01);
});

test('a case disbursed after the as-on date is not yet utilised', function (): void {
    $report = markupReport($this->user, ['as_on' => '15.06.2026']);

    // Only the two North cases were disbursed by 15.06.2026; the consent of 01.11.2026 is later too.
    expect($report['totals']['utilised'])->toEqualWithDelta(320000, 0.01);
});

test('region office sees only its own region', function (): void {
    $regionUser = User::factory()->create(['region_id' => $this->south->id]);
    $regionUser->givePermissionTo('view aksic quota utilisation report');

    $report = markupReport($regionUser);

    // The ledger factor comes from the cases the user can see: 54,000 / (2 x 1,000,000 x 14.04%).
    $pipelineMarkup = 500000 * 0.13 * 54000 / (2 * 1000000 * 0.1404);

    expect($report['regions'])->toHaveCount(1)
        ->and($report['regions'][0]['name'])->toBe('South')
        ->and($report['totals']['utilised'])->toEqualWithDelta(54000 + $pipelineMarkup, 0.01);
});

test('each report has its own page, pdf and excel export', function (string $key, string $expected): void {
    $filter = ['filter' => ['as_on' => '30.11.2026']];

    $this->actingAs($this->user)->get(route(AksicReports::route($key), $filter))
        ->assertOk()
        ->assertSee('Position as on 30.11.2026')
        ->assertSee('Amounts in Rupees')
        ->assertSee($expected, false);

    $this->actingAs($this->user)->get(route(AksicReports::route($key).'.export', ['format' => 'pdf'] + $filter))
        ->assertOk()->assertHeader('content-type', 'application/pdf');

    $this->actingAs($this->user)->get(route(AksicReports::route($key).'.export', ['format' => 'xlsx'] + $filter))
        ->assertOk()->assertDownload('aksic-'.$key.'-2026-11-30.xlsx');
})->with([
    ['quota-utilisation', 'Quota Utilisation by Region &amp; District'],
    ['category-utilisation', 'NORTH REGION — TOTAL BY CATEGORY'],
    ['fresh-existing', 'Fresh (75%) vs Existing (25%)'],
    ['disabled-transgender', '25/75 split not applicable'],
    ['grand-total', 'GRAND TOTAL &mdash; ALL CATEGORIES'],
    ['undisbursed-summary', 'ledger factor'],
    ['principal-utilisation', 'PRINCIPAL (LENDING)'],
    ['principal-category', 'PRINCIPAL (LENDING) — District-wise'],
    ['principal-fresh-existing', 'PRINCIPAL (LENDING) — Fresh'],
    ['consent-awaited', 'Consent-Awaited Cases'],
]);

test('principal reports split the lending programme by district and count principal', function (): void {
    config(['aksic.principal_programme_size' => 10000000]);

    $report = test()->actingAs($this->user)
        ->get(route(AksicReports::route('principal-utilisation'), ['filter' => ['as_on' => '30.11.2026']]))
        ->assertOk()->assertSee('Prog Size (Tent)')
        ->viewData('report');

    // Programme Rs 10m over the budget of Rs 1m: North 60%, South 40%.
    expect($report['totals']['quota'])->toEqualWithDelta(10000000, 1000)
        ->and($report['regions'][0]['districts'][0]['quota'])->toEqualWithDelta(6000000, 1000);
});

test('consent-awaited cases are counted as utilised and listed separately when the switch is on', function (): void {
    $without = markupReport($this->user);
    config(['aksic.count_consent_awaited' => true]);
    $with = markupReport($this->user, [], 'consent-awaited');

    expect($with['awaiting']['cases'])->toBe(1)
        ->and($with['totals']['utilised'])->toBeGreaterThan($without['totals']['utilised'])
        ->and($with['totals']['undisbursed_cases'])->toBe($without['totals']['undisbursed_cases']);
});

test('each report needs its own permission', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo('view aksic grand total report');

    $this->actingAs($user)->get(route(AksicReports::route('grand-total')))->assertOk();
    $this->actingAs($user)->get(route(AksicReports::route('quota-utilisation')))->assertForbidden();
    $this->actingAs($user)->get(route(AksicReports::route('quota-utilisation').'.export', ['format' => 'pdf']))->assertForbidden();
    $this->actingAs(User::factory()->create())->get(route(AksicReports::route('grand-total')))->assertForbidden();
});

test('the hub shows a card only for the reports the user may open', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo(['view aksic grand total report', 'view aksic overdue report']);

    $this->actingAs($user)->get(route('reports.index'))
        ->assertOk()
        ->assertSee(route(AksicReports::route('grand-total')))
        ->assertSee(route(AksicReports::route('overdue')))
        ->assertDontSee(route(AksicReports::route('quota-utilisation')))
        ->assertDontSee(route(AksicReports::route('rules-loans')));

    $this->actingAs($user)->get(route('reports.aksic.index'))->assertRedirect(route('reports.index'));
});

test('region and district filters narrow the rows, category and nature narrow quota and utilisation', function (): void {
    $south = markupReport($this->user, ['region_id' => $this->south->id]);
    expect($south['regions'])->toHaveCount(1)
        ->and($south['regions'][0]['name'])->toBe('South')
        ->and($south['totals']['quota'])->toEqualWithDelta(400000, 0.01);

    $north = markupReport($this->user, ['district_id' => $this->northDistrict->id]);
    expect($north['totals']['utilised'])->toEqualWithDelta(320000, 0.01);

    // Male only: quota = 48% of each district, utilised = male cases only.
    $male = markupReport($this->user, ['category' => 'male']);
    expect($male['totals']['quota'])->toEqualWithDelta(480000, 0.01)
        ->and($male['totals']['utilised'])->toEqualWithDelta(320000, 0.01);

    // Existing business only: quota = 25% share, utilised = existing cases only.
    $existing = markupReport($this->user, ['nature' => 'existing']);
    expect($existing['totals']['quota'])->toEqualWithDelta(250000, 0.01)
        ->and($existing['totals']['utilised'])->toEqualWithDelta(70000, 0.01);

    // The ledger factor is worked out before filtering, so estimates stay the same.
    expect(markupReport($this->user, ['branch_id' => $this->southBranch->id])['undisbursed']['ledger_factor'])
        ->toEqualWithDelta($this->ledgerFactor, 0.000001);
});

test('a filter that does not apply to a report is ignored', function (): void {
    // Report 3 is the male / female fresh vs existing split: a category filter would empty it.
    $report = markupReport($this->user, ['category' => 'transgender'], 'fresh-existing');

    expect($report['totals']['quota'])->toEqualWithDelta(1000000, 0.01);
});

test('old report addresses redirect to the new pages', function (): void {
    $this->actingAs($this->user)->get('/reports/aksic-markup')->assertRedirect(route('reports.aksic.index'));
    $this->actingAs($this->user)->get('/reports/aksic-rules-report')->assertRedirect(route(AksicReports::route('rules-loans')));
    $this->actingAs($this->user)->get('/workspace/aksic-ledger/overdue')->assertRedirect(route(AksicReports::route('overdue')));
});

test('the migration gives each report permission to the roles that could already open it', function (): void {
    $reports = Role::create(['name' => 'reports-desk'])->givePermissionTo('view reports');
    Permission::firstOrCreate(['name' => 'view aksics']);
    Permission::firstOrCreate(['name' => 'view aksic claims']);
    $cases = Role::create(['name' => 'case-desk'])->givePermissionTo('view aksics');
    $claims = Role::create(['name' => 'claims-desk'])->givePermissionTo(['view aksics', 'view aksic claims']);

    (require database_path('migrations/2026_11_30_103353_add_aksic_report_permissions.php'))->up();

    expect($reports->fresh()->hasPermissionTo('view aksic quota utilisation report'))->toBeTrue()
        ->and($reports->fresh()->hasPermissionTo('view aksic rules report'))->toBeTrue()
        ->and($reports->fresh()->hasPermissionTo('view aksic overdue report'))->toBeFalse()
        ->and($cases->fresh()->hasPermissionTo('view aksic overdue report'))->toBeTrue()
        ->and($cases->fresh()->hasPermissionTo('view aksic claim reconciliation report'))->toBeFalse()
        ->and($claims->fresh()->hasPermissionTo('view aksic claim reconciliation report'))->toBeTrue()
        ->and(Permission::whereIn('name', AksicReports::permissions())->count())->toBe(count(AksicReports::REPORTS));
});
