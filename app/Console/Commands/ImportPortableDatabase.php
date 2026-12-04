<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Database\DatabaseInventory;
use App\Services\Database\PortableImporter;
use Illuminate\Console\Command;

/**
 * Loads a portable export (db:export, or Settings > Database) into the current database, whatever its engine, and
 * checks every table's row count and checksum. Replaces the data of every table in the export.
 */
class ImportPortableDatabase extends Command
{
    protected $signature = 'db:import-portable
        {path : The portable .zip}
        {--migrate : Run the migrations first (for a new, empty database)}
        {--files : Restore uploaded files into storage/app/public}
        {--connection= : Database connection (default: the application\'s)}
        {--force : Do not ask for confirmation}';

    protected $description = 'Load a portable database export into this database (any engine) and verify it';

    public function handle(): int
    {
        $path = (string) $this->argument('path');
        if (! is_file($path)) {
            $this->error("No such file: {$path}");

            return self::FAILURE;
        }

        $inventory = DatabaseInventory::for($this->option('connection'));
        $target = $inventory->driver().' / '.$inventory->connection->getDatabaseName();

        if (! $this->option('force') && ! $this->confirm("Replace the data of every exported table in {$target}?")) {
            return self::FAILURE;
        }

        if ($this->option('migrate')) {
            $this->call('migrate', ['--force' => true, '--database' => $this->option('connection')]);
        }

        $result = (new PortableImporter($inventory))
            ->onProgress(fn (string $line) => $this->line("  {$line}"))
            ->import($path, (bool) $this->option('files'));

        $failed = array_filter($result['verified'], fn (array $check) => ! $check['ok']);
        foreach ($failed as $table => $check) {
            $this->error("  {$table}: expected {$check['expected']} rows, found {$check['actual']}, or the checksum differs.");
        }
        foreach ($result['missing_columns'] as $table => $columns) {
            $this->warn("  {$table}: columns not in this database, left out: ".implode(', ', $columns));
        }
        if ($result['skipped']) {
            $this->warn('  Tables not in this database, skipped: '.implode(', ', $result['skipped']));
        }

        $this->info("Imported {$result['tables']} tables, {$result['rows']} rows, {$result['files']} files into {$target}. "
            .($failed ? count($failed).' table(s) did not verify.' : 'Every table verified (row count and checksum).'));

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
