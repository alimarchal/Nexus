<?php

use App\Exceptions\WorkflowException;
use App\Models\AccountOpeningRequest;
use App\Models\Branch;
use App\Models\RiskCategory;
use App\Models\User;
use App\Models\WorkflowEvent;
use App\Models\WorkflowInstance;
use App\Models\WorkflowObservation;
use App\Services\AccountOpeningWorkflow;
use App\Services\Workflow\ObservationService;
use App\Services\Workflow\Subjects\AccountOpeningSubject;
use Database\Seeders\BajkAccountOpeningSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\AofActors;

beforeEach(function (): void {
    coreBankingAnswers();
    Storage::fake('public');
    Storage::fake('local');
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(BajkAccountOpeningSeeder::class);
    AofActors::create($this);
    $this->observations = app(ObservationService::class);
    $this->workflow = app(AccountOpeningWorkflow::class);
});

/** The case at the desk, picked by the officer. */
function pickedAtDesk(object $test): AccountOpeningRequest
{
    $request = AofActors::toDesk($test, completeAof($test, $test->maker));
    $test->workflow->engine()->pick($test->workflow->instance($request), $test->officer);

    return $request->fresh();
}

function caseOf(AccountOpeningRequest $request): WorkflowInstance
{
    return app(AccountOpeningWorkflow::class)->instance($request->fresh());
}

function raiseOn(AccountOpeningRequest $request, User $by, string $body, ?string $field = 'contacts.mobile'): WorkflowObservation
{
    return app(ObservationService::class)->raise(caseOf($request), $by, ['field_key' => $field, 'field_label' => $field ? 'Mobile' : null, 'section' => $field ? 'Identification' : null, 'body' => $body]);
}

function eventNames(AccountOpeningRequest $request): array
{
    return WorkflowEvent::query()->where('instance_id', $request->fresh()->workflow_instance_id)->where('event', 'like', 'observation_%')->pluck('event')->all();
}

test('observations go down and come back up', function (): void {
    $request = pickedAtDesk($this);
    app(AccountOpeningSubject::class)->setRiskCategory($request, $this->officer, RiskCategory::query()->where('code', 'LOW')->sole());

    $first = raiseOn($request, $this->officer, 'Mobile number is missing');
    $second = raiseOn($request, $this->officer, 'Account title differs from the CNIC', null);
    expect($first->status)->toBe('draft')->and($first->raised_by_name)->toBe('Desk Officer')->and($first->raised_stage_key)->toBe('desk_review');

    $request = AofActors::act($request, $this->officer, 'observe');
    expect($first->fresh()->status)->toBe('open')->and($second->fresh()->status)->toBe('open')
        ->and($this->workflow->reviewStage($request))->toBe('branch_observation');

    $this->observations->reply($first->fresh(), $this->checker, 'Mobile added: 0300-1234567', []);
    expect(fn () => AofActors::act($request, $this->checker, 'answer_up'))->toThrow(WorkflowException::class, 'Answer every observation first.');

    $reply = $this->observations->reply($second->fresh(), $this->checker, 'Title is as per the CNIC copy, see attached', [UploadedFile::fake()->create('cnic.pdf', 80, 'application/pdf')]);
    expect($first->fresh()->status)->toBe('answered')->and($reply->user_name)->toBe('Branch Manager')->and($reply->getMedia('attachments'))->toHaveCount(1);

    $request = AofActors::act($request, $this->checker, 'answer_up');
    expect($this->workflow->reviewStage($request))->toBe('desk_review')
        ->and(fn () => AofActors::act($request, $this->officer, 'approve'))->toThrow(WorkflowException::class, 'Close every observation first.')
        ->and(fn () => $this->observations->close($first->fresh(), $this->officerTwo, null))->toThrow(WorkflowException::class);

    $this->observations->close($first->fresh(), $this->officer, 'Checked');
    $this->observations->close($second->fresh(), $this->officer, null);
    expect($first->fresh()->status)->toBe('closed')->and($first->fresh()->closed_by_name)->toBe('Desk Officer')->and($first->fresh()->close_note)->toBe('Checked');

    expect($this->workflow->reviewStage(AofActors::act($request, $this->officer, 'approve')))->toBe('manager_confirm')
        ->and(eventNames($request))->toBe(['observation_raised', 'observation_raised', 'observation_answered', 'observation_answered', 'observation_closed', 'observation_closed']);
});

test('only the holder of a review stage raises observations, and the branch only answers them', function (): void {
    $request = AofActors::toDesk($this, completeAof($this, $this->maker));

    expect(fn () => raiseOn($request, $this->officer, 'Not picked yet'))->toThrow(WorkflowException::class);
    $this->workflow->engine()->pick(caseOf($request), $this->officer);
    expect(fn () => raiseOn($request, $this->officerTwo, 'Not mine'))->toThrow(WorkflowException::class)
        ->and(fn () => raiseOn($request, $this->checker, 'Branch cannot raise'))->toThrow(WorkflowException::class);

    $observation = raiseOn($request, $this->officer, 'Mobile number is missing');
    expect(fn () => $this->observations->reply($observation, $this->checker, 'Too early', []))->toThrow(WorkflowException::class);

    $request = AofActors::act($request, $this->officer, 'observe');
    expect(fn () => $this->observations->reply($observation->fresh(), $this->officer, 'Desk cannot answer', []))->toThrow(WorkflowException::class)
        ->and(fn () => $this->observations->reply($observation->fresh(), $this->checker, '  ', []))->toThrow(WorkflowException::class);
});

test('manager observation travels through the desk to the branch', function (): void {
    $request = AofActors::toManager($this, completeAof($this, $this->maker));
    $managers = raiseOn($request, $this->manager, 'Source of funds unclear', null);

    $request = AofActors::act($request, $this->manager, 'observe');
    expect($this->workflow->reviewStage($request))->toBe('desk_review')
        ->and($managers->fresh()->status)->toBe('open')
        ->and(caseOf($request)->assigned_user_id)->toBe($this->officer->id);

    $request = AofActors::act($request, $this->officer, 'observe');
    expect($this->workflow->reviewStage($request))->toBe('branch_observation');

    $this->observations->reply($managers->fresh(), $this->checker, 'Salary slips attached', [UploadedFile::fake()->image('slip.jpg')]);
    $request = AofActors::act($request, $this->checker, 'answer_up');

    $this->observations->close($managers->fresh(), $this->officer, 'Seen the salary slips');
    $request = AofActors::act($request, $this->officer, 'approve');
    expect($this->workflow->reviewStage($request))->toBe('manager_confirm');

    $this->observations->reopen($managers->fresh(), $this->manager, 'Slips are not attested');
    expect($managers->fresh()->status)->toBe('open')
        ->and(fn () => AofActors::act($request, $this->manager, 'push_core_banking'))->toThrow(WorkflowException::class, 'Close every observation first.');

    $this->observations->close($managers->fresh(), $this->manager, 'Attested copies seen at the desk');
    expect($this->workflow->reviewStage(AofActors::act($request, $this->manager, 'push_core_banking')))->toBe('completed');
});

test('drafts are visible only to their author', function (): void {
    $request = pickedAtDesk($this);
    $draft = raiseOn($request, $this->officer, 'Still thinking about it');

    expect($this->observations->visibleTo(caseOf($request), $this->officer)->pluck('id')->all())->toBe([$draft->id])
        ->and($this->observations->visibleTo(caseOf($request), $this->manager)->all())->toBe([])
        ->and($this->observations->visibleTo(caseOf($request), $this->checker)->all())->toBe([]);

    expect(fn () => $this->observations->updateDraft($draft, $this->manager, ['body' => 'Hijack']))->toThrow(WorkflowException::class)
        ->and(fn () => $this->observations->deleteDraft($draft, $this->officerTwo))->toThrow(WorkflowException::class);

    $this->observations->updateDraft($draft, $this->officer, ['body' => 'Mobile number is missing']);
    expect($draft->fresh()->body)->toBe('Mobile number is missing');

    $other = raiseOn($request, $this->officer, 'Raised by mistake');
    $this->observations->deleteDraft($other, $this->officer);
    expect(WorkflowObservation::query()->whereKey($other->id)->exists())->toBeFalse();

    AofActors::act($request, $this->officer, 'observe');
    expect($this->observations->visibleTo(caseOf($request), $this->checker)->pluck('id')->all())->toBe([$draft->id])
        ->and(fn () => $this->observations->updateDraft($draft->fresh(), $this->officer, ['body' => 'Too late']))->toThrow(WorkflowException::class);
});

test('reply attachments are private', function (): void {
    $request = pickedAtDesk($this);
    $observation = raiseOn($request, $this->officer, 'Attach the utility bill');
    AofActors::act($request, $this->officer, 'observe');

    expect(fn () => $this->observations->reply($observation->fresh(), $this->checker, 'Bill', [UploadedFile::fake()->create('virus.exe', 10, 'application/x-msdownload')]))->toThrow(WorkflowException::class)
        ->and(fn () => $this->observations->reply($observation->fresh(), $this->checker, 'Bill', [UploadedFile::fake()->create('big.pdf', 6000, 'application/pdf')]))->toThrow(WorkflowException::class)
        ->and(fn () => $this->observations->reply($observation->fresh(), $this->checker, 'Bill', array_fill(0, 6, UploadedFile::fake()->image('bill.png'))))->toThrow(WorkflowException::class);

    actAs($this, $this->checker)->post(route('account-openings.observations.reply', [$request, $observation]), [
        'body' => 'Bill attached', 'files' => [UploadedFile::fake()->image('bill.png')],
    ])->assertSessionHas('success');
    $media = $observation->fresh()->replies->sole()->getFirstMedia('attachments');

    expect($media->disk)->toBe('local');
    Storage::disk('public')->assertMissing($media->getPathRelativeToRoot());

    $url = route('account-openings.observations.attachment', [$request, $media->id]);
    actAs($this, $this->officer)->get($url)->assertOk();
    $stranger = User::factory()->create(['branch_id' => Branch::factory()->create()->id]);
    $stranger->assignRole('branch');
    actAs($this, $stranger)->get($url)->assertNotFound();

    $otherRequest = completeAof($this, $this->maker);
    actAs($this, $this->officer)->get(route('account-openings.observations.attachment', [$otherRequest, $media->id]))->assertNotFound();
});

test('the observation routes raise, edit, delete, close and reopen through the request page', function (): void {
    $request = pickedAtDesk($this);

    actAs($this, $this->officer)->post(route('account-openings.observations.store', $request), ['field_key' => 'cif.full_name', 'field_label' => 'Full name', 'section' => 'Customer', 'body' => ''])
        ->assertSessionHasErrors('body');
    actAs($this, $this->officer)->post(route('account-openings.observations.store', $request), ['field_key' => 'cif.full_name', 'field_label' => 'Full name', 'section' => 'Customer', 'body' => 'Spelling'])
        ->assertSessionHas('success');
    $observation = WorkflowObservation::query()->sole();

    actAs($this, $this->officer)->put(route('account-openings.observations.update', [$request, $observation]), ['body' => 'Spelling of the surname'])->assertSessionHas('success');
    actAs($this, $this->officerTwo)->delete(route('account-openings.observations.destroy', [$request, $observation]))->assertSessionHas('error');
    expect($observation->fresh()->body)->toBe('Spelling of the surname');

    $observation->update(['status' => 'answered']);
    actAs($this, $this->officer)->post(route('account-openings.observations.close', [$request, $observation]), ['note' => 'Fine'])->assertSessionHas('success');
    actAs($this, $this->officer)->post(route('account-openings.observations.reopen', [$request, $observation]), ['note' => ''])->assertSessionHasErrors('note');
    actAs($this, $this->officer)->post(route('account-openings.observations.reopen', [$request, $observation]), ['note' => 'Look again'])->assertSessionHas('success');

    expect($observation->fresh()->status)->toBe('open')
        ->and(eventNames($request))->toBe(['observation_raised', 'observation_closed', 'observation_reopened']);
});

test('reopen blocks approve again', function (): void {
    $request = pickedAtDesk($this);
    app(AccountOpeningSubject::class)->setRiskCategory($request, $this->officer, RiskCategory::query()->where('code', 'LOW')->sole());
    $observation = raiseOn($request, $this->officer, 'Mobile number is missing');
    $request = AofActors::act($request, $this->officer, 'observe');
    $this->observations->reply($observation->fresh(), $this->checker, 'Added', []);
    $request = AofActors::act($request, $this->checker, 'answer_up');
    $this->observations->close($observation->fresh(), $this->officer, null);

    expect(fn () => $this->observations->reopen($observation->fresh(), $this->officer, ' '))->toThrow(WorkflowException::class);
    $this->observations->reopen($observation->fresh(), $this->officer, 'The number has 10 digits only');

    expect($observation->fresh()->status)->toBe('open')
        ->and(fn () => AofActors::act($request, $this->officer, 'approve'))->toThrow(WorkflowException::class, 'Close every observation first.');

    $request = AofActors::act($request, $this->officer, 'observe');
    expect($this->workflow->reviewStage($request))->toBe('branch_observation');
});

test('a draft left by an officer the case was taken from does not block the new holder', function (): void {
    $request = pickedAtDesk($this);
    raiseOn($request, $this->officer, 'Draft never sent');
    $this->workflow->engine()->reassign(caseOf($request), $this->manager, $this->officerTwo, 'On leave');
    app(AccountOpeningSubject::class)->setRiskCategory($request->fresh(), $this->officerTwo, RiskCategory::query()->where('code', 'LOW')->firstOrFail());

    AofActors::act($request, $this->officerTwo, 'approve');

    expect($this->workflow->reviewStage($request->fresh()))->toBe('manager_confirm');
});
