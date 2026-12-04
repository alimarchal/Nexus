<?php

use App\Models\AccountOpeningComment;
use App\Models\AccountOpeningHistory;
use App\Models\AccountOpeningReferral;
use App\Models\AccountOpeningRequest;
use App\Models\Branch;
use App\Models\Division;
use App\Models\User;
use Database\Seeders\BajkAccountOpeningSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    config(['account_opening.regional_approval.enabled' => false, 'core_banking.sandbox.enabled' => true]);
    Storage::fake('public');
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(BajkAccountOpeningSeeder::class);

    $this->branch = Branch::factory()->create();
    $this->maker = User::factory()->create(['branch_id' => $this->branch->id]);
    $this->maker->assignRole('branch');
    $this->operations = User::factory()->create();
    $this->operations->assignRole(['head-office', 'aof-operations']);

    $this->compliance = Division::factory()->create(['name' => 'Compliance Division', 'short_name' => 'CD']);
    $this->risk = Division::factory()->create(['name' => 'Risk Management Division', 'short_name' => 'RMD']);
    $this->reviewer = User::factory()->create(['division_id' => $this->compliance->id]);
    $this->reviewer->assignRole('aof-reviewer');
    $this->riskReviewer = User::factory()->create(['division_id' => $this->risk->id]);
    $this->riskReviewer->assignRole('aof-reviewer');
});

function approvedForReview(mixed $test): AccountOpeningRequest
{
    $request = completeAof($test, $test->maker);
    submitAs($test, $test->maker, $request);
    actAs($test, $test->operations)->post(route('account-openings.approve', $request))->assertSessionHasNoErrors();

    return $request->fresh();
}

function referTo(mixed $test, AccountOpeningRequest $request, array $data = []): AccountOpeningReferral
{
    actAs($test, $test->operations)->post(route('account-openings.referrals.store', $request), [
        'to_division_id' => $test->compliance->id, 'purpose' => 'High-risk customer: check the source of funds.', 'priority' => 'high', ...$data,
    ])->assertSessionHas('success');

    return AccountOpeningReferral::query()->where('account_opening_request_id', $request->id)->latest('id')->firstOrFail();
}

test('operations sends an approved request to compliance; it is on hold until it comes back', function () {
    Http::fake();
    $request = approvedForReview($this);
    $referral = referTo($this, $request);

    expect($referral->status)->toBe('open')->and($referral->stage)->toBe('operations')->and($request->fresh()->hasOpenReferral())->toBeTrue();

    actAs($this, $this->operations)->post(route('account-openings.core-banking.push', $request))->assertSessionHas('error', fn ($m) => str_contains($m, 'for review'));
    Http::assertNothingSent();

    actAs($this, $this->operations)->get(route('account-openings.desk', ['tab' => 'hold']))->assertSee($request->request_number);
    actAs($this, $this->operations)->get(route('account-openings.desk', ['tab' => 'ready']))->assertDontSee($request->request_number);
    expect(AccountOpeningHistory::query()->where('account_opening_request_id', $request->id)->where('event', 'referred')->exists())->toBeTrue();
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

    $events = AccountOpeningHistory::query()->where('account_opening_request_id', $request->id)->pluck('event')->all();
    expect($events)->toContain('referred', 'comments_submitted', 'referral_returned', 'comment_resolved');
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

test('a request with the checker is on hold while referred: the checker cannot decide on it', function () {
    $request = completeAof($this, $this->maker);
    submitAs($this, $this->maker, $request);
    referTo($this, $request);

    actAs($this, $this->operations)->post(route('account-openings.approve', $request))->assertSessionHas('error');
    expect($request->fresh()->status)->not->toBe('approved');
});

test('a draft cannot be sent for review and a division without reviewers is refused', function () {
    $request = completeAof($this, $this->maker);
    $empty = Division::factory()->create(['name' => 'Audit Division', 'short_name' => 'AID']);

    actAs($this, $this->operations)->post(route('account-openings.referrals.store', $request), ['to_division_id' => $this->compliance->id, 'purpose' => 'Check it'])->assertSessionHas('error');

    submitAs($this, $this->maker, $request);
    actAs($this, $this->operations)->post(route('account-openings.referrals.store', $request), ['to_division_id' => $empty->id, 'purpose' => 'Check it'])->assertSessionHas('error', fn ($m) => str_contains($m, 'Nobody in that division'));
    actAs($this, $this->maker)->post(route('account-openings.referrals.store', $request), ['to_division_id' => $this->compliance->id, 'purpose' => 'Check it'])->assertForbidden();
});

test('the print carries the workflow, referrals, submitted comments, core banking calls and the timeline', function () {
    $request = approvedForReview($this);
    referTo($this, $request);
    actAs($this, $this->reviewer)->postJson(route('account-openings.comments.save', $request), ['field_key' => 'cif.name', 'field_label' => 'Name', 'kind' => 'objection', 'body' => 'Name differs from the CNIC.'])->assertOk();
    actAs($this, $this->reviewer)->post(route('account-openings.comments.submit', $request))->assertSessionHas('success');
    actAs($this, $this->reviewer)->postJson(route('account-openings.comments.save', $request), ['field_key' => 'cif.cnic', 'kind' => 'observation', 'body' => 'Still a private draft.'])->assertOk();

    actAs($this, $this->operations)->get(route('account-openings.print', $request))->assertOk()
        ->assertSee('data-print-workflow', false)->assertSee('data-print-cbs', false)->assertSee('data-print-timeline', false)
        ->assertSee('High-risk customer: check the source of funds.')
        ->assertSee('Name differs from the CNIC.')
        ->assertDontSee('Still a private draft.')
        ->assertSee('Referred for comments')
        ->assertSee($this->operations->name);
});
