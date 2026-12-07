<?php

use App\Models\AccountOpeningRequest;
use App\Models\AccountPurpose;
use App\Models\Branch;
use App\Models\IncomeSource;
use App\Models\User;
use App\Models\WorkflowEvent;
use App\Services\AccountOpeningWorkflow;
use App\Services\CoreBanking\AccountOpeningPayload;
use App\Services\CoreBanking\CoreBankingSandbox;
use Database\Seeders\BajkAccountOpeningSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Support\AofActors;

beforeEach(function () {
    config(['core_banking.editions.new.endpoint' => null, 'core_banking.editions.old.endpoint' => null, 'core_banking.sandbox.enabled' => true, 'core_banking.sandbox.token' => null]);

    Storage::fake('public');

    Storage::fake('local');
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(BajkAccountOpeningSeeder::class);

    AofActors::create($this);
});

/**
 * A complete request taken through the route to the core banking stage while core banking is not reachable: approved,
 * locked and waiting to be sent.
 */
function approvedAof(mixed $test): AccountOpeningRequest
{
    config(['core_banking.sandbox.enabled' => false]);
    $request = AofActors::pushed($test, completeAof($test, $test->maker));
    config(['core_banking.sandbox.enabled' => true]);

    expect($request->status)->toBe('approved')->and($request->cbs_status)->toBe('pending');

    return $request;
}

/** Route pushes to the sandbox receiver (what the sandbox HTTP endpoint runs). */
function fakeSandbox(): void
{
    Http::fake(['*' => function (HttpRequest $request) {
        [$status, $body] = app(CoreBankingSandbox::class)->receive(json_decode($request->body(), true), $request->header('Idempotency-Key')[0] ?? null, $request->header('X-Nexus-Edition')[0] ?? 'new');

        return Http::response($body, $status);
    }]);
}

test('the document carries every sub-table, the references and every attachment of the request, and nothing of other customers', function () {
    $request = approvedAof($this);
    $other = completeAof($this, $this->maker);

    $document = app(AccountOpeningPayload::class)->build($request);

    expect($document['schema'])->toBe(AccountOpeningPayload::SCHEMA)
        ->and(app(AccountOpeningPayload::class)->verifyChecksum($document))->toBeTrue()
        ->and($document['roots']['customer_ids'][0])->toBe($request->customer_id)
        ->and(array_keys($document['records']))->toContain(
            'account_opening_requests', 'workflow_events', 'accounts', 'account_holders', 'customers',
            'customer_individuals', 'customer_identifications', 'customer_addresses', 'customer_contacts', 'customer_due_diligences',
        )
        ->and(collect($document['records']['customers'])->pluck('id')->all())->toBe([$request->customer_id])
        ->and(collect($document['records']['account_opening_requests'])->pluck('id')->all())->toBe([$request->id])
        ->and(collect($document['records'])->flatten(1)->pluck('customer_id')->filter()->unique()->all())->not->toContain($other->customer_id)
        ->and($document['references'])->toHaveKeys(['genders', 'currencies', 'account_products', 'branches'])
        ->and($document['request']['workflow']['approved_by']['name'])->toBe($this->manager->name)
        ->and($document['request']['workflow']['risk_category'])->toBe('LOW')
        ->and(collect($document['records']['workflow_events'])->pluck('action')->filter()->values()->all())->toBe(['submit', 'approve', 'approve', 'push_core_banking'])
        ->and(collect($document['records']['cdd_income_source'] ?? [])->pluck('income_source_id')->all())->toBe([IncomeSource::code('SALARIED')->value('id')])
        ->and(collect($document['records']['cdd_account_purpose'] ?? [])->pluck('account_purpose_id')->all())->toBe([AccountPurpose::code('SAVING')->value('id')]);

    $files = collect($document['attachments']);
    expect($files->pluck('field')->all())->toContain('signature_image_path', 'thumb_left_image_path');
    $files->each(function (array $file) {
        expect($file['missing'])->toBeFalse()
            ->and(hash('sha256', base64_decode($file['content_base64'])))->toBe($file['sha256']);
    });
});

test('an approved request is sent to the sandbox, accepted, logged and not sent twice', function () {
    fakeSandbox();
    $request = approvedAof($this);

    actAs($this, $this->manager)->post(route('account-openings.core-banking.push', $request))->assertSessionHas('success');

    $request->refresh();
    expect($request->cbs_status)->toBe('acknowledged')
        ->and($request->cbs_reference)->toStartWith('SBX-')
        ->and($request->cbs_attempts)->toBe(1)
        ->and($request->cbsTransmissions()->count())->toBe(1)
        ->and($request->cbsTransmissions()->first()->attachments)->toBeGreaterThan(0)
        ->and(WorkflowEvent::where('instance_id', $request->workflow_instance_id)->where('event', 'cbs_acknowledged')->exists())->toBeTrue()
        ->and(app(AccountOpeningWorkflow::class)->reviewStage($request))->toBe('completed');

    Http::assertSent(fn (HttpRequest $sent) => $sent->hasHeader('Idempotency-Key') && $sent->hasHeader('X-Payload-Sha256')
        && $sent->header('X-Nexus-Edition')[0] === 'new' && str_contains($sent->url(), '/sandbox/new/'));
    expect($request->cbsTransmissions()->first()->edition)->toBe('new');

    actAs($this, $this->manager)->post(route('account-openings.core-banking.push', $request))->assertSessionHas('error');
    expect($request->fresh()->cbs_attempts)->toBe(1);

    actAs($this, $this->manager)->get(route('account-openings.show', $request))
        ->assertSee('Accepted by core banking')->assertSee($request->cbs_reference);
});

test('a failed push is recorded and can be sent again', function () {
    Http::fake(['*' => Http::sequence()->push(['status' => 'rejected', 'errors' => ['cnic' => 'Down']], 503)->push(['status' => 'accepted', 'reference' => 'CBS-77'], 200)]);
    $request = approvedAof($this);

    actAs($this, $this->manager)->post(route('account-openings.core-banking.push', $request))->assertSessionHas('error');
    expect($request->fresh()->cbs_status)->toBe('failed')->and($request->fresh()->cbs_last_error)->toContain('503');

    actAs($this, $this->manager)->post(route('account-openings.core-banking.push', $request))->assertSessionHas('success');
    expect($request->fresh()->cbs_status)->toBe('acknowledged')
        ->and($request->fresh()->cbs_reference)->toBe('CBS-77')
        ->and($request->fresh()->cbs_attempts)->toBe(2);

    $keys = collect(Http::recorded())->map(fn (array $pair) => $pair[0]->header('Idempotency-Key')[0] ?? null)->unique()->values();
    expect($keys)->toHaveCount(1)->and($keys[0])->toStartWith('aof-'.$request->id.'-');
});

test('only approved requests are sent and only with the push permission', function () {
    fakeSandbox();
    $request = completeAof($this, $this->maker);
    submitAs($this, $this->maker, $request);

    actAs($this, $this->manager)->post(route('account-openings.core-banking.push', $request))->assertSessionHas('error');
    actAs($this, $this->maker)->post(route('account-openings.core-banking.push', $request))->assertForbidden();

    expect($request->fresh()->cbs_status)->toBeNull();
    Http::assertNothingSent();
});

test('the sandbox endpoint checks the checksum and the attachments', function () {
    $request = approvedAof($this);
    $document = app(AccountOpeningPayload::class)->build($request);

    $this->postJson(route('api.core-banking.sandbox.receive', ['edition' => 'new']), $document)->assertOk()->assertJsonPath('status', 'accepted');

    $tampered = $document;
    $tampered['records']['customer_individuals'][0]['full_name'] = 'Someone Else';
    $this->postJson(route('api.core-banking.sandbox.receive', ['edition' => 'new']), $tampered)->assertUnprocessable()->assertJsonPath('errors.checksum', 'The checksum does not match the document.');

    // A stored file that has gone missing is sent as missing=true without a hash: the sandbox refuses it.
    $signature = collect($document['attachments'])->firstWhere('field', 'signature_image_path');
    $row = collect($document['records'][$signature['table']])->firstWhere('id', $signature['row_id']);
    Storage::disk('local')->delete($row['signature_image_path']);
    $broken = app(AccountOpeningPayload::class)->build($request->fresh());
    $index = collect($broken['attachments'])->search(fn (array $file) => $file['missing']);
    $this->postJson(route('api.core-banking.sandbox.receive', ['edition' => 'new']), $broken)->assertUnprocessable()->assertJsonValidationErrorFor("attachments.{$index}", 'errors');

    config(['core_banking.sandbox.enabled' => false]);
    $this->postJson(route('api.core-banking.sandbox.receive', ['edition' => 'new']), $document)->assertNotFound();
});

test('the core banking system can pull approved requests, download files and acknowledge them once', function () {
    $request = approvedAof($this);
    $draft = completeAof($this, $this->maker);

    Sanctum::actingAs($this->manager, ['cbs:all']);

    $list = $this->getJson(route('api.core-banking.account-openings.index', ['cbs_status' => 'pending']))->assertOk();
    expect(collect($list->json('data'))->pluck('id')->all())->toBe([$request->id]);

    $this->getJson(route('api.core-banking.account-openings.show', $draft))->assertNotFound();

    $document = $this->getJson(route('api.core-banking.account-openings.show', $request))->assertOk()->json();
    expect($document['request']['request_number'])->toBe($request->request_number);

    $file = $document['attachments'][0];
    $download = $this->get(route('api.core-banking.account-openings.attachments.show', [$request, $file['id']]))->assertOk();
    expect(hash('sha256', $download->getContent()))->toBe($file['sha256']);

    $this->postJson(route('api.core-banking.account-openings.acknowledge', $request), ['reference' => 'CBS-1'])->assertOk()->assertJsonPath('status', 'acknowledged');
    $this->postJson(route('api.core-banking.account-openings.acknowledge', $request), ['reference' => 'CBS-1'])->assertOk()->assertJsonPath('status', 'already_acknowledged');
    $this->postJson(route('api.core-banking.account-openings.acknowledge', $request), ['reference' => 'CBS-2'])->assertStatus(409);

    expect($request->fresh()->cbs_reference)->toBe('CBS-1');
});

test('the pull API needs the push permission and keeps to the token user\'s branches', function () {
    $request = approvedAof($this);

    Sanctum::actingAs($this->maker, ['cbs:all']);
    $this->getJson(route('api.core-banking.account-openings.index'))->assertForbidden();

    $otherBranchUser = User::factory()->create(['branch_id' => Branch::factory()->create()->id]);
    $otherBranchUser->assignRole('branch');
    $otherBranchUser->givePermissionTo('push account openings to core banking');
    Sanctum::actingAs($otherBranchUser, ['cbs:all']);
    $this->getJson(route('api.core-banking.account-openings.show', $request))->assertNotFound();
});

test('the command sends every pending approved request', function () {
    fakeSandbox();
    $first = approvedAof($this);
    $second = approvedAof($this);

    $this->artisan('aof:push-core-banking', ['--pending' => true])->assertSuccessful();

    expect($first->fresh()->cbs_status)->toBe('acknowledged')->and($second->fresh()->cbs_status)->toBe('acknowledged');
});

test('the command finds a request by its request number (not only by id)', function () {
    fakeSandbox();
    $request = approvedAof($this);

    $this->artisan('aof:push-core-banking', ['request' => $request->request_number])->assertSuccessful();

    expect($request->fresh()->cbs_status)->toBe('acknowledged');
});
