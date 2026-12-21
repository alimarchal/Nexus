<?php

namespace App\Jobs;

use App\Models\AksicImport;
use App\Services\AksicExcelService;
use Illuminate\Cache\Lock;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Imports one uploaded AKSIC Excel file in the background.
 *
 * Every row is saved together with its progress (last_row + counters) in one
 * transaction, so a crash, timeout or retry carries on after the last saved
 * row and never imports a row twice or counts it twice.
 */
class ProcessAksicImport implements ShouldQueue
{
    use Queueable;

    /** Stop the run when this many rows in a row fail unexpectedly (database down, etc.). */
    private const MAX_CONSECUTIVE_FAILURES = 25;

    /** How long a dead worker keeps the run locked; a live one refreshes it every few rows. */
    private const LOCK_SECONDS = 120;

    public int $tries = 5;

    public int $timeout = 3600;

    /** @var array<int, int> */
    public array $backoff = [30, 120];

    public function __construct(public int $importId) {}

    public function handle(AksicExcelService $service): void
    {
        // Never two workers on the same run (double dispatch, retry while still running). The lock is short and
        // refreshed while rows are saved, so a worker that dies leaves it for minutes, not an hour.
        $lock = Cache::lock('aksic-import-run-'.$this->importId, self::LOCK_SECONDS);

        if (! $lock->get()) {
            // Another worker may still be running, or one died a moment ago: look again soon, do not drop the job.
            $this->release(self::LOCK_SECONDS);

            return;
        }

        try {
            $this->process($service, $lock);
        } finally {
            $lock->release();
        }
    }

    private function process(AksicExcelService $service, Lock $lock): void
    {
        $import = AksicImport::query()->find($this->importId);

        if (! $import || $import->status === AksicImport::COMPLETED) {
            return;
        }

        $disk = Storage::disk('local');

        if (! $disk->exists($import->file_path)) {
            $this->markFailed($import, 'The uploaded file is no longer on the server. Upload it again.');

            return;
        }

        $import->forceFill([
            'status' => AksicImport::PROCESSING,
            'attempts' => $import->attempts + 1,
            'started_at' => $import->started_at ?? now(),
            'finished_at' => null,
            'message' => null,
        ])->save();

        $sheet = $service->openSheet($disk->path($import->file_path));
        $highestRow = $sheet->getHighestDataRow();

        if ($import->total_rows === null) {
            $import->forceFill(['total_rows' => $service->countDataRows($sheet)])->save();
        }

        $failures = 0;

        for ($row = $import->last_row + 1; $row <= $highestRow; $row++) {
            if ($row % 25 === 0) {
                $lock->refresh(self::LOCK_SECONDS);
            }

            $reason = null;
            $counted = true;

            try {
                DB::transaction(function () use ($service, $sheet, $row, $import, &$reason, &$counted): void {
                    if ($service->isBlankRow($sheet, $row)) {
                        $counted = false;
                    } else {
                        $reason = $service->importRow($sheet, $row, $import->allowed_branch_ids, $import->user_id, $import->id);
                    }

                    $import->last_row = $row;

                    if ($counted) {
                        $import->processed_rows++;
                        $reason === null ? $import->imported++ : $import->skipped++;
                        $this->rememberError($import, $reason);
                    }

                    $import->save();
                });

                $failures = 0;
            } catch (Throwable $e) {
                $failures++;
                $reason = "Row {$row}: could not be imported (".str($e->getMessage())->limit(160).').';
                $import->refresh();
                $import->last_row = $row;
                $import->processed_rows++;
                $import->skipped++;
                $this->rememberError($import, $reason);
                $import->save();

                if ($failures >= self::MAX_CONSECUTIVE_FAILURES) {
                    throw $e;
                }
            }
        }

        if ($import->approve_after) {
            // The sheet is no longer needed: approval runs as small separate jobs, so it needs little memory.
            unset($sheet);
            $import->forceFill(['message' => 'Approving cases...'])->save();
            ApproveImportedAksics::dispatch($import->id);

            return;
        }

        $import->forceFill([
            'status' => AksicImport::COMPLETED,
            'finished_at' => now(),
            'message' => null,
        ])->save();

        $disk->delete($import->file_path);
    }

    public function failed(Throwable $exception): void
    {
        $import = AksicImport::query()->find($this->importId);

        if ($import) {
            $this->markFailed($import, str($exception->getMessage())->limit(500)->toString());
        }
    }

    private function rememberError(AksicImport $import, ?string $reason): void
    {
        $errors = $import->errors ?? [];

        if ($reason !== null && count($errors) < AksicImport::MAX_ERRORS) {
            $errors[] = $reason;
            $import->errors = $errors;
        }
    }

    private function markFailed(AksicImport $import, string $message): void
    {
        $import->forceFill([
            'status' => AksicImport::FAILED,
            'message' => $message,
            'finished_at' => now(),
        ])->save();
    }
}
