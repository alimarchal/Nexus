<?php

namespace App\Http\Controllers;

use App\Models\AccountOpeningCbsTransmission;
use App\Models\User;
use App\Services\CoreBanking\CoreBankingClient;
use App\Services\CoreBanking\CoreBankingSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Settings > Core banking: the new and the old core banking system (endpoint, token, timeout, attachments), the master
 * switch, the sandbox receivers, a connection test per system and the pull-API tokens the core banking side uses.
 * Tokens are stored encrypted and never shown again after saving.
 */
class CoreBankingSettingsController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [new Middleware('permission:manage account opening core banking settings')];
    }

    public function show(CoreBankingSettings $settings): View
    {
        return view('settings.core-banking', [
            'summary' => $settings->summary(),
            'tokens' => PersonalAccessToken::query()->where('abilities', 'like', '%cbs:%')->with('tokenable')->latest()->get(),
            'integrationUsers' => User::permission('push account openings to core banking')->orderBy('name')->get(['id', 'name', 'email']),
            'transmissions' => AccountOpeningCbsTransmission::query()->with(['user:id,name', 'accountOpeningRequest:id,request_number,form_edition'])->latest()->limit(15)->get(),
            'counts' => AccountOpeningCbsTransmission::query()->selectRaw('edition, status, count(*) as total')->groupBy('edition', 'status')->get()
                ->groupBy(fn ($row) => $row->edition ?? 'new')->map(fn ($rows) => $rows->pluck('total', 'status')->map(fn ($n) => (int) $n)),
        ]);
    }

    public function update(Request $request, CoreBankingSettings $settings): RedirectResponse
    {
        $edition = fn (string $e): array => [
            "{$e}.label" => ['nullable', 'string', 'max:80'],
            "{$e}.enabled" => ['nullable', 'boolean'],
            "{$e}.endpoint" => ['nullable', 'string', 'max:490', 'url:http,https'],
            "{$e}.token" => ['nullable', 'string', 'max:2000'],
            "{$e}.token_clear" => ['nullable', 'boolean'],
            "{$e}.timeout" => ['required', 'integer', 'min:1', 'max:300'],
            "{$e}.attachments" => ['required', Rule::in(CoreBankingSettings::ATTACHMENT_MODES)],
        ];

        $data = $request->validate([
            'enabled' => ['nullable', 'boolean'],
            'attachment_max_kb' => ['required', 'integer', 'min:64', 'max:102400'],
            'sandbox_enabled' => ['nullable', 'boolean'],
            'sandbox_token' => ['nullable', 'string', 'max:500'],
            'sandbox_token_clear' => ['nullable', 'boolean'],
        ] + $edition('new') + $edition('old'), attributes: [
            'new.endpoint' => 'new core banking endpoint', 'old.endpoint' => 'old core banking endpoint',
            'new.timeout' => 'new core banking timeout', 'old.timeout' => 'old core banking timeout',
        ]);

        if (app()->isProduction() && ! empty($data['sandbox_enabled']) && ! $settings->sandboxEnabled()) {
            $request->validate(['sandbox_confirm' => ['accepted']], ['sandbox_confirm.accepted' => 'Tick the box to confirm switching the sandbox on in production.']);
        }

        $settings->save($data, $request->user());

        activity('core-banking')->causedBy($request->user())
            ->withProperties(['summary' => $settings->summary()])
            ->log('Changed the core banking settings');

        return to_route('settings.core-banking.show')->with('success', 'Core banking settings saved.');
    }

    public function test(Request $request, string $edition, CoreBankingClient $client): JsonResponse
    {
        CoreBankingSettings::assertEdition($edition);

        return response()->json($client->testConnection($edition, $request->user()));
    }

    public function issueToken(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'name' => ['required', 'string', 'max:100'],
            'ability' => ['required', Rule::in(['cbs:new', 'cbs:old', 'cbs:all'])],
            'expires_in_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
        ]);

        $user = User::query()->findOrFail($data['user_id']);
        if (! $user->can('push account openings to core banking')) {
            return back()->withErrors(['user_id' => 'This user needs the permission "push account openings to core banking".'])->withInput();
        }

        $token = $user->createToken($data['name'], [$data['ability']], isset($data['expires_in_days']) ? now()->addDays((int) $data['expires_in_days']) : null);

        activity('core-banking')->causedBy($request->user())->performedOn($user)
            ->withProperties(['token' => $data['name'], 'ability' => $data['ability'], 'expires_at' => $token->accessToken->expires_at])
            ->log('Issued a core banking API token');

        return to_route('settings.core-banking.show')
            ->with('success', 'Token issued. Copy it now: it is shown only once.')
            ->with('plainToken', $token->plainTextToken);
    }

    public function revokeToken(Request $request, int $token): RedirectResponse
    {
        $accessToken = PersonalAccessToken::query()->where('abilities', 'like', '%cbs:%')->findOrFail($token);
        $accessToken->delete();

        activity('core-banking')->causedBy($request->user())
            ->withProperties(['token' => $accessToken->name, 'abilities' => $accessToken->abilities])
            ->log('Revoked a core banking API token');

        return to_route('settings.core-banking.show')->with('success', "Token \"{$accessToken->name}\" revoked.");
    }
}
