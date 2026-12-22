<?php

use App\Models\AccountOpeningRequest;
use App\Models\User;
use App\Models\WorkflowQueueMember;
use App\Notifications\WorkflowActivity;
use App\Services\AccountOpeningWorkflow;
use Database\Seeders\BajkAccountOpeningSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Support\AofActors;

/*
 * Issue #353: a form that reaches a desk nobody works (every officer off the desk, or suspended) is not lost in silence:
 * the checker is told, the Operations Managers are notified, and the desk board and desk members page say so.
 */
beforeEach(function (): void {
    Storage::fake('public');
    Storage::fake('local');
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(BajkAccountOpeningSeeder::class);
    AofActors::create($this);
    $this->workflow = app(AccountOpeningWorkflow::class);
    $this->regionQueue = WorkflowQueueMember::regionQueue((int) $this->region->id);
});

/** The checker clicks "Approve and send to Regional Officer" on the request page. */
function checkerApproves(object $test, AccountOpeningRequest $request): TestResponse
{
    $test->workflow->submit($request->fresh(), $test->maker);
    $approve = $test->workflow->availableActions($request->fresh(), $test->checker)->firstWhere('action', 'approve');

    return clickAction($test, $test->checker, $request, $approve);
}

function managerNotices(User $manager): array
{
    return $manager->fresh()->unreadNotifications->where('type', WorkflowActivity::class)->pluck('data.message')->all();
}

test('the checker is warned and the Operations Manager notified when the region has no officer on its desk', function (): void {
    WorkflowQueueMember::query()->where('queue_key', $this->regionQueue)->update(['is_active' => false]);

    checkerApproves($this, completeAof($this, $this->maker))
        ->assertSessionHas('success', 'Approve and send to Regional Officer done.')
        ->assertSessionHas('warning', 'Nobody works the Regional Officer desk of Muzaffarabad right now, so nobody can pick this form up. The Operations Managers have been told.');

    expect(managerNotices($this->manager))->toHaveCount(1)
        ->and(managerNotices($this->manager)[0])->toContain('Nobody works this desk, so nobody can pick it up');
});

test('suspended officers count as nobody: the checker is warned and the manager notified', function (): void {
    User::query()->whereKey([$this->officer->id, $this->officerTwo->id])->update(['is_active' => 'No']);

    checkerApproves($this, completeAof($this, $this->maker))->assertSessionHas('warning');

    expect(managerNotices($this->manager))->toHaveCount(1);
});

test('a staffed desk brings no warning and no notice for the manager', function (): void {
    checkerApproves($this, completeAof($this, $this->maker))->assertSessionMissing('warning');

    expect(managerNotices($this->manager))->toBe([]);
});

test('the desk board and desk members page flag a desk whose officers are all suspended', function (): void {
    AofActors::toDesk($this, completeAof($this, $this->maker));
    User::query()->whereKey([$this->officer->id, $this->officerTwo->id])->update(['is_active' => 'No']);

    actAs($this, $this->manager)->get(route('account-openings.desk.board'))->assertOk()
        ->assertSee('data-unstaffed-desks', false)
        ->assertSee('Regional Officer · Muzaffarabad: 1 open case');

    $members = actAs($this, $this->manager)->get(route('account-openings.desk.members'))->assertOk();
    $regionCard = str($members->getContent())->after('data-queue="'.$this->regionQueue.'"')->before('</section>');
    $complianceCard = str($members->getContent())->after('data-queue="desk:compliance"')->before('</section>');

    expect((string) $regionCard)->toContain('Nobody works this desk')->toContain('account suspended')
        ->and((string) $complianceCard)->not->toContain('Nobody works this desk');
});

test('the desk board shows no warning while the desk has an officer', function (): void {
    AofActors::toDesk($this, completeAof($this, $this->maker));

    actAs($this, $this->manager)->get(route('account-openings.desk.board'))->assertOk()->assertDontSee('data-unstaffed-desks', false);
});

test('taking the last officer off a desk warns the Operations Manager', function (): void {
    $first = WorkflowQueueMember::query()->where('queue_key', $this->regionQueue)->where('user_id', $this->officer->id)->sole();
    $last = WorkflowQueueMember::query()->where('queue_key', $this->regionQueue)->where('user_id', $this->officerTwo->id)->sole();

    actAs($this, $this->manager)->post(route('account-openings.desk.members.toggle', $first))->assertSessionHas('success');
    actAs($this, $this->manager)->post(route('account-openings.desk.members.toggle', $last))
        ->assertSessionMissing('success')
        ->assertSessionHas('warning', fn (string $message) => str_contains($message, 'nobody works it now'));
});
