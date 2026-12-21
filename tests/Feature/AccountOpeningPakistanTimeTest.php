<?php

use App\Models\AccountOpeningRequest;
use App\Services\AccountOpeningAnalytics;
use App\Services\AccountOpeningWorkflow;
use App\Support\BankTime;
use Database\Seeders\BajkAccountOpeningSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\Support\AofActors;

/*
 * Issue #341: times are stored in UTC but shown, and counted in days, on Pakistan time (UTC+5). The clock here is
 * 22 Dec 2026 (a Tuesday) 01:30 in Pakistan, which is still 21 Dec 20:30 in UTC.
 */
beforeEach(function (): void {
    coreBankingAnswers();
    Storage::fake('public');
    Storage::fake('local');
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(BajkAccountOpeningSeeder::class);
    AofActors::create($this);
    $this->travelTo(Carbon::parse('2026-12-22 01:30', 'Asia/Karachi')->utc());
});

test('a form submitted after midnight has the Pakistani date, time and due date', function (): void {
    $request = completeAof($this, $this->maker);
    submitAs($this, $this->maker, $request);
    $request->refresh();

    expect($request->submitted_at->toDateTimeString())->toBe('2026-12-21 20:30:00') // stored in UTC as before
        ->and($request->due_on->toDateString())->toBe('2026-12-24');

    actAs($this, $this->checker)->get(route('account-openings.show', $request))->assertOk()
        ->assertSee('22-12-2026 01:30')->assertSee('24-12-2026')->assertDontSee('21-12-2026 20:30');
    actAs($this, $this->checker)->get(route('account-openings.print', $request))->assertOk()
        ->assertSee('Printed 22-12-2026 01:30');
});

test('the old form prints the Pakistani time', function (): void {
    $request = completeOldAof($this, $this->maker);

    actAs($this, $this->maker)->get(route('account-openings.print', $request))->assertOk()->assertSee('Printed 22-12-2026 01:30');
});

test('a declined form shows the Pakistani time on the list', function (): void {
    $request = completeAof($this, $this->maker);
    app(AccountOpeningWorkflow::class)->submit($request, $this->maker);
    AofActors::act($request, $this->checker, 'decline', ['reason' => 'Customer withdrew the request']);

    actAs($this, $this->checker)->get(route('account-openings.index', ['filter' => ['where' => 'declined']]))->assertOk()
        ->assertSee('Branch checker · 22-12-2026 01:30');
});

test('dates signed for the bank are the Pakistani date', function (): void {
    $request = AofActors::pushed($this, completeAof($this, $this->maker));

    expect($request->checked_on->toDateString())->toBe('2026-12-22')->and($request->authorized_on->toDateString())->toBe('2026-12-22');
});

test('the form date can be today in Pakistan but not tomorrow', function (string $date, bool $accepted): void {
    $response = actAs($this, $this->maker)->post(route('account-openings.store'), [
        'form_edition' => 'old', 'branch_id' => $this->branch->id, 'request_date' => $date,
    ]);

    $accepted ? $response->assertSessionHasNoErrors() : $response->assertSessionHasErrors(['request_date' => 'The date cannot be in the future.']);
})->with(['today' => ['2026-12-22', true], 'tomorrow' => ['2026-12-23', false]]);

test('a due date passes at midnight in Pakistan, not five hours later', function (): void {
    $dueOn = fn (string $date) => AccountOpeningRequest::create([
        'request_number' => 'T-'.$date, 'aof_form_type' => AccountOpeningRequest::FORM_INDIVIDUAL, 'form_edition' => 'new',
        'branch_id' => $this->branch->id, 'request_date' => '2026-12-17', 'status' => 'submitted', 'submitted_at' => '2026-12-17 10:00:00', 'due_on' => $date,
    ]);
    $late = $dueOn('2026-12-21');
    $today = $dueOn('2026-12-22');

    expect(AccountOpeningRequest::query()->overdue()->pluck('id')->all())->toBe([$late->id])
        ->and(AccountOpeningRequest::query()->dueToday()->pluck('id')->all())->toBe([$today->id]);
});

test('the inbox date filter follows the Pakistani day', function (): void {
    $request = completeAof($this, $this->maker);
    submitAs($this, $this->maker, $request);
    $on = fn (string $date) => actAs($this, $this->checker)->get(route('account-openings.inbox', ['from' => $date, 'to' => $date]))->assertOk();

    $on('2026-12-22')->assertSee($request->request_number);
    $on('2026-12-21')->assertDontSee($request->request_number);
});

test('the activity chart counts a form in the hour and weekday it was started in Pakistan', function (): void {
    $this->travelTo(Carbon::parse('2026-12-22 14:10', 'Asia/Karachi')->utc());
    completeAof($this, $this->maker);

    $weekday = collect(app(AccountOpeningAnalytics::class)->build($this->maker, 'new', [])['weekday'])->keyBy('name');

    expect(collect($weekday['Tue']['data'])->firstWhere('x', '14:00')['y'])->toBe(1);
});

test('a plain date stays the same day, a stored time moves to the Pakistani day', function (): void {
    expect(BankTime::date(Carbon::parse('2026-12-21'))->toDateString())->toBe('2026-12-21')
        ->and(BankTime::date(Carbon::parse('2026-12-21 18:59:59'))->toDateString())->toBe('2026-12-21')
        ->and(BankTime::date(Carbon::parse('2026-12-21 19:00:00'))->toDateString())->toBe('2026-12-22')
        ->and(BankTime::startOfDay('2026-12-22')->toDateTimeString())->toBe('2026-12-21 19:00:00');
});
