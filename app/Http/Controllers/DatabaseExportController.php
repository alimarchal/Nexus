<?php

namespace App\Http\Controllers;

use App\Services\Database\DatabaseExporter;
use App\Services\Database\DatabaseInventory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Number;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Settings > Database: export the whole database (whatever engine it runs on) as a portable zip for moving to another
 * engine, or as a phpMyAdmin-style .sql script. Super admin or "export database backups" only. Exports stay in
 * storage/app/private/backups and every export, download and deletion is written to the activity log.
 */
class DatabaseExportController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [new Middleware('permission:export database backups')];
    }

    public function index(): View
    {
        $inventory = DatabaseInventory::for();
        $exporter = new DatabaseExporter($inventory);
        $tables = collect($exporter->tables(true))->map(fn (string $table) => [
            'name' => $table,
            'rows' => (int) $inventory->connection->table($table)->count(),
            'volatile' => in_array($table, DatabaseInventory::VOLATILE_TABLES, true),
        ]);

        return view('settings.database', [
            'driver' => $inventory->driver(),
            'version' => $exporter->serverVersion(),
            'database' => basename((string) $inventory->connection->getDatabaseName()),
            'tables' => $tables,
            'exports' => collect(File::files(DatabaseExporter::directory()))
                ->filter(fn ($file) => preg_match('/\.(zip|sql)$/', $file->getFilename()))
                ->sortByDesc(fn ($file) => $file->getMTime())
                ->map(fn ($file) => ['name' => $file->getFilename(), 'size' => Number::fileSize($file->getSize()), 'at' => date('d.m.Y H:i', $file->getMTime())])
                ->values(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'format' => ['required', Rule::in(['portable', 'sql'])],
            'files' => ['nullable', 'boolean'],
            'volatile' => ['nullable', 'boolean'],
            'zip' => ['nullable', 'boolean'],
        ]);

        @set_time_limit(0);
        $exporter = new DatabaseExporter(DatabaseInventory::for());
        $result = $data['format'] === 'sql'
            ? $exporter->sql(['volatile' => (bool) ($data['volatile'] ?? false), 'zip' => (bool) ($data['zip'] ?? false)])
            : $exporter->portable(['volatile' => (bool) ($data['volatile'] ?? false), 'files' => (bool) ($data['files'] ?? false)]);

        activity('database')->causedBy($request->user())
            ->withProperties(['format' => $data['format'], 'file' => $result['file'], 'tables' => $result['tables'], 'rows' => $result['rows'], 'bytes' => $result['bytes']])
            ->log('Exported the database');

        return to_route('settings.database.index')
            ->with('success', "Exported {$result['tables']} tables and {$result['rows']} rows (".Number::fileSize($result['bytes']).').')
            ->with('exported', $result['file']);
    }

    public function download(Request $request, string $file): BinaryFileResponse
    {
        $path = $this->path($file);

        activity('database')->causedBy($request->user())->withProperties(['file' => $file])->log('Downloaded a database export');

        return response()->download($path, $file);
    }

    public function destroy(Request $request, string $file): RedirectResponse
    {
        File::delete($this->path($file));

        activity('database')->causedBy($request->user())->withProperties(['file' => $file])->log('Deleted a database export');

        return to_route('settings.database.index')->with('success', "Deleted {$file}.");
    }

    private function path(string $file): string
    {
        abort_unless(preg_match('/^[A-Za-z0-9._-]+\.(zip|sql)$/', $file) === 1 && ! str_contains($file, '..'), 404);
        $path = DatabaseExporter::directory().'/'.$file;
        abort_unless(is_file($path), 404);

        return $path;
    }
}
