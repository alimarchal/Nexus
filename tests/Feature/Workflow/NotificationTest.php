<?php

use App\Models\AccountOpeningRequest;
use App\Models\Branch;
use App\Models\Region;
use App\Models\RiskCategory;
use App\Models\User;
use App\Models\WorkflowQueueMember;
use App\Notifications\WorkflowActivity;
use App\Services\AccountOpeningWorkflow;
use App\Services\Workflow\Subjects\AccountOpeningSubject;
use Database\Seeders\BajkAccountOpeningSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\AofActors;

/*
 * Issue #287: in-app notifications for workflow events, sent after the action commits, never to the person who acted
 * and never to someone who cannot open the form.
 */
beforeEach(function (): void {
    config(['core_banking.editions.new.endpoint' => null, 'core_banking.editions.old.endpoint' => null, 'core_banking.sandbox.enabled' => true, 'core_banking.sandbox.token' => null]);
    Storage::fake('public');
    Storage::fake('local');
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(BajkAccountOpeningSeeder::class);
    AofActors::create($this);
    $this->workflow = app(AccountOpeningWorkflow::class);
    coreBankingAnswers();

    $kotli = Region::factory()->create(['name' => 'Kotli']);
    Branch::factory()->create(['region_id' => $kotli->id]);
    $this->kotliOfficer = User::factory()->create();
    $this->kotliOfficer->assignRole('aof-desk-officer');
    WorkflowQueueMember::query()->create(['queue_key' => WorkflowQueueMember::regionQueue((int) $kotli->id), 'user_id' => $this->kotliOfficer->id]);
});

/** @return array<int, int> ids of users with an unread workflow notification for the request */
function notifiedFor(AccountOpeningRequest $request): array
{
    return User::query()->get()
        ->filter(fn (User $user) => $user->unreadNotifications->contains(fn ($n) => $n->type === WorkflowActivity::class && $n->data['request_id'] === $request->id))
        ->pluck('id')->sort()->values()->all();
}

function clearNotifications(): void
{
    DatabaseNotification::query()->update(['read_at' => now()]);
}

function ids(User ...$users): array
{
    return collect($users)->pluck('id')->sort()->values()->all();
}

test('submitting notifies the branch checker, not the maker', function (): void {
    $request = completeAof($this, $this->maker);
    $this->workflow->submit($request->fresh(), $this->maker);

    expect(notifiedFor($request))->toBe(ids($this->checker));
    $note = $this->checker->unreadNotifications->first();
    expect($note->data)->toMatchArray(['request_number' => $request->request_number, 'actor_name' => 'Branch Maker', 'stage_key' => 'branch_check'])
        ->and($note->data['customer_name'])->toBe('Ali Raza');
});

test('the branch checker approving notifies every officer of that region desk, and no other region', function (): void {
    $request = completeAof($this, $this->maker);
    $this->workflow->submit($request->fresh(), $this->maker);
    clearNotifications();
    AofActors::act($request, $this->checker, 'approve');

    expect(notifiedFor($request))->toBe(ids($this->officer, $this->officerTwo));
});

test('picking a case clears the notification for the other desk officers', function (): void {
    $request = completeAof($this, $this->maker);
    $this->workflow->submit($request->fresh(), $this->maker);
    clearNotifications();
    AofActors::act($request, $this->checker, 'approve');
    expect(notifiedFor($request))->toHaveCount(2);
    $this->workflow->engine()->pick($this->workflow->instance($request), $this->officer);

    expect(notifiedFor($request))->toBe([]);
});

test('returning or declining at the branch notifies the maker, with the reason', function (string $action): void {
    $request = completeAof($this, $this->maker);
    $this->workflow->submit($request->fresh(), $this->maker);
    clearNotifications();

    AofActors::act($request, $this->checker, $action, ['reason' => 'CNIC copy is not clear']);

    expect(notifiedFor($request))->toBe(ids($this->maker))
        ->and($this->maker->unreadNotifications->first()->data['reason'])->toBe('CNIC copy is not clear');
})->with(['return', 'decline']);

test('the officer approving notifies the desk manager, and a completed push notifies maker and branch checker', function (): void {
    $request = AofActors::toDesk($this, completeAof($this, $this->maker));
    $this->workflow->engine()->pick($this->workflow->instance($request), $this->officer);
    app(AccountOpeningSubject::class)->setRiskCategory($request->fresh(), $this->officer, RiskCategory::query()->where('code', 'LOW')->firstOrFail());
    clearNotifications();
    AofActors::act($request, $this->officer, 'approve');
    expect(notifiedFor($request))->toBe(ids($this->manager));

    clearNotifications();
    AofActors::act($request, $this->manager, 'push_core_banking');

    expect($this->workflow->reviewStage($request->fresh()))->toBe('completed')
        ->and(notifiedFor($request))->toBe(ids($this->maker, $this->checker));
});

test('a failed push notifies the desk manager', function (): void {
    $request = AofActors::toManager($this, completeAof($this, $this->maker));
    $otherManager = User::factory()->create();
    $otherManager->assignRole('aof-desk-manager');
    clearNotifications();
    coreBankingAnswers(Http::response(['status' => 'rejected', 'errors' => ['x' => 'down']], 503));

    AofActors::act($request, $this->manager, 'push_core_banking');

    expect($request->fresh()->cbs_status)->toBe('failed')
        ->and(notifiedFor($request))->toBe(ids($otherManager));
});

test('Compliance is notified when a case is sent, and its clear reaches the Operations Manager and the officer who handled it', function (): void {
    $request = AofActors::toDesk($this, completeAof($this, $this->maker));
    $this->workflow->engine()->pick($this->workflow->instance($request), $this->officer);
    clearNotifications();

    AofActors::act(AofActors::rate($this, $request), $this->officer, 'send_to_compliance', ['reason' => 'PEP check']);
    expect(notifiedFor($request))->toBe(ids($this->compliance));

    clearNotifications();
    $this->workflow->engine()->pick($this->workflow->instance($request), $this->compliance);
    AofActors::act($request, $this->compliance, 'clear', ['reason' => 'No match']);

    expect(notifiedFor($request))->toBe(ids($this->manager, $this->officer));
});

test('a reassignment notifies the new officer and the previous one', function (): void {
    $request = AofActors::toDesk($this, completeAof($this, $this->maker));
    $this->workflow->engine()->pick($this->workflow->instance($request), $this->officer);
    clearNotifications();

    $this->workflow->engine()->reassign($this->workflow->instance($request), $this->manager, $this->officerTwo, 'On leave');

    expect(notifiedFor($request))->toBe(ids($this->officer, $this->officerTwo));
});

test('nobody is notified about a form they cannot open', function (): void {
    // A Compliance member with no bank-wide reach cannot open the form, so is not told about it.
    $this->compliance->deniedPermissions()->attach(Permission::findByName('view all account openings')->id);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $request = AofActors::toDesk($this, completeAof($this, $this->maker));
    $this->workflow->engine()->pick($this->workflow->instance($request), $this->officer);
    clearNotifications();

    AofActors::act(AofActors::rate($this, $request), $this->officer, 'send_to_compliance', ['reason' => 'PEP check']);

    expect(notifiedFor($request))->toBe([]);
});

test('the bell feed counts unread notifications and lists the latest', function (): void {
    $request = completeAof($this, $this->maker);
    $this->workflow->submit($request->fresh(), $this->maker);

    actAs($this, $this->checker)->getJson(route('notifications.feed'))->assertOk()
        ->assertJsonPath('unread', 1)
        ->assertJsonPath('items.0.request_number', $request->request_number)
        ->assertJsonPath('items.0.read', false);
    actAs($this, $this->maker)->getJson(route('notifications.feed'))->assertOk()->assertJsonPath('unread', 0);
});

test('opening a notification marks it read and opens the form; mark all read clears the rest', function (): void {
    $request = completeAof($this, $this->maker);
    $this->workflow->submit($request->fresh(), $this->maker);
    $note = $this->checker->unreadNotifications->first();

    actAs($this, $this->checker)->get(route('notifications.open', $note->id))->assertRedirect(route('account-openings.show', $request));
    expect($note->fresh()->read_at)->not->toBeNull();

    // Someone else's notification cannot be opened.
    actAs($this, $this->maker)->get(route('notifications.open', $note->id))->assertNotFound();

    AofActors::act($request, $this->checker, 'return', ['reason' => 'Fix CNIC']);
    actAs($this, $this->maker)->post(route('notifications.read-all'))->assertRedirect();
    expect($this->maker->fresh()->unreadNotifications)->toHaveCount(0);
});

test('the notifications page lists them and filters unread', function (): void {
    $request = completeAof($this, $this->maker);
    $this->workflow->submit($request->fresh(), $this->maker);

    actAs($this, $this->checker)->get(route('notifications.index'))->assertOk()->assertSee($request->request_number);
    actAs($this, $this->checker)->get(route('notifications.index', ['filter' => 'read']))->assertOk()->assertDontSee($request->request_number);
});

test('the top bar shows the bell', function (): void {
    actAs($this, $this->checker)->get(route('account-openings.index'))->assertOk()->assertSee('data-notification-bell', false);
});
