<?php

use App\Exceptions\AccountOpeningWorkflowException;
use App\Models\AccountOpeningComment;
use App\Models\AccountOpeningReferral;
use App\Models\AccountOpeningRequest;
use App\Models\Division;
use App\Models\RiskCategory;
use App\Models\User;
use App\Models\WorkflowEvent;
use App\Services\Workflow\Subjects\AccountOpeningSubject;
use Database\Seeders\BajkAccountOpeningSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Storage;
use Tests\Support\AofActors;

beforeEach(function () {
    coreBankingAnswers();
    Storage::fake('public');
    Storage::fake('local');
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(BajkAccountOpeningSeeder::class);

    AofActors::create($this);
    // The desk officer who holds the case is the one who refers it.
    $this->operations = $this->officer;

    $this->complianceDivision = Division::factory()->create(['name' => 'Compliance Division', 'short_name' => 'CD']);
    $this->risk = Division::factory()->create(['name' => 'Risk Management Division', 'short_name' => 'RMD']);
    $reviewerPermissions = ['view account openings', 'comment account openings', 'forward account openings'];
    $this->reviewer = User::factory()->create(['division_id' => $this->complianceDivision->id]);
    $this->reviewer->givePermissionTo($reviewerPermissions);
    $this->riskReviewer = User::factory()->create(['division_id' => $this->risk->id]);
    $this->riskReviewer->givePermissionTo($reviewerPermissions);
});

/** A case the desk officer has picked at the Operations desk. */
function approvedForReview(mixed $test): AccountOpeningRequest
{
    $request = AofActors::toDesk($test, completeAof($test, $test->maker));
    actAs($test, $test->officer)->post(route('account-openings.workflow.pick', $request))->assertSessionHas('success');

    return $request->fresh();
}

function referTo(mixed $test, AccountOpeningRequest $request, array $data = []): AccountOpeningReferral
{
    actAs($test, $test->operations)->post(route('account-openings.referrals.store', $request), [
        'to_division_id' => $test->complianceDivision->id, 'purpose' => 'High-risk customer: check the source of funds.', 'priority' => 'high', ...$data,
    ])->assertSessionHas('success');

    return AccountOpeningReferral::query()->where('account_opening_request_id', $request->id)->latest('id')->firstOrFail();
}

function auditEvents(AccountOpeningRequest $request): array
{
    return WorkflowEvent::query()->where('instance_id', $request->fresh()->workflow_instance_id)->pluck('event')->all();
}

test('the desk officer refers a case to a division; it is on hold until it comes back', function () {
    $request = approvedForReview($this);
    $referral = referTo($this, $request);

    expect($referral->status)->toBe('open')->and($referral->stage)->toBe('desk_review')->and($request->fresh()->hasOpenReferral())->toBeTrue();

    expect(fn () => AofActors::act($request, $this->officer, 'send_to_compliance', ['reason' => 'x']))->toThrow(AccountOpeningWorkflowException::class, 'on hold');

    actAs($this, $this->officer)->get(route('account-openings.inbox', ['tab' => 'mine']))->assertOk()
        ->assertSee($request->request_number)->assertSee('data-on-hold', false);

    expect(auditEvents($request))->toContain('referred');
});

test('only the reviewer comments, drafts stay private until submitted, and returning ends the hold', function () {
    $request = approvedForReview($this);
    $referral = referTo($this, $request);

    // The reviewer (another division, no branch) now sees the request; another reviewer does not.
    actAs($this, $this->reviewer)->get(route('account-openings.show', $request))->assertOk()->assertSee('Review mode');
    actAs($this, $this->riskReviewer)->get(route('account-openings.show', $request))->assertNotFound();
    actAs($this, $this->reviewer)->get(route('account-openings.reviews.inbox'))->assertSee($request->request_number);

    $saved = actAs($this, $this->reviewer)->postJson(route('account-openings.comments.save', $request), [
        'field_key' => 'customer_information_cif.name', 'field_label' => 'Name', 'section' => 'Customer Information (CIF)', 'kind' => 'objection', 'body' => 'Name differs from the CNIC.',
    ])->assertOk()->json('comment');
    actAs($this, $this->reviewer)->postJson(route('account-openings.comments.save', $request), ['id' => $saved['id'], 'field_key' => 'customer_information_cif.name', 'kind' => 'objection', 'body' => 'Name differs from the CNIC copy.'])->assertOk();

    // Others cannot comment, and do not see the draft.
    actAs($this, $this->operations)->postJson(route('account-openings.comments.save', $request), ['field_key' => 'x', 'kind' => 'observation', 'body' => 'Nope'])->assertForbidden();
    expect(actAs($this, $this->operations)->getJson(route('account-openings.comments.index', $request))->json('comments'))->toBe([]);

    // Reviewers only comment: no edit.
    actAs($this, $this->reviewer)->post(route('account-openings.submit', $request))->assertForbidden();

    actAs($this, $this->reviewer)->post(route('account-openings.comments.submit', $request))->assertSessionHas('success');
    expect(AccountOpeningComment::query()->first())->status->toBe('submitted')->body->toBe('Name differs from the CNIC copy.');
    expect(actAs($this, $this->operations)->getJson(route('account-openings.comments.index', $request))->json('comments.0.kind'))->toBe('objection');

    actAs($this, $this->reviewer)->post(route('account-openings.referrals.return', [$request, $referral]), ['response' => 'Objection noted.'])->assertRedirect(route('account-openings.reviews.inbox'));
    expect($referral->fresh()->status)->toBe('returned')->and($request->fresh()->hasOpenReferral())->toBeFalse();

    // Once returned the reviewer can no longer comment.
    actAs($this, $this->reviewer)->postJson(route('account-openings.comments.save', $request), ['field_key' => 'x', 'kind' => 'observation', 'body' => 'Late'])->assertForbidden();

    $comment = AccountOpeningComment::query()->first();
    actAs($this, $this->operations)->post(route('account-openings.comments.resolve', [$request, $comment]), ['resolution' => 'CNIC copy re-checked, name matches.'])->assertSessionHas('success');
    expect($comment->fresh()->status)->toBe('resolved');

    expect(auditEvents($request))->toContain('referred', 'comments_submitted', 'referral_returned', 'comment_resolved');
});

test('a forwarded review goes back to the reviewer who forwarded it, then to the sender', function () {
    $request = approvedForReview($this);
    $first = referTo($this, $request);

    actAs($this, $this->reviewer)->post(route('account-openings.referrals.forward', [$request, $first]), [
        'to_user_id' => $this->riskReviewer->id, 'purpose' => 'Please assess the risk rating too.',
    ])->assertSessionHas('success');
    $second = AccountOpeningReferral::query()->where('account_opening_request_id', $request->id)->latest('id')->first();
    expect($first->fresh()->status)->toBe('forwarded')->and($second->parent_id)->toBe($first->id)->and($second->to_user_id)->toBe($this->riskReviewer->id);

    actAs($this, $this->reviewer)->postJson(route('account-openings.comments.save', $request), ['field_key' => 'x', 'kind' => 'observation', 'body' => 'Not mine now'])->assertForbidden();

    actAs($this, $this->riskReviewer)->post(route('account-openings.referrals.return', [$request, $second]), ['response' => 'Medium risk.'])->assertRedirect();
    expect($second->fresh()->status)->toBe('returned')->and($first->fresh()->status)->toBe('open')->and($request->fresh()->hasOpenReferral())->toBeTrue();

    actAs($this, $this->reviewer)->post(route('account-openings.referrals.return', [$request, $first]))->assertRedirect();
    expect($request->fresh()->hasOpenReferral())->toBeFalse();
});

test('the sender may recall a review, and a request already on hold cannot be sent twice', function () {
    $request = approvedForReview($this);
    $referral = referTo($this, $request);

    actAs($this, $this->operations)->post(route('account-openings.referrals.store', $request), ['to_division_id' => $this->risk->id, 'purpose' => 'Second opinion please.'])->assertSessionHas('error');
    actAs($this, $this->reviewer)->post(route('account-openings.referrals.recall', [$request, $referral]))->assertSessionHas('error');

    actAs($this, $this->operations)->post(route('account-openings.referrals.recall', [$request, $referral]), ['reason' => 'Sent by mistake'])->assertSessionHas('success');
    expect($referral->fresh()->status)->toBe('recalled')->and($request->fresh()->hasOpenReferral())->toBeFalse();
});

test('a request on hold cannot move: the desk manager cannot push it either', function () {
    $request = approvedForReview($this);
    app(AccountOpeningSubject::class)->setRiskCategory($request, $this->officer, RiskCategory::query()->where('code', 'LOW')->sole());
    $request = AofActors::act($request, $this->officer, 'approve');
    $this->operations = $this->manager;
    referTo($this, $request);

    expect(fn () => AofActors::act($request, $this->manager, 'push_core_banking'))->toThrow(AccountOpeningWorkflowException::class, 'on hold');
    expect($request->fresh()->status)->toBe('under_review');
});

test('a case before the desk cannot be sent for review and a division without reviewers is refused', function () {
    $request = completeAof($this, $this->maker);
    $empty = Division::factory()->create(['name' => 'Audit Division', 'short_name' => 'AID']);

    submitAs($this, $this->maker, $request);
    actAs($this, $this->officer)->post(route('account-openings.referrals.store', $request), ['to_division_id' => $this->complianceDivision->id, 'purpose' => 'Check it'])->assertSessionHas('error');
    actAs($this, $this->maker)->post(route('account-openings.referrals.store', $request), ['to_division_id' => $this->complianceDivision->id, 'purpose' => 'Check it'])->assertForbidden();

    $request = AofActors::act($request, $this->checker, 'approve');
    actAs($this, $this->officer)->post(route('account-openings.workflow.pick', $request));
    actAs($this, $this->officer)->post(route('account-openings.referrals.store', $request), ['to_division_id' => $empty->id, 'purpose' => 'Check it'])->assertSessionHas('error', fn ($m) => str_contains($m, 'Nobody in that division'));
});

test('the print carries the workflow, referrals, submitted comments, core banking calls and the timeline', function () {
    $request = approvedForReview($this);
    referTo($this, $request);
    actAs($this, $this->reviewer)->postJson(route('account-openings.comments.save', $request), ['field_key' => 'cif.name', 'field_label' => 'Name', 'kind' => 'objection', 'body' => 'Name differs from the CNIC.'])->assertOk();
    actAs($this, $this->reviewer)->post(route('account-openings.comments.submit', $request))->assertSessionHas('success');
    actAs($this, $this->reviewer)->postJson(route('account-openings.comments.save', $request), ['field_key' => 'cif.cnic', 'kind' => 'observation', 'body' => 'Still a private draft.'])->assertOk();

    actAs($this, $this->operations)->get(route('account-openings.print', $request))->assertOk()
        ->assertSee('data-print-workflow', false)->assertSee('data-print-cbs', false)->assertSee('data-print-timeline', false)
        ->assertSee('Referred for comments')
        ->assertSee('High-risk customer: check the source of funds.')
        ->assertSee('Name differs from the CNIC.')
        ->assertDontSee('Still a private draft.')
        ->assertSee($this->operations->name);
});
