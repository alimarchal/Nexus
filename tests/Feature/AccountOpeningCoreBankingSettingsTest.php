<?php

use App\Models\AccountOpeningRequest;
use App\Models\AppSetting;
use App\Models\Branch;
use App\Models\User;
use App\Services\CoreBanking\AccountOpeningPayload;
use App\Services\CoreBanking\CoreBankingSandbox;
use App\Services\CoreBanking\CoreBankingSettings;
use Database\Seeders\BajkAccountOpeningSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    config(['account_opening.regional_approval.enabled' => false, 'core_banking.editions.new.endpoint' => null, 'core_banking.editions.old.endpoint' => null,
        'core_banking.editions.new.token' => null, 'core_banking.editions.old.token' => null, 'core_banking.sandbox.enabled' => true, 'core_banking.sandbox.token' => null]);

    Storage::fake('public');
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(BajkAccountOpeningSeeder::class);

    $this->branch = Branch::factory()->create();
    $this->maker = User::factory()->create(['branch_id' => $this->branch->id]);
    $this->maker->assignRole('branch');
    $this->checker = User::factory()->create();
    $this->checker->assignRole('head-office');
    $this->operations = User::factory()->create();
    $this->operations->assignRole('aof-operations');
    $this->admin = User::factory()->create();
    $this->admin->assignRole('super-admin');
});

function approvedForSettings(mixed $test, string $edition = 'new'): AccountOpeningRequest
{
    $request = completeAof($test, $test->maker);
    submitAs($test, $test->maker, $request);
    actAs($test, $test->checker)->post(route('account-openings.approve', $request))->assertSessionHasNoErrors();
    if ($edition === 'old') {
        $request->forceFill(['form_edition' => 'old'])->saveQuietly();
    }

    return $request->fresh();
}

/** @return array<string, mixed> */
function cbsSettingsForm(array $overrides = []): array
{
    return array_replace_recursive([
        'enabled' => '1', 'attachment_max_kb' => 2048, 'sandbox_enabled' => '1',
        'new' => ['label' => 'New CBS (T24)', 'enabled' => '1', 'endpoint' => 'https://cbs-new.bank.test/aof', 'token' => 'new-secret-token', 'timeout' => 20, 'attachments' => 'inline'],
        'old' => ['label' => 'Old CBS', 'enabled' => '1', 'endpoint' => 'https://cbs-old.bank.test/aof', 'token' => 'old-secret-token', 'timeout' => 40, 'attachments' => 'reference'],
    ], $overrides);
}

test('only users with the core banking settings permission open and save the settings', function () {
    actAs($this, $this->maker)->get(route('settings.core-banking.show'))->assertForbidden();
    actAs($this, $this->operations)->put(route('settings.core-banking.update'), cbsSettingsForm())->assertForbidden();

    actAs($this, $this->admin)->get(route('settings.core-banking.show'))->assertOk()->assertSee('New core banking system')->assertSee('Old core banking system');
});

test('each edition keeps its own endpoint, token, timeout and attachments; tokens are encrypted and never shown', function () {
    actAs($this, $this->admin)->put(route('settings.core-banking.update'), cbsSettingsForm())->assertRedirect(route('settings.core-banking.show'));

    $settings = app(CoreBankingSettings::class);
    expect($settings->endpoint('new'))->toBe('https://cbs-new.bank.test/aof')
        ->and($settings->endpoint('old'))->toBe('https://cbs-old.bank.test/aof')
        ->and($settings->token('new'))->toBe('new-secret-token')
        ->and($settings->token('old'))->toBe('old-secret-token')
        ->and($settings->timeout('old'))->toBe(40)
        ->and($settings->attachments('old'))->toBe('reference')
        ->and($settings->label('new'))->toBe('New CBS (T24)');

    $stored = AppSetting::query()->where('key', 'core_banking.editions.new.token')->first();
    expect($stored->is_encrypted)->toBeTrue()->and($stored->value)->not->toContain('new-secret-token');

    actAs($this, $this->admin)->get(route('settings.core-banking.show'))->assertOk()->assertDontSee('new-secret-token')->assertDontSee('old-secret-token');

    // A blank token keeps the saved one; "remove" clears it.
    actAs($this, $this->admin)->put(route('settings.core-banking.update'), cbsSettingsForm(['new' => ['token' => ''], 'old' => ['token' => '', 'token_clear' => '1']]));
    expect(app(CoreBankingSettings::class)->token('new'))->toBe('new-secret-token')
        ->and(app(CoreBankingSettings::class)->hasToken('old'))->toBeFalse();

    actAs($this, $this->admin)->put(route('settings.core-banking.update'), cbsSettingsForm(['new' => ['endpoint' => 'ftp://nope', 'timeout' => 999]]))
        ->assertSessionHasErrors(['new.endpoint', 'new.timeout']);
});

test('a new-form request goes to the new system and an old-form request to the old one, each with its own token', function () {
    actAs($this, $this->admin)->put(route('settings.core-banking.update'), cbsSettingsForm());
    Http::fake([
        'cbs-new.bank.test/*' => Http::response(['status' => 'accepted', 'reference' => 'NEW-1']),
        'cbs-old.bank.test/*' => Http::response(['status' => 'accepted', 'reference' => 'OLD-1']),
    ]);
    $new = approvedForSettings($this);
    $old = approvedForSettings($this, 'old');

    actAs($this, $this->operations)->post(route('account-openings.core-banking.push', $new))->assertSessionHas('success');
    actAs($this, $this->operations)->post(route('account-openings.core-banking.push', $old))->assertSessionHas('success');

    expect($new->fresh()->cbs_reference)->toBe('NEW-1')->and($old->fresh()->cbs_reference)->toBe('OLD-1')
        ->and($old->cbsTransmissions()->first()->edition)->toBe('old');
    Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'cbs-new') && $r->hasHeader('Authorization', 'Bearer new-secret-token') && $r->header('X-Nexus-Edition')[0] === 'new');
    Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'cbs-old') && $r->hasHeader('Authorization', 'Bearer old-secret-token') && $r->header('X-Nexus-Edition')[0] === 'old');
});

test('a system that is switched off receives nothing, and each sandbox refuses the other edition', function () {
    actAs($this, $this->admin)->put(route('settings.core-banking.update'), cbsSettingsForm(['old' => ['enabled' => '0']]));
    Http::fake();
    $old = approvedForSettings($this, 'old');

    actAs($this, $this->operations)->post(route('account-openings.core-banking.push', $old))->assertSessionHas('error', fn ($m) => str_contains($m, 'switched off'));
    Http::assertNothingSent();

    $document = app(AccountOpeningPayload::class)->build(approvedForSettings($this));
    [$status, $body] = app(CoreBankingSandbox::class)->receive($document, null, 'old');
    expect($status)->toBe(422)->and($body['errors'])->toHaveKey('request.form_edition');
    $this->postJson(route('api.core-banking.sandbox.receive', ['edition' => 'new']), $document)->assertOk()->assertJsonPath('edition', 'new');
});

test('test connection reports whether the edition answers', function () {
    Http::fake(['*' => fn (HttpRequest $r) => Http::response(app(CoreBankingSandbox::class)->receive(json_decode($r->body(), true), null, $r->header('X-Nexus-Edition')[0])[1])]);

    actAs($this, $this->admin)->postJson(route('settings.core-banking.test', 'old'))->assertOk()
        ->assertJsonPath('ok', true)->assertJsonPath('status', 200);
    Http::assertSent(fn (HttpRequest $r) => $r->hasHeader('X-Nexus-Test') && str_contains($r->url(), '/sandbox/old/'));
});

test('a pull token reads only the edition it was issued for, and can be revoked', function () {
    $new = approvedForSettings($this);
    $old = approvedForSettings($this, 'old');

    actAs($this, $this->admin)->post(route('settings.core-banking.tokens.store'), ['user_id' => $this->operations->id, 'name' => 'old-cbs', 'ability' => 'cbs:old', 'expires_in_days' => 30])
        ->assertSessionHas('plainToken');
    $token = $this->operations->tokens()->first();
    expect($token->abilities)->toBe(['cbs:old']);

    Sanctum::actingAs($this->operations, ['cbs:old']);
    $ids = collect($this->getJson(route('api.core-banking.account-openings.index'))->assertOk()->json('data'))->pluck('id');
    expect($ids->all())->toBe([$old->id]);
    $this->getJson(route('api.core-banking.account-openings.show', $new))->assertNotFound();

    Sanctum::actingAs($this->operations, ['something-else']);
    $this->getJson(route('api.core-banking.account-openings.index'))->assertForbidden();

    actAs($this, $this->admin)->delete(route('settings.core-banking.tokens.destroy', $token->id))->assertRedirect();
    expect($this->operations->tokens()->count())->toBe(0);
});

test('the operations desk lists approved requests by queue and sends the selected ones', function () {
    Http::fake(['*' => fn (HttpRequest $r) => Http::response(...array_reverse(app(CoreBankingSandbox::class)->receive(json_decode($r->body(), true), null, $r->header('X-Nexus-Edition')[0])))]);
    $first = approvedForSettings($this);
    $second = approvedForSettings($this, 'old');

    actAs($this, $this->maker)->get(route('account-openings.desk'))->assertForbidden();
    actAs($this, $this->operations)->get(route('account-openings.desk'))->assertOk()
        ->assertSee($first->request_number)->assertSee($second->request_number)->assertSee('Ready to send');

    actAs($this, $this->operations)->post(route('account-openings.desk.push'), ['ids' => [$first->id, $second->id]])->assertSessionHas('success');

    expect($first->fresh()->cbs_status)->toBe('acknowledged')->and($second->fresh()->cbs_status)->toBe('acknowledged');
    actAs($this, $this->operations)->get(route('account-openings.desk', ['tab' => 'accepted']))->assertSee($first->request_number);
    actAs($this, $this->operations)->get(route('account-openings.desk', ['tab' => 'ready']))->assertDontSee($first->request_number);
});
