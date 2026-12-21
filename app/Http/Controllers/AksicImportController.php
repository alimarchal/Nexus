<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessAksicImport;
use App\Models\Aksic;
use App\Models\AksicImport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AksicImportController extends Controller implements HasMiddleware
{
    /** A run with no progress for this long while "processing" is shown as stalled (the worker stopped). */
    private const STALLED_AFTER_MINUTES = 5;

    /**
     * @return array<int, Middleware>
     */
    public static function middleware(): array
    {
        return [
            new Middleware('role_or_permission:import aksics'),
        ];
    }

    public function index(Request $request): View
    {
        abort_unless(config('aksic.excel_import'), 404);

        $imports = AksicImport::query()
            ->with('user:id,name')
            ->when(! $request->user()->hasRole('super-admin'), fn ($query) => $query->where('user_id', $request->user()->id))
            ->latest('id')
            ->paginate(15);

        return view('aksics.imports.index', compact('imports'));
    }

    public function show(Request $request, AksicImport $aksicImport): View
    {
        $this->authorizeRun($request, $aksicImport);

        return view('aksics.imports.show', [
            'import' => $aksicImport,
            'payload' => $this->payload($aksicImport),
        ]);
    }

    public function status(Request $request, AksicImport $aksicImport): JsonResponse
    {
        $this->authorizeRun($request, $aksicImport);

        return response()->json($this->payload($aksicImport));
    }

    public function retry(Request $request, AksicImport $aksicImport): RedirectResponse
    {
        $this->authorizeRun($request, $aksicImport);

        if ($aksicImport->status !== AksicImport::FAILED && ! $this->isStalled($aksicImport)) {
            return back()->with('error', 'Only a failed or stalled import can be retried.');
        }

        if (! Storage::disk('local')->exists($aksicImport->file_path)) {
            return back()->with('error', 'The uploaded file is no longer on the server. Upload it again.');
        }

        // Atomic claim: only one request can flip a failed/stalled run back to queued.
        $claimed = AksicImport::query()
            ->whereKey($aksicImport->id)
            ->where(function ($query): void {
                $query->where('status', AksicImport::FAILED)
                    ->orWhere(fn ($stalled) => $stalled
                        ->whereIn('status', [AksicImport::QUEUED, AksicImport::PROCESSING])
                        ->where('updated_at', '<', now()->subMinutes(self::STALLED_AFTER_MINUTES)));
            })
            ->update(['status' => AksicImport::QUEUED, 'message' => null, 'finished_at' => null, 'updated_at' => now()]);

        if ($claimed === 0) {
            return redirect()->route('aksic-imports.show', $aksicImport)
                ->with('success', 'This import was already queued again.');
        }

        ProcessAksicImport::dispatch($aksicImport->id);

        return redirect()->route('aksic-imports.show', $aksicImport)
            ->with('success', 'The import was queued again. It continues from row '.($aksicImport->last_row + 1).'.');
    }

    public function errors(Request $request, AksicImport $aksicImport): StreamedResponse
    {
        $this->authorizeRun($request, $aksicImport);

        return response()->streamDownload(function () use ($aksicImport): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Row', 'Reason']);

            foreach ($aksicImport->errors ?? [] as $error) {
                preg_match('/^Row (\d+): (.*)$/s', $error, $match);
                fputcsv($out, [$match[1] ?? '', $match[2] ?? $error]);
            }

            fclose($out);
        }, "aksic-import-{$aksicImport->id}-skipped-rows.csv", ['Content-Type' => 'text/csv']);
    }

    private function authorizeRun(Request $request, AksicImport $import): void
    {
        abort_unless(
            config('aksic.excel_import')
            && ($import->user_id === $request->user()->id || $request->user()->hasRole('super-admin')),
            404,
        );
    }

    private function isStalled(AksicImport $import): bool
    {
        return in_array($import->status, [AksicImport::QUEUED, AksicImport::PROCESSING], true)
            && $import->updated_at->lt(now()->subMinutes(self::STALLED_AFTER_MINUTES));
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(AksicImport $import): array
    {
        $errors = $import->errors ?? [];

        return [
            'id' => $import->id,
            'status' => $import->status,
            'stalled' => $this->isStalled($import),
            'finished' => $import->isFinished(),
            'total_rows' => $import->total_rows,
            'processed_rows' => $import->processed_rows,
            'imported' => $import->imported,
            'skipped' => $import->skipped,
            'approve_after' => $import->approve_after,
            'approved' => $import->approved,
            'waiting_date' => $import->approve_after
                ? Aksic::query()->where('aksic_import_id', $import->id)->where('status', 'Pending')->whereNull('disbursement_date')->count()
                : 0,
            'percent' => $import->percent(),
            'message' => $import->message,
            'error_count' => count($errors),
            'errors' => array_slice($errors, 0, 200),
            'can_retry' => $import->status === AksicImport::FAILED || $this->isStalled($import),
            'started_at' => $import->started_at?->format('d.m.Y H:i'),
            'finished_at' => $import->finished_at?->format('d.m.Y H:i'),
        ];
    }
}
