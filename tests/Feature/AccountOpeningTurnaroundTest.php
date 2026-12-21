<?php

use App\Models\AccountOpeningRequest;
use App\Models\Holiday;
use App\Models\User;
use App\Notifications\TurnaroundDue;
use App\Services\AccountOpeningAnalytics;
use App\Services\TurnaroundReminders;
use App\Support\AccountOpeningTurnaround;
use App\Support\WorkingDays;
use Database\Seeders\BajkAccountOpeningSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\Support\AofActors;

/*
 * Issue #325: the SBP turnaround (2 working days for individuals, 5 for entities), counted in working days (Monday to
 * Friday, less Settings > Holidays) from the branch's submission, with due dates, overdue flags and reminders.
 * 17 Dec 2026 is a Thursday.
 */
beforeEach(function () {
    coreBankingAnswers();
    Storage::fake('public');
    Storage::fake('local');
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(BajkAccountOpeningSeeder::class);
    AofActors::create($this);
    $this->admin = User::where('email', 'superadmin@example.com')->firstOrFail();
});

/** A request decided or waiting, with its turnaround dates set directly. */
function tatAof(object $test, string $status, string $dueOn, ?string $decidedOn = null): AccountOpeningRequest
{
    return AccountOpeningRequest::create([
        'request_number' => 'T-'.fake()->unique()->numerify('######'),
        'aof_form_type' => AccountOpeningRequest::FORM_INDIVIDUAL,
        'form_edition' => AccountOpeningRequest::EDITION_NEW,
        'branch_id' => $test->branch->id,
        'request_date' => '2026-12-14',
        'status' => $status,
        'submitted_at' => '2026-12-14 10:00:00',
        'due_on' => $dueOn,
        'approved_at' => $status === 'approved' ? $decidedOn.' 12:00:00' : null,
        'rejected_at' => $status === 'declined' ? $decidedOn.' 12:00:00' : null,
    ]);
}

test('working days skip weekends and the holidays in Settings', function () {
    Holiday::factory()->create(['date' => '2026-12-21', 'name' => 'Test holiday']);
    $days = new WorkingDays;

    expect($days->add(Carbon::parse('2026-12-17 15:30'), 2)->toDateString())->toBe('2026-12-22') // Fri, (weekend), (Mon holiday), Tue
        ->and($days->add(Carbon::parse('2026-12-19'), 1)->toDateString())->toBe('2026-12-22')        // from a Saturday
        ->and($days->between(Carbon::parse('2026-12-17'), Carbon::parse('2026-12-23')))->toBe(3)     // Fri, Tue, Wed
        ->and($days->between(Carbon::parse('2026-12-23'), Carbon::parse('2026-12-17')))->toBe(0)
        ->and($days->isWorkingDay(Carbon::parse('2026-12-21')))->toBeFalse()
        ->and($days->isWorkingDay(Carbon::parse('2026-12-26')))->toBeFalse()
        ->and($days->secondsBetween(Carbon::parse('2026-12-18 18:00'), Carbon::parse('2026-12-22 06:00')))->toBe(12 * 3600) // Fri 6 h, (weekend, Mon holiday), Tue 6 h
        ->and($days->secondsBetween(Carbon::parse('2026-12-22 06:00'), Carbon::parse('2026-12-18 18:00')))->toBe(0);
});

test('the request page splits the turnaround by stage, in working time only', function () {
    $this->travelTo(Carbon::parse('2026-12-17 10:00', 'Asia/Karachi')->utc()); // Thursday: due end of Monday 21st
    $request = completeAof($this, $this->maker);
    submitAs($this, $this->maker, $request);

    $this->travelTo(Carbon::parse('2026-12-18 10:00', 'Asia/Karachi')->utc());
    AofActors::act($request, $this->checker, 'approve');  // a day with the branch checker

    $this->travelTo(Carbon::parse('2026-12-21 10:00', 'Asia/Karachi')->utc());  // the weekend does not count against the desk
    $page = actAs($this, $this->checker)->get(route('account-openings.show', $request))->assertSee('data-tat-stages', false);
    $breakdown = (new AccountOpeningTurnaround)->stageBreakdown($request->fresh());

    expect(array_column($breakdown['stages'], 'seconds', 'key'))->toBe(['branch_check' => 86400, 'desk_review' => 86400])
        ->and($breakdown['allowance'])->toBe(62 * 3600)  // Thu from 10:00, Fri, Mon
        ->and($breakdown['running'])->toBeTrue();
    $page->assertSee('2 days of 2 days 14 h working time used (77%)')
        ->assertSeeInOrder(['data-tat-stage="branch_check"', '1 day', '39%', 'data-tat-stage="desk_review"', '1 day', '39%'], false);

    $declined = completeAof($this, $this->maker);
    submitAs($this, $this->maker, $declined);
    $this->travelTo(Carbon::parse('2026-12-22 10:00', 'Asia/Karachi')->utc());
    $declined = AofActors::act($declined, $this->checker, 'decline', ['reason' => 'Customer withdrew']);
    $this->travelTo(Carbon::parse('2026-12-28 10:00', 'Asia/Karachi')->utc()); // the clock stopped at the decision; "Declined" is not a stage of it

    expect(array_column((new AccountOpeningTurnaround)->stageBreakdown($declined)['stages'], 'seconds', 'key'))
        ->toBe(['branch_check' => 86400]);
});

test('no turnaround breakdown before the branch submits', function () {
    $request = completeAof($this, $this->maker);

    expect((new AccountOpeningTurnaround)->stageBreakdown($request))->toBeNull();
    actAs($this, $this->maker)->get(route('account-openings.show', $request))->assertDontSee('data-tat-stages', false);
});

test('the limits are 2 and 5 working days and never above the SBP limit', function () {
    $turnaround = new AccountOpeningTurnaround;

    expect($turnaround->dueOn(AccountOpeningRequest::FORM_INDIVIDUAL, Carbon::parse('2026-12-17'))->toDateString())->toBe('2026-12-21')
        ->and($turnaround->dueOn(AccountOpeningRequest::FORM_ENTITY, Carbon::parse('2026-12-17'))->toDateString())->toBe('2026-12-24');

    config(['account_opening.turnaround_working_days' => ['individual_joint_sole' => 9, 'entity' => 1]]);

    expect(AccountOpeningTurnaround::limitFor(AccountOpeningRequest::FORM_INDIVIDUAL))->toBe(2)
        ->and(AccountOpeningTurnaround::limitFor(AccountOpeningRequest::FORM_ENTITY))->toBe(1);
});

test('submitting starts the clock: the due date is stored and the request turns overdue after it', function () {
    $this->travelTo(Carbon::parse('2026-12-17 10:00'));
    $request = completeAof($this, $this->maker);
    submitAs($this, $this->maker, $request);

    expect($request->fresh()->due_on->toDateString())->toBe('2026-12-21');

    $this->travelTo(Carbon::parse('2026-12-21 09:00'));
    $dueToday = actAs($this, $this->checker)->get(route('account-openings.index', ['filter' => ['tat' => 'due_today']]));
    expect($dueToday->viewData('accountOpeningRequests')->pluck('id')->all())->toBe([$request->id]);
    $dueToday->assertSee('Due today');

    $this->travelTo(Carbon::parse('2026-12-22 09:00'));
    $overdue = actAs($this, $this->checker)->get(route('account-openings.index', ['filter' => ['tat' => 'overdue']]));
    expect($overdue->viewData('accountOpeningRequests')->pluck('id')->all())->toBe([$request->id])
        ->and(collect(actAs($this, $this->manager)->get(route('account-openings.index'))->viewData('quickViews'))->firstWhere('key', 'overdue')['count'])->toBe(1);
    $overdue->assertSee('Overdue by 1 working day');

    actAs($this, $this->checker)->get(route('account-openings.show', $request))->assertSee('data-tat-detail', false)
        ->assertSee('TAT: due <b>21-12-2026</b> · 3 of 2 working days used', false);
});

test('a request back with the inputter after a return has no running clock', function () {
    $this->travelTo(Carbon::parse('2026-12-17 10:00'));
    $request = completeAof($this, $this->maker);
    submitAs($this, $this->maker, $request);
    AofActors::act($request, $this->checker, 'return', ['reason' => 'CNIC copy is not attested']);

    $this->travelTo(Carbon::parse('2026-12-23 09:00'));

    expect(AccountOpeningRequest::query()->overdue()->count())->toBe(0)
        ->and((new AccountOpeningTurnaround)->state($request->fresh()))->toBeNull();
});

test('analytics shows the share decided within TAT and what is overdue now', function () {
    $this->travelTo(Carbon::parse('2026-12-23 09:00'));
    tatAof($this, 'approved', '2026-12-16', '2026-12-16');   // on the due date: within
    tatAof($this, 'declined', '2026-12-16', '2026-12-21');   // Thu, Fri, Mon: 3 working days late
    tatAof($this, 'under_review', '2026-12-21');             // overdue by 2
    tatAof($this, 'submitted', '2026-12-23');                // due today

    $data = app(AccountOpeningAnalytics::class)->build($this->admin, AccountOpeningRequest::EDITION_NEW, []);

    expect($data['kpis']['within_tat_rate'])->toBe(50)
        ->and($data['kpis']['overdue_now'])->toBe(1)
        ->and($data['kpis']['due_today'])->toBe(1)
        ->and(array_combine($data['tat_decided']['labels'], $data['tat_decided']['values']))->toBe(['Within TAT' => 1, '1-2 days late' => 0, '3+ days late' => 1])
        ->and(array_combine($data['tat_waiting']['labels'], $data['tat_waiting']['values']))->toBe(['Due later' => 0, 'Due today' => 1, 'Overdue 1-2 days' => 1, 'Overdue 3+ days' => 0])
        ->and($data['branches'][0]['within_tat_rate'])->toBe(50);
});

test('on the due date the reviewers and the desk managers are told once, from the first page visit of the day', function () {
    $this->travelTo(Carbon::parse('2026-12-17 10:00'));
    $request = completeAof($this, $this->maker);
    submitAs($this, $this->maker, $request);

    $this->travelTo(Carbon::parse('2026-12-21 09:00'));
    actAs($this, $this->maker)->get(route('dashboard'));
    actAs($this, $this->officer)->get(route('dashboard'));

    $told = fn (User $user): int => $user->notifications()->where('type', TurnaroundDue::class)->count();

    expect($told($this->checker))->toBe(1)
        ->and($told($this->manager))->toBe(1)
        ->and($told($this->maker))->toBe(0)
        ->and($this->checker->notifications()->first()->data['request_number'])->toBe($request->request_number)
        ->and(app(TurnaroundReminders::class)->sendDueToday())->toBe(0); // never twice for the same due date
});

test('no reminders go out on a weekend or a holiday', function () {
    $this->travelTo(Carbon::parse('2026-12-17 10:00'));
    $request = completeAof($this, $this->maker);
    submitAs($this, $this->maker, $request);
    $request->forceFill(['due_on' => '2026-12-19'])->save(); // a Saturday

    expect(app(TurnaroundReminders::class)->sendDueToday(Carbon::parse('2026-12-19')))->toBe(0);
});

test('holidays are kept in Settings by those allowed to', function () {
    actAs($this, $this->admin)->post(route('settings.holidays.store'), ['date' => '2026-12-25', 'name' => 'Quaid-e-Azam Day'])
        ->assertRedirect(route('settings.holidays.index', ['year' => 2026]));
    expect(Holiday::query()->whereDate('date', '2026-12-25')->value('name'))->toBe('Quaid-e-Azam Day');

    actAs($this, $this->admin)->post(route('settings.holidays.store'), ['date' => '2026-12-25', 'name' => 'Again'])
        ->assertSessionHasErrors(['date' => 'A holiday is already entered on this date.']);

    actAs($this, $this->admin)->get(route('settings.holidays.index', ['year' => 2026]))->assertSuccessful()->assertSee('Quaid-e-Azam Day')
        ->assertSee('data-holiday-calendar', false)
        ->assertSee('title="Quaid-e-Azam Day" data-holiday-day="2026-12-25"', false)
        ->assertSee(e(route('settings.holidays.index', ['year' => 2026, 'date' => '2026-12-24'])).'#add-holiday', false) // a working day links to Add
        ->assertDontSee(e(route('settings.holidays.index', ['year' => 2026, 'date' => '2026-12-26'])), false);          // a Saturday does not

    actAs($this, $this->admin)->get(route('settings.holidays.index', ['year' => 2026, 'date' => '2026-12-24']))
        ->assertSee('value="2026-12-24"', false)
        ->assertSee('autofocus', false); // the name is next to type once a day is picked

    $this->travelTo(Carbon::parse('2026-12-15'));
    actAs($this, $this->admin)->get(route('settings.holidays.index', ['year' => 2026]))
        ->assertSeeInOrder(['Next holiday', 'Quaid-e-Azam Day', 'Fri 25 Dec 2026 · in 10 days']);
    $this->travelBack();
    actAs($this, $this->maker)->get(route('settings.holidays.index'))->assertForbidden();
    actAs($this, $this->maker)->post(route('settings.holidays.store'), ['date' => '2026-12-28', 'name' => 'Not allowed'])->assertForbidden();
});
