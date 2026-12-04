<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\AccountOpeningWorkflowException;
use App\Http\Controllers\Controller;
use App\Models\AccountOpeningRequest;
use App\Services\CoreBanking\AccountOpeningPayload;
use App\Services\CoreBanking\CoreBankingClient;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Pull API for the core banking system (Sanctum token of a user with "push account openings to core banking").
 *
 *   GET  /api/v1/core-banking/account-openings                    approved requests, newest first (?cbs_status=pending)
 *   GET  /api/v1/core-banking/account-openings/{id}               the full document (see AccountOpeningPayload)
 *   GET  /api/v1/core-banking/account-openings/{id}/attachments/{attachment}   one file
 *   POST /api/v1/core-banking/account-openings/{id}/acknowledge   {"reference": "...", "note": "..."} (idempotent)
 *
 * Only approved, locked requests the token's user may see (own branch, region or whole bank) are served, and only of
 * the editions the token was issued for: ability "cbs:new" (new core banking system), "cbs:old" (old one) or "cbs:all".
 * Requests that are with another division for review (an open referral) are held back until they return.
 */
class CoreBankingAccountOpeningController extends Controller
{
    public function __construct(
        private readonly AccountOpeningPayload $payload,
        private readonly CoreBankingClient $client,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'cbs_status' => ['nullable', 'in:pending,sent,failed,acknowledged'],
            'edition' => ['nullable', 'in:new,old'],
            'approved_since' => ['nullable', 'date'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);

        $page = $this->approved($request)
            ->when($filters['cbs_status'] ?? null, fn ($q, $v) => $q->where('cbs_status', $v))
            ->when($filters['edition'] ?? null, fn ($q, $v) => $q->where('form_edition', $v))
            ->when($filters['approved_since'] ?? null, fn ($q, $v) => $q->where('approved_at', '>=', $v))
            ->with(['branch:id,code,name', 'customer:id,cif_number', 'account:id,account_number,title_of_account'])
            ->orderByDesc('approved_at')->orderBy('id')
            ->paginate($filters['per_page'] ?? 50);

        return response()->json([
            'data' => $page->getCollection()->map(fn (AccountOpeningRequest $r) => [
                'id' => $r->id,
                'request_number' => $r->request_number,
                'form_edition' => $r->form_edition,
                'form_type' => $r->aof_form_type,
                'branch' => $r->branch?->code,
                'customer_cif' => $r->customer?->cif_number,
                'account_number' => $r->account?->account_number,
                'title_of_account' => $r->account?->title_of_account,
                'approved_at' => $r->approved_at?->toIso8601String(),
                'cbs_status' => $r->cbs_status,
                'cbs_reference' => $r->cbs_reference,
                'url' => route('api.core-banking.account-openings.show', $r),
            ])->all(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function show(Request $request, string $accountOpeningRequest): JsonResponse
    {
        $document = $this->payload->build($this->find($request, $accountOpeningRequest), inlineAttachments: $request->boolean('inline', true));

        return response()->json($document, 200, [
            'X-Payload-Sha256' => $document['checksum'],
            'Idempotency-Key' => $document['idempotency_key'],
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
    }

    public function attachment(Request $request, string $accountOpeningRequest, string $attachment): Response
    {
        $file = $this->payload->attachmentFile($this->find($request, $accountOpeningRequest), $attachment);
        abort_if($file === null, 404, 'Attachment not found.');

        return response($file['contents'], 200, [
            'Content-Type' => $file['mime_type'] ?: 'application/octet-stream',
            'Content-Disposition' => 'attachment; filename="'.addcslashes($file['file_name'], '"\\').'"',
            'X-Content-Sha256' => hash('sha256', $file['contents']),
        ]);
    }

    public function acknowledge(Request $request, string $accountOpeningRequest): JsonResponse
    {
        $data = $request->validate([
            'reference' => ['required', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $result = $this->client->acknowledge($this->find($request, $accountOpeningRequest), $data['reference'], $request->user(), $data['note'] ?? null);
        } catch (AccountOpeningWorkflowException $exception) {
            return response()->json(['status' => 'conflict', 'message' => $exception->getMessage()], 409);
        }

        return response()->json([
            'status' => $result['changed'] ? 'acknowledged' : 'already_acknowledged',
            'id' => $result['request']->id,
            'cbs_reference' => $result['request']->cbs_reference,
        ]);
    }

    /**
     * @return Builder<AccountOpeningRequest>
     */
    private function approved(Request $request)
    {
        $editions = $this->editions($request);
        abort_if($editions === [], 403, 'This token may not read account openings (ability cbs:new, cbs:old or cbs:all).');

        return AccountOpeningRequest::query()->visibleTo($request->user())
            ->where('status', 'approved')->whereNotNull('locked_at')
            ->whereIn('form_edition', $editions)
            ->whereDoesntHave('referrals', fn ($q) => $q->where('status', 'open'));
    }

    /**
     * The editions the caller's token may read.
     *
     * @return array<int, string>
     */
    private function editions(Request $request): array
    {
        $user = $request->user();
        if ($user->tokenCan('cbs:all')) {
            return ['new', 'old'];
        }

        return array_values(array_filter(['new', 'old'], fn (string $edition): bool => $user->tokenCan('cbs:'.$edition)));
    }

    private function find(Request $request, string $id): AccountOpeningRequest
    {
        return $this->approved($request)->whereKey($id)->firstOrFail();
    }
}
