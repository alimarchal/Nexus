<?php

use App\Models\AccountOpeningRequest;
use App\Services\AccountOpeningWorkflow;
use App\Services\Workflow\ObservationService;
use App\Support\AccountOpeningEditTarget;
use Database\Seeders\BajkAccountOpeningSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Storage;
use Tests\Support\AofActors;

/*
 * Issue #298: a form sent back to the inputter has an "Edit form" button next to the reason, and each open observation
 * has an Edit link to the step it is about. Only the inputter who may edit the form sees them.
 */
beforeEach(function (): void {
    coreBankingAnswers();
    Storage::fake('public');
    Storage::fake('local');
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(BajkAccountOpeningSeeder::class);
    AofActors::create($this);
    $this->workflow = app(AccountOpeningWorkflow::class);
});

function returnedByChecker(object $test): AccountOpeningRequest
{
    $request = completeAof($test, $test->maker);
    $test->workflow->submit($request->fresh(), $test->maker);

    return AofActors::act($request, $test->checker, 'return', ['reason' => 'CNIC copy is not clear'])->fresh();
}

test('the inputter gets an Edit form button next to the reason of a returned form, opening step 1', function (): void {
    $request = returnedByChecker($this);
    $editUrl = route('account-openings.steps.edit', [$request, 'cif', 'return' => 'form']);

    actAs($this, $this->maker)->get(route('account-openings.show', $request))->assertOk()
        ->assertSee('data-returned-box', false)
        ->assertSee('href="'.e($editUrl).'" class="ak-btn ak-btn-primary shrink-0" data-edit-returned-form', false)
        ->assertDontSee('Review the form');

    actAs($this, $this->maker)->get($editUrl)->assertOk()->assertSee('Save &amp; back to the form', false);
});

test('approvers do not see the Edit form button, and an edit by them is refused', function (): void {
    $request = returnedByChecker($this);

    actAs($this, $this->checker)->get(route('account-openings.show', $request))->assertOk()
        ->assertSee('data-returned-box', false)
        ->assertDontSee('data-edit-returned-form', false);

    actAs($this, $this->checker)->put(route('account-openings.steps.update', [$request, 'cif']), ['title' => 'Mr.'])
        ->assertForbidden();
});

test('an observation passed down from the desk gets an Edit link to the step it is about', function (): void {
    $request = AofActors::toDesk($this, completeAof($this, $this->maker));
    $this->workflow->engine()->pick($this->workflow->instance($request), $this->officer);
    $observation = app(ObservationService::class)->raise($this->workflow->instance($request->fresh()), $this->officer, [
        'field_key' => 'account.currency', 'field_label' => 'Currency', 'section' => 'Account', 'body' => 'Currency should be PKR',
    ]);
    $request = AofActors::act($request->fresh(), $this->officer, 'observe');
    $request = AofActors::act($request, $this->checker, 'send_to_maker', ['reason' => 'Change the currency'])->fresh();

    actAs($this, $this->maker)->get(route('account-openings.show', $request))->assertOk()
        ->assertSee('data-edit-observation="'.$observation->id.'"', false)
        ->assertSee(e(route('account-openings.steps.edit', [$request, 'account', 'return' => 'form'])), false)
        ->assertSee('data-observations-edit', false);

    actAs($this, $this->officer)->get(route('account-openings.show', $request))->assertOk()
        ->assertDontSee('data-edit-observation=', false)
        ->assertDontSee('data-edit-returned-form', false);
});

test('an observation on an old form field opens the section of that field', function (): void {
    $request = new AccountOpeningRequest(['form_edition' => AccountOpeningRequest::EDITION_OLD]);
    $request->id = '01a00000-0000-7000-8000-000000000000';

    expect(AccountOpeningEditTarget::forField($request, 'a1_name')['url'])->toEndWith('#personal')
        ->and(AccountOpeningEditTarget::forField($request, 'nature.nature_of_account')['url'])->toEndWith('#nature')
        ->and(AccountOpeningEditTarget::forField($request, null)['url'])->toEndWith('#header')
        ->and(AccountOpeningEditTarget::form($request)['label'])->toBe('1. Account Header');
});
