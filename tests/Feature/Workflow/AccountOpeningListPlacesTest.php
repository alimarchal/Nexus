<?php

use App\Models\User;
use App\Services\AccountOpeningWorkflow;
use Database\Seeders\BajkAccountOpeningSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Storage;
use Tests\Support\AofActors;

/*
 * The All requests list: "Where is it" tabs (who has each request now, by its workflow stage) and quick views (one
 * click to the work each role does, with counts).
 */
beforeEach(function (): void {
    coreBankingAnswers();
    Storage::fake('public');
    Storage::fake('local');
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(BajkAccountOpeningSeeder::class);
    AofActors::create($this);
    $this->workflow = app(AccountOpeningWorkflow::class);

    // One request with each of: the inputter, the branch checker, the Regional Officer, the Operations Manager.
    $this->atInputter = completeAof($this, $this->maker);
    $this->atChecker = completeAof($this, $this->maker);
    $this->workflow->submit($this->atChecker->fresh(), $this->maker);
    $this->atDesk = AofActors::toDesk($this, completeAof($this, $this->maker));
    $this->atManager = AofActors::toManager($this, completeAof($this, $this->maker));
});

/** The quick views a user is offered on the list, as key => count. */
function quickViewCounts(object $test, User $user): array
{
    return collect(actAs($test, $user)->get(route('account-openings.index'))->assertOk()->viewData('quickViews'))
        ->pluck('count', 'key')->all();
}

// Seen by the inputter: their branch holds all four, and their own draft is visible only to them (#322).
test('each tab lists the requests that are with that person now, and the tab counts ignore the chosen tab', function (string $place, string $expected): void {
    $response = actAs($this, $this->maker)->get(route('account-openings.index', ['filter' => ['where' => $place]]))->assertOk();

    foreach (['atInputter', 'atChecker', 'atDesk', 'atManager'] as $request) {
        $request === $expected
            ? $response->assertSee($this->{$request}->request_number)
            : $response->assertDontSee($this->{$request}->request_number);
    }

    expect($response->viewData('stats')['by_place'])->toMatchArray(['inputter' => 1, 'checker' => 1, 'desk' => 1, 'manager' => 1, 'completed' => 0])
        ->and($response->viewData('stats')['total'])->toBe(4);
    expect($response->getContent())->toMatch('/data-place="'.$place.'"\s+aria-current="page"/');
})->with([
    'with the inputter' => ['inputter', 'atInputter'],
    'with the branch checker' => ['checker', 'atChecker'],
    'with the Regional Officer' => ['desk', 'atDesk'],
    'with the Operations Manager' => ['manager', 'atManager'],
]);

test('each role gets quick views for its own work, with counts', function (string $role, array $expected): void {
    expect(quickViewCounts($this, $this->{$role}))->toBe($expected);
})->with([
    'inputter' => ['maker', ['my_drafts' => 1, 'to_correct' => 0]],
    'branch checker' => ['checker', ['to_check' => 1, 'resubmitted' => 0]],
    'Regional Officer' => ['officer', ['to_review' => 1, 'overdue' => 0, 'due_today' => 0]],
    'Operations Manager' => ['manager', ['to_confirm' => 1, 'overdue' => 0, 'due_today' => 0, 'cbs_failed' => 0]],
]);

test('my drafts holds only the drafts this inputter started', function (): void {
    $colleague = User::factory()->create(['branch_id' => $this->branch->id]);
    $colleague->assignRole(['branch', 'aof-branch-maker']);
    $theirs = completeAof($this, $colleague);

    actAs($this, $this->maker)->get(route('account-openings.index', ['filter' => ['where' => 'inputter', 'mine' => '1']]))->assertOk()
        ->assertSee($this->atInputter->request_number)
        ->assertDontSee($theirs->request_number)
        ->assertSee('aria-current="true" title="Click again to show all requests"', false);
});

test('a returned form moves from the checker\'s quick view to the inputter\'s', function (): void {
    AofActors::act($this->atChecker->fresh(), $this->checker, 'return', ['reason' => 'CNIC copy missing']);

    expect(quickViewCounts($this, $this->maker))->toMatchArray(['to_correct' => 1])
        ->and(quickViewCounts($this, $this->checker))->toMatchArray(['to_check' => 0]);
});

test('a super admin gets the bank-wide quick views, not every role\'s', function (): void {
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');

    expect(array_keys(quickViewCounts($this, $admin)))->toBe(['resubmitted_all', 'overdue', 'due_today', 'cbs_failed']);
});
