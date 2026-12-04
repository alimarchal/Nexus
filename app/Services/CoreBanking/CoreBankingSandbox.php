<?php

namespace App\Services\CoreBanking;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * A stand-in for the core banking system, for testing the hand-off end to end before the bank's own endpoint is
 * ready. It checks what a real receiver should check (schema, checksum, the request is approved, at least one
 * customer, every inline attachment matches its sha256) and answers like the real one would. Repeats with the same
 * Idempotency-Key get the same answer. Never enabled on production unless switched on in Settings > Core banking.
 * There is one receiver per edition (new / old core banking system); each refuses the other edition's requests, so a
 * wrong endpoint shows up in testing.
 */
class CoreBankingSandbox
{
    public function __construct(private readonly AccountOpeningPayload $payload) {}

    /**
     * @param  array<string, mixed>  $document
     * @return array{0: int, 1: array<string, mixed>} HTTP status and JSON body
     */
    public function receive(array $document, ?string $idempotencyKey, string $edition = 'new'): array
    {
        if (($document['test'] ?? false) === true) {
            return [200, ['status' => 'ok', 'test' => true, 'edition' => $edition, 'system' => app(CoreBankingSettings::class)->label($edition).' (sandbox)']];
        }

        $errors = $this->validate($document, $edition);
        if ($errors) {
            return [422, ['status' => 'rejected', 'errors' => $errors]];
        }

        $key = 'cbs-sandbox:'.($idempotencyKey ?: $document['idempotency_key']);

        return [200, Cache::remember($key, now()->addDay(), fn (): array => [
            'status' => 'accepted',
            'reference' => 'SBX-'.strtoupper($edition === 'old' ? 'O' : 'N').strtoupper(Str::random(9)),
            'edition' => $edition,
            'cif_number' => $document['request']['customer_cif'] ?? null,
            'account_number' => $document['request']['account_number'] ?? null,
            'received' => [
                'tables' => count($document['records']),
                'rows' => array_sum(array_map('count', $document['records'])),
                'attachments' => count($document['attachments']),
            ],
        ])];
    }

    /**
     * @param  array<string, mixed>  $document
     * @return array<string, string>
     */
    public function validate(array $document, ?string $edition = null): array
    {
        $errors = [];

        $documentEdition = ($document['request']['form_edition'] ?? null) === 'old' ? 'old' : 'new';
        if ($edition !== null && $documentEdition !== $edition) {
            $errors['request.form_edition'] = "This is the {$edition} core banking system; a {$documentEdition}-form request belongs to the other one.";
        }

        if (($document['schema'] ?? null) !== AccountOpeningPayload::SCHEMA) {
            $errors['schema'] = 'Unknown schema.';
        }
        if (! $this->payload->verifyChecksum($document)) {
            $errors['checksum'] = 'The checksum does not match the document.';
        }
        if (($document['request']['status'] ?? null) !== 'approved') {
            $errors['request.status'] = 'Only approved requests are accepted.';
        }
        if (empty($document['roots']['customer_ids']) && ($document['request']['form_edition'] ?? null) === 'new') {
            $errors['roots.customer_ids'] = 'A new-form request needs at least one customer.';
        }
        foreach ($document['attachments'] ?? [] as $i => $attachment) {
            if (($attachment['missing'] ?? false) || empty($attachment['sha256'])) {
                $errors["attachments.{$i}"] = 'Attachment '.($attachment['file_name'] ?? $i).' is missing from the document (no file or no sha256).';

                continue;
            }
            if (isset($attachment['content_base64']) && hash('sha256', (string) base64_decode($attachment['content_base64'], true)) !== ($attachment['sha256'] ?? '')) {
                $errors["attachments.{$i}"] = 'Attachment '.($attachment['file_name'] ?? $i).' does not match its sha256.';
            }
        }

        return $errors;
    }
}
