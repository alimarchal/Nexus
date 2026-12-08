<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\AccountOpeningForms;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * Settings > Account opening forms: switch the new and the old Account Opening Form on or off for new requests.
 */
class AccountOpeningFormSettingsController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [new Middleware('permission:manage account opening workflows')];
    }

    public function show(): View
    {
        return view('settings.account-opening-forms', [
            'forms' => collect(AccountOpeningForms::EDITIONS)->mapWithKeys(fn (string $edition): array => [$edition => [
                'label' => AccountOpeningForms::LABELS[$edition],
                'enabled' => AccountOpeningForms::isEnabled($edition),
                'saved' => AccountOpeningForms::isSaved($edition),
                'env' => (bool) config('account_opening.forms.'.$edition, true),
                'env_key' => 'AOF_'.strtoupper($edition).'_FORM_ENABLED',
            ]])->all(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'new' => ['required', 'boolean'],
            'old' => ['required', 'boolean'],
        ]);

        AccountOpeningForms::save(['new' => (bool) $data['new'], 'old' => (bool) $data['old']], $request->user());

        activity('account-opening')->causedBy($request->user())
            ->withProperties(['new_form' => (bool) $data['new'], 'old_form' => (bool) $data['old']])
            ->log('Changed which account opening forms can be started');

        return to_route('settings.account-opening-forms.show')->with('success', 'Account opening forms saved.');
    }
}
