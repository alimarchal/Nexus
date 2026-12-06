<?php

use App\Models\AccountOpeningRequest;
use App\Models\Designation;
use App\Models\RiskCategory;
use App\Models\User;
use App\Services\AccountOpeningWorkflow;
use App\Services\Workflow\ObservationService;
use App\Services\Workflow\Subjects\AccountOpeningSubject;
use Database\Seeders\BajkAccountOpeningSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Storage;
use Tests\Support\AofActors;

beforeEach(function (): void {
    coreBankingAnswers();
    Storage::fake('public');
    Storage::fake('local');
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(BajkAccountOpeningSeeder::class);
    AofActors::create($this);
    $this->workflow = app(AccountOpeningWorkflow::class);
});

/** The case at the desk, picked by the officer. */
function screensPicked(object $test): AccountOpeningRequest
{
    $request = AofActors::toDesk($test, completeAof($test, $test->maker));
    $test->workflow->engine()->pick($test->workflow->instance($request), $test->officer);

    return $request->fresh();
}

test('the maker sees Submit and nothing else', function (): void {
    $request = completeAof($this, $this->maker);

    actAs($this, $this->maker)->get(route('account-openings.show', $request))->assertOk()
        ->assertSee('data-action="submit"', false)
        ->assertDontSee('data-action="approve"', false)
        ->assertDontSee('data-action="return"', false)
        ->assertDontSee('data-action="decline"', false)
        ->assertDontSee('data-action="pick"', false)
        ->assertDontSee('data-raise-observation', false);
});

test('the checker sees Approve, Return, Decline', function (): void {
    $request = completeAof($this, $this->maker);
    $this->workflow->submit($request->fresh(), $this->maker);

    actAs($this, $this->checker)->get(route('account-openings.show', $request))->assertOk()
        ->assertSee('data-action="approve"', false)
        ->assertSee('data-action="return"', false)
        ->assertSee('data-action="decline"', false)
        ->assertDontSee('data-action="submit"', false);

    actAs($this, $this->maker)->get(route('account-openings.show', $request))->assertOk()
        ->assertDontSee('data-action="approve"', false)
        ->assertSee('data-maker-locked', false);
});

test('a desk officer sees Pick before acting', function (): void {
    $request = AofActors::toDesk($this, completeAof($this, $this->maker));

    actAs($this, $this->officer)->get(route('account-openings.show', $request))->assertOk()
        ->assertSee('data-action="pick"', false)
        ->assertDontSee('data-action="approve"', false)
        ->assertDontSee('data-risk-form', false)
        ->assertDontSee('data-raise-observation', false);

    actAs($this, $this->officer)->post(route('account-openings.workflow.pick', $request))->assertSessionHas('success');

    actAs($this, $this->officer)->get(route('account-openings.show', $request))->assertOk()
        ->assertDontSee('data-action="pick"', false)
        ->assertSee('data-action="approve"', false)
        ->assertSee('data-action="observe"', false)
        ->assertSee('data-risk-form', false)
        ->assertSee('data-raise-observation', false);

    actAs($this, $this->officerTwo)->get(route('account-openings.show', $request))->assertOk()
        ->assertDontSee('data-action="pick"', false)
        ->assertDontSee('data-action="approve"', false)
        ->assertSee('Held by <b>Desk Officer</b>', false);
});

test('the timeline shows the name the actor had then', function (): void {
    $this->checker->update(['designation_id' => Designation::query()->create(['name' => 'Branch Manager OG-I'])->id]);
    $request = AofActors::toDesk($this, completeAof($this, $this->maker));
    $this->checker->update(['name' => 'Renamed Later']);

    actAs($this, $this->maker)->get(route('account-openings.show', $request))->assertOk()
        ->assertSee('data-timeline-event="transition"', false)
        ->assertSee('Branch Manager (Branch Manager OG-I, '.$this->branch->code, false)
        ->assertDontSee('Renamed Later');
});

test('the timeline keeps the earlier history from before the workflow', function (): void {
    $request = completeAof($this, $this->maker);
    $request->histories()->create(['event' => 'verified', 'user_id' => $this->checker->id, 'note' => 'Checked under the old flow.']);

    actAs($this, $this->maker)->get(route('account-openings.show', $request))->assertOk()
        ->assertSee('data-earlier-history', false)
        ->assertSee('Checked under the old flow.');
});

test('the request page lists observations with their answers, and the branch can answer them', function (): void {
    $request = screensPicked($this);
    app(AccountOpeningSubject::class)->setRiskCategory($request, $this->officer, RiskCategory::query()->where('code', 'LOW')->sole());
    $observations = app(ObservationService::class);
    $observations->raise($this->workflow->instance($request), $this->officer, ['field_key' => 'contacts.mobile', 'field_label' => 'Mobile', 'section' => 'Identification', 'body' => 'Mobile number is missing']);
    $observations->raise($this->workflow->instance($request), $this->officer, ['body' => 'Private until sent']);

    actAs($this, $this->checker)->get(route('account-openings.show', $request))->assertOk()
        ->assertDontSee('Mobile number is missing');

    $request = AofActors::act($request, $this->officer, 'observe', ['reason' => 'Please answer the observations.']);

    actAs($this, $this->checker)->get(route('account-openings.show', $request))->assertOk()
        ->assertSee('data-observations', false)
        ->assertSee('Mobile number is missing')
        ->assertSee('data-observation-reply-form', false)
        ->assertDontSee('data-observation-close', false);

    $observation = $observations->visibleTo($this->workflow->instance($request), $this->checker)->first();
    actAs($this, $this->checker)->post(route('account-openings.observations.reply', [$request, $observation->id]), ['body' => 'Added the mobile number.'])->assertSessionHas('success');

    actAs($this, $this->officer)->get(route('account-openings.show', $request))->assertOk()
        ->assertSee('Added the mobile number.')
        ->assertSee('data-observation-status="answered"', false);
});

test('print includes observations and events', function (): void {
    $request = screensPicked($this);
    app(AccountOpeningSubject::class)->setRiskCategory($request, $this->officer, RiskCategory::query()->where('code', 'LOW')->sole());
    app(ObservationService::class)->raise($this->workflow->instance($request), $this->officer, ['field_key' => 'contacts.mobile', 'field_label' => 'Mobile', 'body' => 'Mobile number is missing']);
    $request = AofActors::act($request, $this->officer, 'observe', ['reason' => 'Please answer the observations.']);

    actAs($this, $this->officer)->get(route('account-openings.print', $request))->assertOk()
        ->assertSee('data-print-observations', false)
        ->assertSee('Mobile number is missing')
        ->assertSee('data-print-timeline', false)
        ->assertSee('Please answer the observations.')
        ->assertSee('Branch Manager')
        ->assertSee('Desk Officer')
        ->assertSee('Risk category: Low', false);
});

test('a user without any aof permission gets 403 on the page', function (): void {
    $request = completeAof($this, $this->maker);
    $stranger = User::factory()->create(['branch_id' => $this->branch->id]);

    actAs($this, $stranger)->get(route('account-openings.show', $request))->assertForbidden();
    actAs($this, $stranger)->get(route('account-openings.print', $request))->assertForbidden();
});
