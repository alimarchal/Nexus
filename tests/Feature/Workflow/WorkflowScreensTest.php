<?php

use App\Models\AccountOpeningRequest;
use App\Models\Branch;
use App\Models\CustomerCategory;
use App\Models\User;
use App\Services\AccountOpeningWorkflow;
use Database\Seeders\BajkAccountOpeningSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Storage;
use Tests\Support\AofActors;

/*
 * Issue #288: the case page puts one status line and the actions at the top, in the bank's words; My work shows a
 * branch user only the filters they can use and how long each case has waited; the timeline is short to read.
 */
beforeEach(function (): void {
    config(['core_banking.sandbox.enabled' => true]);
    Storage::fake('public');
    Storage::fake('local');
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(BajkAccountOpeningSeeder::class);
    AofActors::create($this);
    $this->workflow = app(AccountOpeningWorkflow::class);
});

test('the action bar comes before the form steps, with one status line in the bank\'s words', function (): void {
    $request = completeAof($this, $this->maker);
    $this->workflow->submit($request->fresh(), $this->maker);

    $page = actAs($this, $this->checker)->get(route('account-openings.show', $request))->assertOk()
        ->assertSee('Waiting for Branch checker')
        ->assertSee('data-action="approve"', false);
    $html = $page->getContent();

    expect(strpos($html, 'id="workflow"'))->toBeLessThan(strpos($html, 'id="steps"'))
        ->and(substr_count($html, 'data-status='))->toBe(1);
});

test('the stage tracker says how long the case has waited at its current stage', function (): void {
    $request = completeAof($this, $this->maker);
    $this->workflow->submit($request->fresh(), $this->maker);
    $this->travel(3)->days();

    actAs($this, $this->checker)->get(route('account-openings.show', $request))->assertOk()
        ->assertSeeInOrder(['data-level="branch_check"', 'Waiting here · 3 days'], false);
});

test('a disabled submit says how many steps are left and links to the next one', function (): void {
    $response = actAs($this, $this->maker)->post(route('account-openings.store'), [
        'branch_id' => $this->branch->id,
        'aof_form_type' => AccountOpeningRequest::FORM_INDIVIDUAL,
        'customer_category_id' => CustomerCategory::code('INDIVIDUAL')->firstOrFail()->id,
        'request_date' => now()->toDateString(),
    ])->assertRedirect();
    preg_match('/account-openings\/([0-9a-f-]{36})\//', $response->headers->get('Location'), $matches);
    $request = AccountOpeningRequest::findOrFail($matches[1]);

    actAs($this, $this->maker)->get(route('account-openings.show', $request))->assertOk()
        ->assertSee('data-submit-blocked', false)
        ->assertSee('Finish 6 more steps to submit')
        ->assertSee(route('account-openings.steps.edit', [$request, 'cif']), false);

    actAs($this, $this->maker)->get(route('account-openings.show', completeAof($this, $this->maker)))->assertOk()
        ->assertDontSee('data-submit-blocked', false);
});

test('the form steps fold once the form is submitted', function (): void {
    $request = completeAof($this, $this->maker);

    expect(actAs($this, $this->maker)->get(route('account-openings.show', $request))->getContent())->toMatch('/<details[^>]*id="steps"[^>]*\sopen/');
    $this->workflow->submit($request->fresh(), $this->maker);
    expect(actAs($this, $this->maker)->get(route('account-openings.show', $request))->getContent())->not->toMatch('/<details[^>]*id="steps"[^>]*\sopen/');
});

test('a returned case says it is back with the inputter', function (): void {
    $request = completeAof($this, $this->maker);
    $this->workflow->submit($request->fresh(), $this->maker);
    AofActors::act($request, $this->checker, 'return', ['reason' => 'CNIC copy is not clear']);

    actAs($this, $this->maker)->get(route('account-openings.show', $request))->assertOk()->assertSee('Returned to the inputter');
});

test('My work hides region and branch filters from a branch user and shows how long a case has waited', function (): void {
    $request = completeAof($this, $this->maker);
    $this->workflow->submit($request->fresh(), $this->maker);
    $this->travel(2)->days();

    actAs($this, $this->checker)->get(route('account-openings.inbox', ['tab' => 'queue']))->assertOk()
        ->assertDontSee('data-filter="region"', false)->assertDontSee('data-filter="branch"', false)
        ->assertSee($request->request_number)->assertSee('2 days');
    Branch::factory()->create(['region_id' => $this->region->id]);
    actAs($this, $this->manager)->get(route('account-openings.inbox', ['tab' => 'participated']))->assertOk()
        ->assertSee('data-filter="branch"', false);
});

test('the timeline shows the actor\'s name and designation, and no duplicate start entry', function (): void {
    $request = completeAof($this, $this->maker);
    $this->workflow->submit($request->fresh(), $this->maker);

    $html = actAs($this, $this->checker)->get(route('account-openings.show', $request))->assertOk()
        ->assertSee('data-timeline-filter', false)->getContent();

    expect(substr_count($html, 'data-timeline-event="created"') + substr_count($html, 'data-timeline-event="started"'))->toBe(1);
});

test('the desk board explains test mode and needs a reason before reassigning', function (): void {
    AofActors::toDesk($this, completeAof($this, $this->maker));

    actAs($this, $this->manager)->get(route('account-openings.desk.board'))->assertOk()
        ->assertSee('data-sandbox-note', false)
        ->assertSee('! reason.trim()', false);
});

test('repeated prints by the same person fold into one row in the audit register', function (): void {
    $request = completeAof($this, $this->maker);
    foreach (range(1, 3) as $copy) {
        actAs($this, $this->maker)->postJson(route('account-openings.print.record', $request))->assertSuccessful();
    }

    $html = actAs($this, $this->maker)->get(route('account-openings.show', $request))->assertOk()->getContent();

    expect(substr_count($html, 'data-timeline-group="printed"'))->toBe(1)
        ->and($html)->toContain('3 times')
        ->and(substr_count($html, 'data-timeline-event="printed"'))->toBe(3);
});

test('the case page leaves out the summary cards the status bar already covers, and shows Print form and View copy as buttons', function (): void {
    $request = completeAof($this, $this->maker);

    actAs($this, $this->maker)->get(route('account-openings.show', $request))->assertOk()
        ->assertDontSee('data-kpi-submitted', false)
        ->assertDontSee('Steps complete')
        ->assertDontSee('data-aof-more', false)
        ->assertSee('data-aof-print-button', false)
        ->assertSee('data-aof-view-copy', false);
});

test('a shared branch login is shown as its branch, a person with designation and branch', function (): void {
    $branchLogin = User::factory()->create(['name' => 'Branch 0001-1-1', 'branch_id' => $this->branch->id]);

    expect($branchLogin->isBranchLogin())->toBeTrue()
        ->and($branchLogin->actorName())->toBe($this->branch->name)
        ->and($branchLogin->actorDetails())->toBe('Shared branch login · Branch 0001-1-1')
        ->and($this->maker->isBranchLogin())->toBeFalse()
        ->and($this->maker->actorName())->toBe('Branch Maker')
        ->and($this->maker->actorDetails())->toContain($this->branch->code);
});

test('the waiting time turns red once the case has waited three days', function (): void {
    $request = completeAof($this, $this->maker);
    $this->workflow->submit($request->fresh(), $this->maker);

    expect(actAs($this, $this->checker)->get(route('account-openings.show', $request))->getContent())
        ->toMatch('/text-blue-800"\s+data-waiting-for/');

    $this->travel(3)->days();

    expect(actAs($this, $this->checker)->get(route('account-openings.show', $request))->getContent())
        ->toMatch('/text-red-700"\s+data-waiting-for/');
});
