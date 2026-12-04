<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\CoreBanking\CoreBankingSandbox;
use App\Services\CoreBanking\CoreBankingSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/v1/core-banking/sandbox/{new|old}/account-openings: test receivers that behave like the new and the old
 * core banking systems. Only when the sandbox is on (Settings > Core banking), and only with the sandbox token.
 */
class CoreBankingSandboxController extends Controller
{
    public function __invoke(Request $request, string $edition, CoreBankingSandbox $sandbox, CoreBankingSettings $settings): JsonResponse
    {
        abort_unless($settings->sandboxEnabled(), 404);

        $token = (string) $settings->sandboxToken();
        abort_unless($token === '' || hash_equals($token, (string) $request->bearerToken()), 401, 'Wrong sandbox token.');

        $document = json_decode($request->getContent(), true);
        if (! is_array($document)) {
            return response()->json(['status' => 'rejected', 'errors' => ['body' => 'The body is not a JSON document.']], 422);
        }

        [$status, $body] = $sandbox->receive($document, $request->header('Idempotency-Key'), $edition);

        return response()->json($body, $status);
    }
}
