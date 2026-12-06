<?php

namespace App\Services\CoreBanking;

use App\Exceptions\AccountOpeningWorkflowException;
use App\Models\AccountOpeningCbsTransmission;
use App\Models\AccountOpeningRequest;
use App\Models\User;
use App\Services\AccountOpeningWorkflow;
use App\Services\Workflow\Subjects\AccountOpeningSubject;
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
        private readonly CoreBankingSettings $settings,
    ) {}

    /** The form edition decides the system: new form -> new core banking, old form -> old core banking. */
    public static function editionOf(AccountOpeningRequest $request): string
    {
        return $request->isOldEdition() ? 'old' : 'new';
    }

    /** Where pushes of this request go: its edition's endpoint, otherwise that edition's sandbox. */
    public function endpoint(AccountOpeningRequest|string $edition = 'new'): ?string
    {
        return $this->settings->endpoint($edition instanceof AccountOpeningRequest ? self::editionOf($edition) : $edition);
    }

    /**
     * Send one request. Returns the transmission record (sent, acknowledged or failed). When core banking accepts it
     * and $advance is on, the workflow case moves from core banking to completed (the workflow itself pushes with
     * $advance off and moves the case on its own).
     *
     * @throws AccountOpeningWorkflowException when the request may not be sent
     */
    public function push(AccountOpeningRequest $request, ?User $user, bool $advance = true): AccountOpeningCbsTransmission
    {
        $edition = self::editionOf($request);
        $system = $this->settings->label($edition);

        if (! $this->settings->enabled()) {
            throw new AccountOpeningWorkflowException('The core banking hand-off is switched off (Settings > Core banking).');
        }
        if (! $this->settings->editionEnabled($edition)) {
            throw new AccountOpeningWorkflowException("Sending to the {$system} is switched off (Settings > Core banking).");
        }

        $endpoint = $this->settings->endpoint($edition);
        if ($endpoint === null) {
            throw new AccountOpeningWorkflowException("No endpoint is set up for the {$system} (Settings > Core banking).");
        }

        return DB::transaction(function () use ($request, $user, $endpoint, $edition, $system, $advance): AccountOpeningCbsTransmission {
            /** @var AccountOpeningRequest $locked */
            $locked = AccountOpeningRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'approved' || ! $locked->isLocked()) {
                throw new AccountOpeningWorkflowException('Only an approved and locked request can be sent to core banking.');
            }
            if ($locked->cbs_status === 'acknowledged') {
                throw new AccountOpeningWorkflowException("Core banking has already accepted this request (reference {$locked->cbs_reference}).");
            }
            if ($locked->hasOpenReferral()) {
                throw new AccountOpeningWorkflowException('The request is with '.$locked->openReferral()?->recipientName().' for review. It can be sent once it comes back.');
            }

            $document = $this->payload->build($locked);
            $body = $this->payload->encode($document);
            $started = microtime(true);
            $response = null;
            $error = null;

            try {
                $response = Http::withToken((string) $this->settings->token($edition))
                    ->withHeaders([
                        'Idempotency-Key' => $document['idempotency_key'],
                        'X-Payload-Sha256' => $document['checksum'],
                        'X-Nexus-Schema' => AccountOpeningPayload::SCHEMA,
                        'X-Nexus-Edition' => $edition,
                    ])
                    ->acceptJson()
                    ->timeout($this->settings->timeout($edition))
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
                'edition' => $edition,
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
                    'acknowledged' => "Sent to the {$system} and accepted (reference {$transmission->cbs_reference}).",
                    'sent' => "Sent to the {$system}; waiting for its confirmation.",
                    default => "Hand-off to the {$system} failed: ".Str::limit((string) $error, 300),
                }, stage: 'core_banking');

            if ($advance && $status === 'acknowledged') {
                AccountOpeningSubject::advanceAccepted($locked);
            }

            return $transmission;
        });
    }

    /**
     * Check that an edition's endpoint answers: a small POST marked as a test (X-Nexus-Test: 1), never an account.
     * Any HTTP answer means the system is reachable; the status, time and a short body are returned.
     *
     * @return array{ok: bool, endpoint: string|null, status: int|null, ms: int, message: string}
     */
    public function testConnection(string $edition, ?User $user): array
    {
        $endpoint = $this->settings->endpoint($edition);
        if ($endpoint === null) {
            return ['ok' => false, 'endpoint' => null, 'status' => null, 'ms' => 0, 'message' => 'No endpoint is set up and the sandbox is off.'];
        }

        $started = microtime(true);
        try {
            $response = Http::withToken((string) $this->settings->token($edition))
                ->withHeaders(['X-Nexus-Test' => '1', 'X-Nexus-Schema' => AccountOpeningPayload::SCHEMA, 'X-Nexus-Edition' => $edition])
                ->acceptJson()
                ->timeout(min(15, $this->settings->timeout($edition)))
                ->post($endpoint, ['schema' => AccountOpeningPayload::SCHEMA, 'test' => true, 'edition' => $edition, 'sent_at' => now()->toIso8601String()]);
            $result = [
                'ok' => $response->successful(),
                'endpoint' => $endpoint,
                'status' => $response->status(),
                'ms' => (int) round((microtime(true) - $started) * 1000),
                'message' => Str::limit(trim($response->body()), 300) ?: 'No body.',
            ];
        } catch (Throwable $exception) {
            $result = ['ok' => false, 'endpoint' => $endpoint, 'status' => null, 'ms' => (int) round((microtime(true) - $started) * 1000), 'message' => Str::limit($exception->getMessage(), 300)];
        }

        activity('core-banking')->causedBy($user)->withProperties(['edition' => $edition] + $result)->log('Tested the connection to the '.$this->settings->label($edition));

        return $result;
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
                'edition' => self::editionOf($locked),
                'status' => 'acknowledged',
                'endpoint' => 'pull: acknowledge',
                'cbs_reference' => $reference,
                'response_body' => $note,
            ]);
            $locked->forceFill(['cbs_status' => 'acknowledged', 'cbs_reference' => $reference, 'cbs_last_error' => null])->saveQuietly();
            $this->workflow->record($locked, 'cbs_acknowledged', $user, note: "Core banking confirmed the account (reference {$reference}).".($note ? ' '.$note : ''), stage: 'core_banking');
            AccountOpeningSubject::advanceAccepted($locked);

            return ['changed' => true, 'request' => $locked->fresh()];
        });
    }
}
