<?php

namespace App\Services\CoreBanking;

use App\Exceptions\AccountOpeningWorkflowException;
use App\Models\AccountOpeningCbsTransmission;
use App\Models\AccountOpeningRequest;
use App\Models\User;
use App\Services\AccountOpeningWorkflow;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Hands an approved account opening request to the core banking system and keeps a record of every attempt.
 *
 * Safe to run twice: the request row is locked while it is sent, a request the core banking system has already
 * acknowledged is not sent again, and every push carries an Idempotency-Key that only changes when the data does, so
 * the receiving side can ignore a repeat. The core banking system answers with JSON:
 *   {"status": "accepted", "reference": "...", "cif_number": "...", "account_number": "..."}   (2xx: acknowledged)
 *   {"status": "queued"}                                                                       (202: sent, ack later)
 *   {"status": "rejected", "errors": {...}}                                                    (4xx/5xx: failed)
 */
class CoreBankingClient
{
    public function __construct(
        private readonly AccountOpeningPayload $payload,
        private readonly AccountOpeningWorkflow $workflow,
    ) {}

    /** Where pushes go: the configured endpoint, otherwise the built-in sandbox. */
    public function endpoint(): ?string
    {
        if (filled(config('core_banking.endpoint'))) {
            return config('core_banking.endpoint');
        }

        return config('core_banking.sandbox.enabled') ? route('api.core-banking.sandbox.receive') : null;
    }

    /**
     * Send one request. Returns the transmission record (sent, acknowledged or failed).
     *
     * @throws AccountOpeningWorkflowException when the request may not be sent
     */
    public function push(AccountOpeningRequest $request, ?User $user): AccountOpeningCbsTransmission
    {
        if (! config('core_banking.enabled')) {
            throw new AccountOpeningWorkflowException('The core banking hand-off is switched off (CBS_ENABLED=false).');
        }

        $endpoint = $this->endpoint();
        if ($endpoint === null) {
            throw new AccountOpeningWorkflowException('No core banking endpoint is set up (CBS_ENDPOINT).');
        }

        return DB::transaction(function () use ($request, $user, $endpoint): AccountOpeningCbsTransmission {
            /** @var AccountOpeningRequest $locked */
            $locked = AccountOpeningRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'approved' || ! $locked->isLocked()) {
                throw new AccountOpeningWorkflowException('Only an approved and locked request can be sent to core banking.');
            }
            if ($locked->cbs_status === 'acknowledged') {
                throw new AccountOpeningWorkflowException("Core banking has already accepted this request (reference {$locked->cbs_reference}).");
            }

            $document = $this->payload->build($locked);
            $body = $this->payload->encode($document);
            $started = microtime(true);
            $response = null;
            $error = null;

            try {
                $response = Http::withToken((string) (config('core_banking.token') ?: config('core_banking.sandbox.token')))
                    ->withHeaders([
                        'Idempotency-Key' => $document['idempotency_key'],
                        'X-Payload-Sha256' => $document['checksum'],
                        'X-Nexus-Schema' => AccountOpeningPayload::SCHEMA,
                    ])
                    ->acceptJson()
                    ->timeout(config('core_banking.timeout', 30))
                    ->withBody($body, 'application/json')
                    ->post($endpoint);
            } catch (Throwable $exception) {
                $error = $exception->getMessage();
            }

            $json = $response?->json() ?? [];
            $reference = is_array($json) ? ($json['reference'] ?? null) : null;
            $status = match (true) {
                $response === null || ! $response->successful() => 'failed',
                $reference !== null && ($json['status'] ?? 'accepted') === 'accepted' => 'acknowledged',
                default => 'sent',
            };
            $error ??= $status === 'failed' ? Str::limit(trim(($response?->status() ?? '').' '.($response?->body() ?? '')), 2000) : null;

            $transmission = $locked->cbsTransmissions()->create([
                'user_id' => $user?->id,
                'status' => $status,
                'endpoint' => Str::limit($endpoint, 490),
                'http_status' => $response?->status(),
                'payload_hash' => $document['checksum'],
                'payload_bytes' => strlen($body),
                'attachments' => count($document['attachments']),
                'cbs_reference' => $reference ? Str::limit((string) $reference, 100, '') : null,
                'response_body' => $response ? Str::limit($response->body(), 5000) : null,
                'error' => $error,
                'duration_ms' => (int) round((microtime(true) - $started) * 1000),
            ]);

            $locked->forceFill([
                'cbs_status' => $status,
                'cbs_reference' => $transmission->cbs_reference ?? $locked->cbs_reference,
                'cbs_pushed_at' => now(),
                'cbs_attempts' => (int) $locked->cbs_attempts + 1,
                'cbs_last_error' => $error,
            ])->saveQuietly();

            $this->workflow->record($locked, $status === 'failed' ? 'cbs_failed' : ($status === 'acknowledged' ? 'cbs_acknowledged' : 'cbs_sent'), $user,
                note: match ($status) {
                    'acknowledged' => "Sent to core banking and accepted (reference {$transmission->cbs_reference}).",
                    'sent' => 'Sent to core banking; waiting for its confirmation.',
                    default => 'Core banking hand-off failed: '.Str::limit((string) $error, 300),
                }, stage: 'core_banking');

            return $transmission;
        });
    }

    /**
     * The core banking system confirms a request (pull or delayed push). Idempotent: the same reference again is a
     * no-op; a different reference for an already confirmed request is refused.
     *
     * @return array{changed: bool, request: AccountOpeningRequest}
     */
    public function acknowledge(AccountOpeningRequest $request, string $reference, ?User $user, ?string $note = null): array
    {
        return DB::transaction(function () use ($request, $reference, $user, $note): array {
            /** @var AccountOpeningRequest $locked */
            $locked = AccountOpeningRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'approved' || ! $locked->isLocked()) {
                throw new AccountOpeningWorkflowException('Only an approved and locked request can be confirmed by core banking.');
            }
            if ($locked->cbs_status === 'acknowledged') {
                if ($locked->cbs_reference === $reference) {
                    return ['changed' => false, 'request' => $locked];
                }
                throw new AccountOpeningWorkflowException("Already confirmed with a different reference ({$locked->cbs_reference}).");
            }

            $locked->cbsTransmissions()->create([
                'user_id' => $user?->id,
                'status' => 'acknowledged',
                'endpoint' => 'pull: acknowledge',
                'cbs_reference' => $reference,
                'response_body' => $note,
            ]);
            $locked->forceFill(['cbs_status' => 'acknowledged', 'cbs_reference' => $reference, 'cbs_last_error' => null])->saveQuietly();
            $this->workflow->record($locked, 'cbs_acknowledged', $user, note: "Core banking confirmed the account (reference {$reference}).".($note ? ' '.$note : ''), stage: 'core_banking');

            return ['changed' => true, 'request' => $locked];
        });
    }
}
