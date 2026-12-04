<?php

namespace App\Http\Controllers;

use App\Exceptions\AccountOpeningWorkflowException;
use App\Models\AccountOpeningRequest;
use App\Services\CoreBanking\AccountOpeningPayload;
use App\Services\CoreBanking\CoreBankingClient;
use App\Services\CoreBanking\CoreBankingSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The core banking hand-off from the request page: send an approved request, or download the exact document that
 * would be sent (to check it, or to hand it over by other means).
 */
class AccountOpeningCoreBankingController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('role_or_permission:push account openings to core banking', only: ['push']),
            new Middleware('role_or_permission:push account openings to core banking|view account opening core banking log', only: ['payload']),
        ];
    }

    public function push(AccountOpeningRequest $accountOpeningRequest, CoreBankingClient $client, CoreBankingSettings $settings): RedirectResponse
    {
        $this->authorizeVisibility($accountOpeningRequest);
        $system = $settings->label(CoreBankingClient::editionOf($accountOpeningRequest));

        try {
            $transmission = $client->push($accountOpeningRequest, auth()->user());
        } catch (AccountOpeningWorkflowException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with($transmission->status === 'failed' ? 'error' : 'success', match ($transmission->status) {
            'acknowledged' => "Sent to the {$system} and accepted. Reference {$transmission->cbs_reference}.",
            'sent' => "Sent to the {$system}. It will confirm the account later.",
            default => "The {$system} did not accept the request: ".str($transmission->error)->limit(300),
        });
    }

    public function payload(AccountOpeningRequest $accountOpeningRequest, AccountOpeningPayload $payload): StreamedResponse
    {
        $this->authorizeVisibility($accountOpeningRequest);
        abort_unless($accountOpeningRequest->status === 'approved', 404);

        $document = $payload->build($accountOpeningRequest, inlineAttachments: false);

        return response()->streamDownload(
            fn () => print (json_encode($document, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)),
            'aof-'.$accountOpeningRequest->request_number.'-core-banking.json',
            ['Content-Type' => 'application/json'],
        );
    }

    private function authorizeVisibility(AccountOpeningRequest $accountOpeningRequest): void
    {
        abort_unless(AccountOpeningRequest::visibleTo(auth()->user())->whereKey($accountOpeningRequest->id)->exists(), 404);
    }
}
