<?php

use App\Models\AccountOpeningRequest;
use App\Models\User;
use App\Models\WorkflowEvent;
use Database\Seeders\BajkAccountOpeningSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Tests\Support\AofActors;

beforeEach(function () {
    config(['core_banking.editions.new.endpoint' => null, 'core_banking.editions.old.endpoint' => null, 'core_banking.sandbox.enabled' => true, 'core_banking.sandbox.token' => null]);
    coreBankingAnswers();
    Storage::fake('public');
    Storage::fake('local');
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(BajkAccountOpeningSeeder::class);

    AofActors::create($this);
    $this->superAdmin = User::where('email', 'superadmin@example.com')->firstOrFail();
});

function eventsOf(AccountOpeningRequest $request): Collection
{
    return WorkflowEvent::query()->where('instance_id', $request->fresh()->workflow_instance_id)->orderBy('id')->get();
}

test('the maker submits a complete request and it is recorded', function () {
    $request = completeAof($this, $this->maker);

    submitAs($this, $this->maker, $request);

    $request->refresh();
    $events = eventsOf($request);
    expect($request->status)->toBe('submitted')
        ->and($request->submitted_by)->toBe($this->maker->id)
        ->and($request->submitted_at)->not->toBeNull()
        ->and($request->isLocked())->toBeFalse()
        ->and($events->pluck('event')->unique()->values()->all())->toBe(['started', 'created', 'step_saved', 'transition'])
        ->and($events->last()->action)->toBe('submit')
        ->and($events->last()->actor_name)->toBe($this->maker->name)
        ->and($events->last()->to_stage_key)->toBe('branch_check');
});

test('a user without the maker role cannot start or submit', function () {
    $request = completeAof($this, $this->maker);
    $this->maker->removeRole('aof-branch-maker');

    actAs($this, $this->maker)->get(route('account-openings.create'))->assertForbidden();
    actAs($this, $this->maker)->post(route('account-openings.submit', $request))->assertForbidden();

    expect($request->fresh()->status)->toBe('draft');
});

test('the maker cannot check their own request, not even a super admin', function () {
    $this->maker->assignRole('aof-branch-checker');
    $request = completeAof($this, $this->maker);
    submitAs($this, $this->maker, $request);

    $approve = $request->fresh()->workflowInstance->version->transitions()->where('action', 'approve')->whereHas('from', fn ($stage) => $stage->where('key', 'branch_check'))->sole();
    actAs($this, $this->maker)->post(route('account-openings.workflow.perform', [$request, $approve]))->assertSessionHas('error');

    $adminRequest = completeAof($this, $this->superAdmin);
    submitAs($this, $this->superAdmin, $adminRequest);
    actAs($this, $this->superAdmin)->post(route('account-openings.workflow.perform', [$adminRequest, $approve]))->assertSessionHas('error');

    actAs($this, $this->checker)->post(route('account-openings.workflow.perform', [$request, $approve]))->assertSessionHas('success');

    expect($request->fresh()->status)->toBe('under_review')
        ->and($request->fresh()->verified_by)->toBe($this->checker->id)
        ->and($adminRequest->fresh()->status)->toBe('submitted');
});

test('a completed request is locked for every user: no edit, no save, no delete', function () {
    $request = AofActors::pushed($this, completeAof($this, $this->maker));
    $nameBefore = $request->fresh()->customer->individual->full_name;

    expect($request->status)->toBe('approved')->and($request->isLocked())->toBeTrue();

    actAs($this, $this->checker)->get(route('account-openings.steps.edit', [$request, 'cif']))->assertForbidden();

    foreach ([$this->maker, $this->superAdmin] as $user) {
        actAs($this, $user)->get(route('account-openings.steps.edit', [$request, 'cif']))
            ->assertRedirect(route('account-openings.show', $request))->assertSessionHas('error');

        actAs($this, $user)->put(route('account-openings.steps.update', [$request, 'cif']), ['full_name' => 'Hacked Name', 'date_of_birth' => '1990-05-04'])
            ->assertRedirect(route('account-openings.show', $request))->assertSessionHas('error');
    }

    actAs($this, $this->superAdmin)->delete(route('account-openings.destroy', $request))->assertSessionHas('error');
    actAs($this, $this->maker)->post(route('account-openings.submit', $request))->assertSessionHas('error');

    expect($request->fresh()->customer->individual->full_name)->toBe($nameBefore)
        ->and(AccountOpeningRequest::whereKey($request->id)->exists())->toBeTrue();
});

test('saving a step without changing anything adds no audit entry', function () {
    $request = completeAof($this, $this->maker);
    $count = eventsOf($request)->count();

    actAs($this, $this->maker)->put(route('account-openings.steps.update', [$request, 'compliance']), ['is_pep' => 0])->assertSessionHasNoErrors();

    expect(eventsOf($request)->count())->toBe($count);
});

test('a returned request shows the reason to the maker and can be resubmitted', function () {
    $request = completeAof($this, $this->maker);
    submitAs($this, $this->maker, $request);
    AofActors::act($request, $this->checker, 'return', ['reason' => 'CNIC copy is not attested']);

    expect($request->fresh()->rejected_by)->toBe($this->checker->id);
    actAs($this, $this->maker)->get(route('account-openings.show', $request))->assertSee('CNIC copy is not attested');

    submitAs($this, $this->maker, $request, 'Attached the attested CNIC copy');
    expect($request->fresh()->status)->toBe('submitted');
});

test('a submitted request cannot be edited by the maker while it waits for the checker', function () {
    $request = completeAof($this, $this->maker);
    submitAs($this, $this->maker, $request);

    actAs($this, $this->maker)->put(route('account-openings.steps.update', [$request, 'cif']), ['full_name' => 'Changed', 'date_of_birth' => '1990-05-04'])
        ->assertRedirect(route('account-openings.show', $request))->assertSessionHas('error');

    expect($request->fresh()->customer->individual->full_name)->toBe('Ali Raza');
});

test('the request page shows each role only its own actions', function () {
    $request = completeAof($this, $this->maker);
    submitAs($this, $this->maker, $request);

    actAs($this, $this->maker)->get(route('account-openings.show', $request))
        ->assertSuccessful()
        ->assertSee('data-maker-locked', false)
        ->assertDontSee('data-action="approve"', false);

    actAs($this, $this->checker)->get(route('account-openings.show', $request))
        ->assertSee('data-action="approve"', false)
        ->assertSee('data-action="return"', false)
        ->assertSee('data-action="decline"', false);

    $request = AofActors::act($request, $this->checker, 'decline', ['reason' => 'Customer withdrew']);

    actAs($this, $this->checker)->get(route('account-openings.show', $request))
        ->assertSee('data-declined', false)
        ->assertDontSee('data-reopen-form', false);

    actAs($this, $this->superAdmin)->get(route('account-openings.show', $request))
        ->assertSee('data-reopen-form', false);
});

test('the maker and checker permissions are seeded on the right roles only', function () {
    expect($this->maker->can('make account openings'))->toBeTrue()
        ->and($this->maker->can('check account openings'))->toBeFalse()
        ->and($this->checker->can('check account openings'))->toBeTrue()
        ->and($this->checker->can('make account openings'))->toBeFalse()
        ->and($this->officer->can('work account opening desk'))->toBeTrue()
        ->and($this->officer->can('manage account opening desk'))->toBeFalse()
        ->and($this->manager->can('manage account opening desk'))->toBeTrue()
        ->and($this->compliance->can('review account opening compliance'))->toBeTrue()
        ->and($this->superAdmin->can('make account openings'))->toBeTrue();
});
