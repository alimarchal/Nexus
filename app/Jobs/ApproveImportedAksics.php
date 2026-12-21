<?php

namespace App\Jobs;

use App\Models\Aksic;
use App\Models\AksicImport;
use App\Services\AksicApprovalService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/**
 * Approves the cases of one import, a hundred at a time, after the Excel rows are saved.
 *
 * Only this import's Pending cases that already have a disbursement date are approved; the rest stay Pending.
 * Each run does one small batch (little memory, quick) and queues the next, and it remembers where it stopped, so
 * a crash or retry carries on after the last case and never approves one twice.
 */
class ApproveImportedAksics implements ShouldQueue
{
    use Queueable;

    public const BATCH = 100;

    private const LOCK_SECONDS = 120;

    public int $tries = 5;

    public int $timeout = 600;

    /** @var array<int, int> */
    public array $backoff = [30, 120];

    public function __construct(public int $importId) {}

    public function handle(AksicApprovalService $approvals): void
    {
        $lock = Cache::lock('aksic-import-approve-'.$this->importId, self::LOCK_SECONDS);

        if (! $lock->get()) {
            $this->release(self::LOCK_SECONDS);

            return;
        }

        try {
            $this->approveBatch($approvals);
        } finally {
            $lock->release();
        }
    }

    private function approveBatch(AksicApprovalService $approvals): void
    {
        $import = AksicImport::query()->find($this->importId);

        if (! $import || $import->status === AksicImport::COMPLETED) {
            return;
        }

        $cases = Aksic::query()
            ->with(['businessSubCategory', 'aksicRule'])
            ->where('aksic_import_id', $import->id)
            ->where('status', 'Pending')
            ->whereNotNull('disbursement_date')
            ->when($import->approve_cursor, fn ($query, $cursor) => $query->where('id', '>', $cursor))
            ->orderBy('id')
            ->limit(self::BATCH)
            ->get();

        $approved = 0;
        $errors = $import->errors ?? [];

        foreach ($cases as $aksic) {
            $reason = $approvals->problem($aksic);

            if ($reason === null) {
                $breach = $approvals->budgetBreach($aksic);

                if ($breach['text'] !== '' && $breach['enforcement'] === 'block') {
                    $reason = 'Markup budget exceeded. '.$breach['text'];
                }
            }

            if ($reason !== null) {
                if (count($errors) < AksicImport::MAX_ERRORS) {
                    $errors[] = 'Approval of '.($aksic->application_no ?: $aksic->name).': not approved. '.$reason;
                }

                continue;
            }

            $approvals->approve($aksic, $aksic->business_sub_category_id ? (int) $aksic->business_sub_category_id : null);
            $approved++;
        }

        $import->forceFill([
            'approved' => $import->approved + $approved,
            'approve_cursor' => $cases->last()?->id ?? $import->approve_cursor,
            'errors' => $errors,
            'message' => 'Approving cases...',
        ])->save();

        if ($cases->count() === self::BATCH) {
            self::dispatch($import->id);

            return;
        }

        $import->forceFill(['status' => AksicImport::COMPLETED, 'finished_at' => now(), 'message' => null])->save();

        if ($import->file_path && Storage::disk('local')->exists($import->file_path)) {
            Storage::disk('local')->delete($import->file_path);
        }
    }

    public function failed(\Throwable $exception): void
    {
        $import = AksicImport::query()->find($this->importId);

        if ($import) {
            $import->forceFill([
                'status' => AksicImport::FAILED,
                'message' => 'Approval stopped: '.str($exception->getMessage())->limit(400),
                'finished_at' => now(),
            ])->save();
        }
    }
}
