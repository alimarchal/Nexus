<?php

use App\Exceptions\AccountOpeningWorkflowException;
use App\Models\AccountOpeningReferral;
use App\Models\AccountOpeningRequest;
use App\Models\RiskCategory;
use App\Models\User;
use App\Models\WorkflowDefinition;
use App\Models\WorkflowEvent;
use App\Models\WorkflowObservation;
use App\Models\WorkflowTransition;
use App\Services\AccountOpeningReview;
use App\Services\AccountOpeningWorkflow;
use App\Services\CoreBanking\CoreBankingClient;
use App\Services\Workflow\Subjects\AccountOpeningSubject;
use App\Support\Workflow\AofStandardRoute;
use Database\Seeders\BajkAccountOpeningSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Support\AofActors;

beforeEach(function (): void {
    config(['core_banking.editions.new.endpoint' => null, 'core_banking.editions.old.endpoint' => null, 'core_banking.sandbox.enabled' => true, 'core_banking.sandbox.token' => null]);
    Storage::fake('public');
    Storage::fake('local');
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(BajkAccountOpeningSeeder::class);
    AofActors::create($this);
    $this->workflow = app(AccountOpeningWorkflow::class);

    coreBankingAnswers();
});

function stageOf(AccountOpeningRequest $request): ?string
{
    return app(AccountOpeningWorkflow::class)->reviewStage($request->fresh());
}

function actionsOf(AccountOpeningRequest $request, User $user): array
{
    return app(AccountOpeningWorkflow::class)->availableActions($request->fresh(), $user)->pluck('action')->all();
}

function observe(AccountOpeningRequest $request, User $by, string $stage, string $body = 'Mobile number is missing'): WorkflowObservation
{
    return WorkflowObservation::query()->create([
        'instance_id' => $request->fresh()->workflow_instance_id, 'field_key' => 'contacts.mobile', 'field_label' => 'Mobile',
        'body' => $body, 'status' => 'draft', 'raised_stage_key' => $stage, 'raised_by' => $by->id, 'raised_by_name' => $by->name,
    ]);
}

test('new and old forms run the full route to completed with the sandbox', function (string $edition): void {
    $request = $edition === 'old' ? completeOldAof($this, $this->maker) : completeAof($this, $this->maker);

    expect(stageOf($request))->toBe('maker')->and($request->status)->toBe('draft');

    actAs($this, $this->maker)->post(route('account-openings.submit', $request))->assertRedirect(route('account-openings.show', $request));
    expect(stageOf($request))->toBe('branch_check')
        ->and($request->fresh()->status)->toBe('submitted')
        ->and($request->fresh()->isEditable())->toBeFalse();

    $request = AofActors::act($request, $this->checker, 'approve');
    expect(stageOf($request))->toBe('desk_review')->and($request->status)->toBe('under_review');

    $this->workflow->engine()->pick($this->workflow->instance($request), $this->officer);
    app(AccountOpeningSubject::class)->setRiskCategory($request, $this->officer, RiskCategory::query()->where('code', 'MEDIUM')->sole());
    $request = AofActors::act($request, $this->officer, 'approve');
    expect(stageOf($request))->toBe('manager_confirm');

    $request = AofActors::act($request, $this->manager, 'push_core_banking');

    expect(stageOf($request))->toBe('completed')
        ->and($request->status)->toBe('approved')
        ->and($request->isLocked())->toBeTrue()
        ->and($request->cbs_status)->toBe('acknowledged')
        ->and($request->approved_by)->toBe($this->manager->id)
        ->and($request->customer?->status)->toBe('active')
        ->and($request->account?->status)->toBe('active')
        ->and($this->workflow->instance($request)->status)->toBe('completed');
})->with(['new', 'old']);

test('branch checker returns to maker and the form unlocks', function (): void {
    $request = completeAof($this, $this->maker);
    $this->workflow->submit($request, $this->maker);

    expect(fn () => AofActors::act($request, $this->checker, 'return', ['reason' => '']))->toThrow(AccountOpeningWorkflowException::class);

    $request = AofActors::act($request, $this->checker, 'return', ['reason' => 'CNIC copy unclear']);

    expect(stageOf($request))->toBe('maker')
        ->and($request->status)->toBe('rejected')
        ->and($request->rejection_reason)->toBe('CNIC copy unclear')
        ->and($request->return_count)->toBe(1)
        ->and($request->isEditable())->toBeTrue()
        ->and($this->workflow->canEdit($request, $this->maker))->toBeTrue()
        ->and($this->workflow->canEdit($request, $this->checker))->toBeFalse();

    $this->workflow->submit($request, $this->maker, 'Attached a clear CNIC copy');
    expect(stageOf($request))->toBe('branch_check');
});

test('branch checker declines and the case is locked; only a super admin reopens it', function (): void {
    $request = completeAof($this, $this->maker);
    $this->workflow->submit($request, $this->maker);
    $request = AofActors::act($request, $this->checker, 'decline', ['reason' => 'Customer withdrew']);

    expect(stageOf($request))->toBe('declined')
        ->and($request->status)->toBe('declined')
        ->and($request->isLocked())->toBeTrue()
        ->and($this->workflow->availableActions($request, $this->checker))->toBeEmpty()
        ->and(fn () => $this->workflow->reopen($request, $this->manager, 'Try again'))->toThrow(AccountOpeningWorkflowException::class);

    $admin = User::factory()->create();
    $admin->assignRole('super-admin');
    actAs($this, $admin)->post(route('account-openings.reopen', $request), ['reason' => 'Customer came back'])->assertSessionHas('success');

    $request->refresh();
    expect(stageOf($request))->toBe('maker')
        ->and($request->status)->toBe('rejected')
        ->and($request->isLocked())->toBeFalse()
        ->and($request->unlock_reason)->toBe('Customer came back');
});

test('a completed case cannot be reopened', function (): void {
    $request = AofActors::pushed($this, completeAof($this, $this->maker));
    $admin = User::factory()->create();
    $admin->assignRole('super-admin');

    expect(stageOf($request))->toBe('completed')
        ->and(fn () => $this->workflow->reopen($request, $admin, 'Change'))->toThrow(AccountOpeningWorkflowException::class, 'Only a declined request can be reopened');
});

test('desk approve needs a risk category and all observations closed', function (): void {
    $request = AofActors::toDesk($this, completeAof($this, $this->maker));
    expect(actionsOf($request, $this->officer))->toBe([]);

    $this->workflow->engine()->pick($this->workflow->instance($request), $this->officer);
    expect(fn () => AofActors::act($request, $this->officer, 'approve'))->toThrow(AccountOpeningWorkflowException::class, 'Set Risk category first.');

    app(AccountOpeningSubject::class)->setRiskCategory($request, $this->officer, RiskCategory::query()->where('code', 'LOW')->sole());
    $observation = observe($request, $this->officer, 'desk_review');

    expect(fn () => AofActors::act($request, $this->officer, 'approve'))->toThrow(AccountOpeningWorkflowException::class, 'Close every observation first.');

    $request = AofActors::act($request, $this->officer, 'observe');
    expect(stageOf($request))->toBe('branch_observation')->and($observation->fresh()->status)->toBe('open')
        ->and(fn () => AofActors::act($request, $this->checker, 'answer_up'))->toThrow(AccountOpeningWorkflowException::class, 'Answer every observation first.');

    $observation->update(['status' => 'answered']);
    $request = AofActors::act($request, $this->checker, 'answer_up');

    expect(stageOf($request))->toBe('desk_review')
        ->and($this->workflow->instance($request)->assigned_user_id)->toBe($this->officer->id);

    $observation->update(['status' => 'closed']);
    expect(stageOf(AofActors::act($request, $this->officer, 'approve')))->toBe('manager_confirm');
});

test('the officer sets the risk category before sending a case to Compliance', function (): void {
    $request = AofActors::toDesk($this, completeAof($this, $this->maker));
    $this->workflow->engine()->pick($this->workflow->instance($request), $this->officer);

    expect(fn () => AofActors::act($request, $this->officer, 'send_to_compliance', ['reason' => 'Large expected turnover']))
        ->toThrow(AccountOpeningWorkflowException::class, 'Set Risk category first.');

    app(AccountOpeningSubject::class)->setRiskCategory($request, $this->officer, RiskCategory::query()->where('code', 'MEDIUM')->sole());
    $request = AofActors::act($request, $this->officer, 'send_to_compliance', ['reason' => 'Large expected turnover']);

    expect(stageOf($request))->toBe('compliance_review')
        ->and(actionsOf($request, $this->compliance))->toBe([]);
});

test('a Compliance clear goes on to the Operations Manager, whoever sent the case (#334)', function (string $sender): void {
    $request = AofActors::toDesk($this, completeAof($this, $this->maker));
    $this->workflow->engine()->pick($this->workflow->instance($request), $this->officer);
    app(AccountOpeningSubject::class)->setRiskCategory($request, $this->officer, RiskCategory::query()->where('code', 'MEDIUM')->sole());
    $request = $sender === 'officer'
        ? AofActors::act($request, $this->officer, 'send_to_compliance', ['reason' => 'Large expected turnover'])
        : AofActors::act(AofActors::act($request, $this->officer, 'approve'), $this->manager, 'send_to_compliance', ['reason' => 'Second look please']);
    $this->workflow->engine()->pick($this->workflow->instance($request), $this->compliance);

    expect(actionsOf($request, $this->compliance))->toEqualCanonicalizing(['clear', 'observe', 'recommend_decline']);

    $request = AofActors::act($request, $this->compliance, 'clear', ['reason' => 'Screened, no match']);

    expect(stageOf($request))->toBe('manager_confirm')
        ->and($this->workflow->instance($request)->flag('compliance_reviewed'))->toBeTrue()
        ->and(actionsOf($request, $this->manager))->toContain('push_core_banking');
})->with(['officer', 'manager']);

test('Compliance observations go to the Regional Officer who handled the case, whoever sent it (#334)', function (string $sender): void {
    $request = AofActors::toDesk($this, completeAof($this, $this->maker));
    $this->workflow->engine()->pick($this->workflow->instance($request), $this->officer);
    app(AccountOpeningSubject::class)->setRiskCategory($request, $this->officer, RiskCategory::query()->where('code', 'MEDIUM')->sole());
    $request = $sender === 'officer'
        ? AofActors::act($request, $this->officer, 'send_to_compliance', ['reason' => 'Large expected turnover'])
        : AofActors::act(AofActors::act($request, $this->officer, 'approve'), $this->manager, 'send_to_compliance', ['reason' => 'Second look please']);
    $this->workflow->engine()->pick($this->workflow->instance($request), $this->compliance);
    observe($request, $this->compliance, 'compliance_review', 'Source of funds is not explained');

    $request = AofActors::act($request, $this->compliance, 'observe');

    expect(stageOf($request))->toBe('desk_review')
        ->and($this->workflow->instance($request)->assigned_user_id)->toBe($this->officer->id)
        ->and(actionsOf($request, $this->officer))->toContain('observe');
})->with(['officer', 'manager']);

test('compliance recommend decline reaches the manager who declines', function (): void {
    $request = AofActors::toManager($this, completeAof($this, $this->maker));
    $request = AofActors::act($request, $this->manager, 'send_to_compliance', ['reason' => 'Adverse media']);
    $this->workflow->engine()->pick($this->workflow->instance($request), $this->compliance);

    $request = AofActors::act($request, $this->compliance, 'recommend_decline', ['reason' => 'Sanctions list match']);

    expect(stageOf($request))->toBe('manager_confirm')
        ->and($this->workflow->instance($request)->flag('decline_recommended'))->toBeTrue()
        ->and(actionsOf($request, $this->manager))->toContain('decline', 'push_core_banking');

    $request = AofActors::act($request, $this->manager, 'decline', ['reason' => 'As recommended by Compliance']);
    expect($request->status)->toBe('declined');
});

test('high category is not sent to compliance automatically', function (): void {
    $request = AofActors::toManager($this, completeAof($this, $this->maker), 'HIGH');

    expect(stageOf($request))->toBe('manager_confirm')
        ->and(WorkflowEvent::query()->where('instance_id', $request->workflow_instance_id)->where('to_stage_key', 'compliance_review')->exists())->toBeFalse();
});

test('manager cannot approve for the officer', function (): void {
    $request = AofActors::toDesk($this, completeAof($this, $this->maker));

    expect(actionsOf($request, $this->manager))->toBe([])
        ->and(fn () => AofActors::act($request, $this->manager, 'approve'))->toThrow(AccountOpeningWorkflowException::class);
});

test('the officer who approved cannot confirm as manager', function (): void {
    $this->officer->assignRole('aof-desk-manager');
    $request = AofActors::toManager($this, completeAof($this, $this->maker));

    expect(actionsOf($request, $this->officer))->toBe([])
        ->and(actionsOf($request, $this->manager))->toContain('push_core_banking');
});

test('maker correction records field diffs and keeps maker-checker', function (): void {
    $this->maker->assignRole('aof-branch-checker');
    $request = AofActors::toDesk($this, completeAof($this, $this->maker));
    $this->workflow->engine()->pick($this->workflow->instance($request), $this->officer);
    $observation = observe($request, $this->officer, 'desk_review', 'Title of account is misspelt');
    $request = AofActors::act($request, $this->officer, 'observe');

    expect(actionsOf($request, $this->maker))->toBe([]);

    $request = AofActors::act($request, $this->checker, 'send_to_maker', ['reason' => 'Fix the title of account']);
    expect(stageOf($request))->toBe('maker_correction')
        ->and($request->status)->toBe('rejected')
        ->and($this->workflow->canEdit($request, $this->maker))->toBeTrue();

    actAs($this, $this->maker)->put(route('account-openings.steps.update', [$request, 'account']), [
        'title_of_account' => 'Ali Raza Khan', 'opening_date' => now()->toDateString(),
        'account_product_id' => $request->account->account_product_id, 'currency_id' => $request->account->currency_id,
        'operating_instruction_id' => $request->account->operating_instruction_id, 'terms_and_conditions_accepted' => 1,
    ])->assertSessionHasNoErrors();

    $saved = WorkflowEvent::query()->where('instance_id', $request->workflow_instance_id)->where('event', 'step_saved')->latest('id')->first();
    expect($saved->from_stage_key)->toBe('maker_correction')
        ->and(collect($saved->changes)->first(fn ($change) => $change['new'] === 'Ali Raza Khan'))->not->toBeNull();

    $this->workflow->submit($request->fresh(), $this->maker, 'Fixed the title of account');
    expect(stageOf($request))->toBe('branch_observation')
        ->and(actionsOf($request, $this->maker))->toBe([])
        ->and(actionsOf($request, $this->checker))->toContain('answer_up');

    $observation->update(['status' => 'answered']);
    expect(stageOf(AofActors::act($request, $this->checker, 'answer_up')))->toBe('desk_review');
});

test('failed push stays and retry completes once', function (): void {
    coreBankingAnswers(Http::response(['status' => 'rejected', 'errors' => ['x' => 'down']], 503));
    $request = AofActors::pushed($this, completeAof($this, $this->maker));

    expect(stageOf($request))->toBe('core_banking')
        ->and($request->status)->toBe('approved')
        ->and($request->cbs_status)->toBe('failed')
        ->and(actionsOf($request, $this->officer))->toBe([])
        ->and(actionsOf($request, $this->manager))->toBe(['retry_push', 'decline']);

    coreBankingAnswers();
    $request = AofActors::act($request, $this->manager, 'retry_push');

    expect(stageOf($request))->toBe('completed')
        ->and($request->cbs_status)->toBe('acknowledged')
        ->and(WorkflowEvent::query()->where('instance_id', $request->workflow_instance_id)->where('action', 'system_accepted')->count())->toBe(1);
});

test('a late acknowledgement moves the case to completed', function (): void {
    coreBankingAnswers(Http::response(['status' => 'queued'], 202));
    $request = AofActors::pushed($this, completeAof($this, $this->maker));
    expect(stageOf($request))->toBe('core_banking')->and($request->cbs_status)->toBe('sent');

    app(CoreBankingClient::class)->acknowledge($request, 'CBS-123', null);
    app(CoreBankingClient::class)->acknowledge($request, 'CBS-123', null);

    expect(stageOf($request))->toBe('completed')
        ->and(WorkflowEvent::query()->where('instance_id', $request->workflow_instance_id)->where('action', 'system_accepted')->count())->toBe(1);
});

test('referral only from desk, compliance or manager stages', function (): void {
    $review = app(AccountOpeningReview::class);
    $request = completeAof($this, $this->maker);
    $this->workflow->submit($request, $this->maker);
    $this->checker->givePermissionTo('forward account openings');

    expect($review->canRefer($request->fresh(), $this->checker))->toBeFalse();

    $request = AofActors::act($request, $this->checker, 'approve');
    expect($review->canRefer($request, $this->officer))->toBeFalse();

    $this->workflow->engine()->pick($this->workflow->instance($request), $this->officer);
    expect($review->canRefer($request->fresh(), $this->officer))->toBeTrue()
        ->and($review->canRefer($request->fresh(), $this->officerTwo))->toBeFalse()
        ->and($review->canRefer($request->fresh(), $this->manager))->toBeTrue();

    $referral = $review->refer($request->fresh(), $this->officer, ['to_user_id' => $this->compliance->id, 'purpose' => 'Please check the source of funds']);
    expect($referral)->toBeInstanceOf(AccountOpeningReferral::class)
        ->and(actionsOf($request, $this->officer))->toBe([])
        ->and(fn () => AofActors::act($request, $this->officer, 'send_to_compliance', ['reason' => 'x']))->toThrow(AccountOpeningWorkflowException::class, 'on hold');
});

test('only a branch maker of the branch can start a request', function (): void {
    $other = User::factory()->create(['branch_id' => $this->branch->id]);
    $other->assignRole('branch');

    actAs($this, $other)->get(route('account-openings.create'))->assertForbidden();
    actAs($this, $this->checker)->get(route('account-openings.create'))->assertForbidden();
    actAs($this, $this->officer)->get(route('account-openings.create'))->assertForbidden();

    $request = completeAof($this, $this->maker);
    expect(stageOf($request))->toBe('maker');
});

test('old roles and permissions are removed by the migration', function (): void {
    expect(Role::query()->whereIn('name', ['aof-maker', 'aof-checker', 'aof-regional-approver', 'aof-crbd', 'aof-operations', 'aof-reviewer'])->count())->toBe(0)
        ->and(Permission::query()->whereIn('name', ['create account openings', 'edit account openings', 'submit account openings', 'delete account openings', 'verify account openings', 'approve account openings', 'unlock account openings', 'view account opening operations desk'])->count())->toBe(0)
        ->and(Role::findByName('aof-branch-maker')->permissions->pluck('name')->all())->toEqualCanonicalizing(['make account openings', 'view account openings', 'print account openings'])
        ->and(Role::findByName('branch')->permissions->pluck('name')->filter(fn ($name) => str_contains($name, 'account opening'))->values()->all())
        ->toEqualCanonicalizing(['view account openings', 'print account openings', 'view account opening dashboard'])
        ->and(Role::findByName('aof-desk-manager')->hasPermissionTo('push account openings to core banking'))->toBeTrue()
        ->and(RiskCategory::query()->orderBy('level')->pluck('code')->all())->toBe(['LOW', 'MEDIUM', 'HIGH']);
});

test('whoever filled in the form cannot check it, even when another maker clicked submit', function (): void {
    $makerTwo = User::factory()->create(['branch_id' => $this->branch->id]);
    $makerTwo->assignRole(['branch', 'aof-branch-maker']);
    $this->checker->assignRole('aof-branch-maker');
    $request = completeAof($this, $this->checker);

    $this->workflow->submit($request->fresh(), $makerTwo);

    expect(stageOf($request))->toBe('branch_check')
        ->and(actionsOf($request, $this->checker))->toBe([]);
});

test('the desk manager can decline a case core banking refused, but not one still waiting for an answer', function (): void {
    coreBankingAnswers(Http::response(['status' => 'queued'], 202));
    $waiting = AofActors::pushed($this, completeAof($this, $this->maker));
    expect(actionsOf($waiting, $this->manager))->toBe(['retry_push']);

    coreBankingAnswers(Http::response(['status' => 'rejected', 'errors' => ['cnic' => 'An account already exists']], 422));
    $refused = AofActors::pushed($this, completeAof($this, $this->maker));
    expect(actionsOf($refused, $this->manager))->toContain('decline');

    $refused = AofActors::act($refused, $this->manager, 'decline', ['reason' => 'Customer already has an account']);

    expect(stageOf($refused))->toBe('declined')
        ->and($refused->status)->toBe('declined');
});

test('the migration moves an installed route to the revised Compliance answers, and running cases follow it (#334)', function (): void {
    $version = WorkflowDefinition::query()->where('key', AofStandardRoute::KEY)->sole()->activeVersion;
    $stage = fn (string $key): int => (int) $version->stages()->where('key', $key)->value('id');
    $fromManager = ['all' => [['field' => 'previous_stage', 'op' => '=', 'value' => 'manager_confirm']]];
    // The route as version 1 installed it: every Compliance answer goes back to the sender.
    WorkflowTransition::query()->where('from_stage_id', $stage('compliance_review'))->where('action', 'clear')->sole()
        ->replicate()->fill(['to_stage_id' => $stage('desk_review')])->save();
    WorkflowTransition::query()->where('from_stage_id', $stage('compliance_review'))->where('action', 'clear')->where('to_stage_id', $stage('manager_confirm'))->sole()
        ->update(['priority' => 10, 'condition' => $fromManager]);
    WorkflowTransition::query()->where('from_stage_id', $stage('compliance_review'))->where('action', 'observe')->sole()
        ->replicate()->fill(['to_stage_id' => $stage('manager_confirm'), 'priority' => 10, 'condition' => $fromManager])->save();
    WorkflowTransition::query()->where('from_stage_id', $stage('desk_review'))->where('action', 'send_to_compliance')->sole()->update(['requires_fields' => null]);

    $request = AofActors::toDesk($this, completeAof($this, $this->maker));
    $this->workflow->engine()->pick($this->workflow->instance($request), $this->officer);
    $request = AofActors::act(AofActors::rate($this, $request), $this->officer, 'send_to_compliance', ['reason' => 'Large expected turnover']);

    (require database_path('migrations/2026_12_22_040907_route_compliance_answers_by_revised_diagram.php'))->up();

    $answers = WorkflowTransition::query()->where('from_stage_id', $stage('compliance_review'))->get()->groupBy('action');
    expect($answers['clear'])->toHaveCount(1)
        ->and($answers['observe'])->toHaveCount(1)
        ->and($answers['recommend_decline'])->toHaveCount(2)
        ->and(WorkflowTransition::query()->where('from_stage_id', $stage('desk_review'))->where('action', 'send_to_compliance')->sole()->requires_fields)->toBe(['risk_category.code']);

    $this->workflow->engine()->pick($this->workflow->instance($request), $this->compliance);
    expect(stageOf(AofActors::act($request, $this->compliance, 'clear', ['reason' => 'Screened, no match'])))->toBe('manager_confirm');
});
