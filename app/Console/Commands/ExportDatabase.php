<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Database\DatabaseExporter;
use App\Services\Database\DatabaseInventory;
use Illuminate\Console\Command;
use Illuminate\Support\Number;

/**
 * Exports the database (MySQL / MariaDB, PostgreSQL or SQLite) to storage/app/private/backups: a portable .zip any
 * engine can load with db:import-portable, or a phpMyAdmin-style .sql script.
 */
class ExportDatabase extends Command
{
    protected $signature = 'db:export
        {--format=portable : portable (zip for any engine) or sql}
        {--files : Portable: include uploaded files (storage/app/public)}
        {--volatile : Include cache, sessions and job tables}
        {--zip : SQL: compress the script}
        {--connection= : Database connection (default: the application\'s)}';

    protected $description = 'Export the database as a portable zip (for any engine) or a .sql script';

    public function handle(): int
    {
        $exporter = new DatabaseExporter(DatabaseInventory::for($this->option('connection')));
        $format = (string) $this->option('format');

        if (! in_array($format, ['portable', 'sql'], true)) {
            $this->error('--format must be portable or sql.');

            return self::INVALID;
        }

        $result = $format === 'sql'
            ? $exporter->sql(['volatile' => (bool) $this->option('volatile'), 'zip' => (bool) $this->option('zip')])
            : $exporter->portable(['volatile' => (bool) $this->option('volatile'), 'files' => (bool) $this->option('files')]);

        activity('database')->withProperties(['format' => $format] + $result)->log('Exported the database from the command line');

        $this->info("Exported {$result['tables']} tables, {$result['rows']} rows (".Number::fileSize($result['bytes']).').');
        $this->line($result['path']);

        return self::SUCCESS;
    }
}
