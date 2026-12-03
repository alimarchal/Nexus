<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\CoreBanking\CoreBankingSandbox;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/v1/core-banking/sandbox/account-openings: a test receiver that behaves like the core banking system.
 * Only when CBS_SANDBOX is on, and only with the sandbox token.
 */
class CoreBankingSandboxController extends Controller
{
    public function __invoke(Request $request, CoreBankingSandbox $sandbox): JsonResponse
    {
        abort_unless(config('core_banking.sandbox.enabled'), 404);

        $token = (string) config('core_banking.sandbox.token');
        abort_unless($token === '' || hash_equals($token, (string) $request->bearerToken()), 401, 'Wrong sandbox token.');

        $document = json_decode($request->getContent(), true);
        if (! is_array($document)) {
            return response()->json(['status' => 'rejected', 'errors' => ['body' => 'The body is not a JSON document.']], 422);
        }

        [$status, $body] = $sandbox->receive($document, $request->header('Idempotency-Key'));

        return response()->json($body, $status);
    }
}
