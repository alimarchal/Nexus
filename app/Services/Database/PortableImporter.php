<?php

namespace App\Services\Database;

use App\Support\Database\WorkflowAuditTriggers;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Loads a portable export (DatabaseExporter::portable) into the current database, whatever its engine.
 *
 *   1. The target's tables must exist (run the migrations first, or pass migrate to the command).
 *   2. Every table in the export is emptied and filled in foreign-key order; columns that close a cycle are loaded
 *      as NULL and filled in at the end. Values are matched to the target column types (booleans, JSON, binary).
 *   3. PostgreSQL sequences are moved past the highest id.
 *   4. Every table's row count and canonical checksum is compared with manifest.json.
 *
 * The workflow audit trail (workflow_events) refuses updates and deletes through database triggers; a restore drops
 * those triggers while it empties and refills the table, puts them back straight after, and logs that it did so.
 */
class PortableImporter
{
    /** @var callable(string): void|null */
    private $progress = null;

    public function __construct(private readonly DatabaseInventory $inventory) {}

    public function onProgress(callable $progress): self
    {
        $this->progress = $progress;

        return $this;
    }

    /**
     * @return array{tables: int, rows: int, files: int, verified: array<string, array{expected: int, actual: int, ok: bool}>, skipped: array<int, string>, missing_columns: array<string, array<int, string>>}
     */
    public function import(string $zipPath, bool $withFiles = false): array
    {
        $work = storage_path('app/private/'.DatabaseExporter::DIRECTORY.'/import-'.Str::random(12));
        $zip = new ZipArchive;
        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException("Cannot open {$zipPath}.");
        }

        try {
            $zip->extractTo($work);
            $zip->close();
            $manifest = json_decode((string) File::get("{$work}/manifest.json"), true, flags: JSON_THROW_ON_ERROR);
            if (($manifest['format'] ?? null) !== DatabaseExporter::FORMAT) {
                throw new RuntimeException('This is not a Nexus portable database export (manifest.json).');
            }

            $targetTables = $this->inventory->tables();
            $tables = array_values(array_filter($manifest['load_order'], fn (string $t) => in_array($t, $targetTables, true)));
            $skipped = array_values(array_diff(array_keys($manifest['tables']), $tables));
            $deferred = $manifest['deferred_columns'] ?? [];
            $result = ['tables' => 0, 'rows' => 0, 'files' => 0, 'verified' => [], 'skipped' => $skipped, 'missing_columns' => []];

            $bypassAuditTriggers = in_array('workflow_events', $tables, true);
            if ($bypassAuditTriggers) {
                WorkflowAuditTriggers::drop();
            }

            try {
                $this->empty($tables);
                $this->load($tables, $work, $deferred, $result);
            } finally {
                if ($bypassAuditTriggers) {
                    WorkflowAuditTriggers::create();
                }
            }

            $this->resetSequences($tables);

            foreach ($tables as $table) {
                $columns = array_column($manifest['tables'][$table]['columns'], 'name');
                $columns = array_values(array_intersect($columns, array_column($this->inventory->columns($table), 'name')));
                $actual = $this->inventory->connection->table($table)->count();
                $expectedChecksum = DatabaseInventory::checksum(DatabaseExporter::readJsonl("{$work}/data/{$table}.jsonl"), $columns);
                $actualChecksum = DatabaseInventory::checksum($this->inventory->rows($table), $columns);
                $result['verified'][$table] = [
                    'expected' => (int) $manifest['tables'][$table]['rows'],
                    'actual' => $actual,
                    'ok' => $actual === (int) $manifest['tables'][$table]['rows'] && hash_equals($expectedChecksum, $actualChecksum),
                ];
            }

            if ($bypassAuditTriggers) {
                // Logged after the checks, so the entry is not counted against the restored activity log.
                activity('database')
                    ->event('database_restore_trigger_bypass')
                    ->withProperties(['file' => basename($zipPath), 'rows' => $result['rows']])
                    ->log('Workflow audit trail protection was lifted while the database restore replaced it, then put back.');
            }

            if ($withFiles && File::isDirectory("{$work}/files/public")) {
                foreach (File::allFiles("{$work}/files/public") as $upload) {
                    $target = storage_path('app/public/'.$upload->getRelativePathname());
                    File::ensureDirectoryExists(dirname($target));
                    File::copy($upload->getPathname(), $target);
                    $result['files']++;
                }
            }

            return $result;
        } finally {
            File::deleteDirectory($work);
        }
    }

    /**
     * Fills the emptied tables from the export inside one transaction, with foreign keys off.
     *
     * @param  array<int, string>  $tables
     * @param  array<string, array<int, string>>  $deferred
     * @param  array<string, mixed>  $result
     */
    private function load(array $tables, string $work, array $deferred, array &$result): void
    {
        $this->foreignKeys(false);
        try {
            $this->inventory->connection->transaction(function () use ($tables, $work, $deferred, &$result): void {
                $later = [];
                foreach ($tables as $table) {
                    $types = collect($this->inventory->columns($table))->mapWithKeys(fn (array $c) => [$c['name'] => strtolower($c['type_name'])])->all();
                    $primaryKey = $this->inventory->primaryKey($table);
                    $batch = [];
                    $count = 0;
                    foreach (DatabaseExporter::readJsonl("{$work}/data/{$table}.jsonl") as $row) {
                        $missing = array_diff(array_keys($row), array_keys($types));
                        if ($missing) {
                            $result['missing_columns'][$table] = array_values(array_unique([...($result['missing_columns'][$table] ?? []), ...$missing]));
                        }
                        $values = [];
                        foreach ($types as $column => $type) {
                            if (array_key_exists($column, $row)) {
                                $values[$column] = $this->cast(DatabaseInventory::importValue($row[$column]), $type);
                            }
                        }
                        foreach ($deferred[$table] ?? [] as $column) {
                            if (($values[$column] ?? null) !== null && $primaryKey) {
                                $later[] = [$table, array_intersect_key($values, array_flip($primaryKey)), $column, $values[$column]];
                                $values[$column] = null;
                            }
                        }
                        $batch[] = $values;
                        $count++;
                        if (count($batch) === 200) {
                            $this->inventory->connection->table($table)->insert($batch);
                            $batch = [];
                        }
                    }
                    if ($batch) {
                        $this->inventory->connection->table($table)->insert($batch);
                    }
                    $result['tables']++;
                    $result['rows'] += $count;
                    $this->report("{$table}: {$count} rows");
                }
                foreach ($later as [$table, $key, $column, $value]) {
                    $this->inventory->connection->table($table)->where($key)->update([$column => $value]);
                }
            });
        } finally {
            $this->foreignKeys(true);
        }
    }

    /**
     * @param  array<int, string>  $tables
     */
    private function empty(array $tables): void
    {
        $connection = $this->inventory->connection;
        if ($tables === []) {
            return;
        }

        if ($this->inventory->driver() === 'pgsql') {
            $connection->statement('TRUNCATE '.implode(', ', array_map(fn ($t) => '"'.str_replace('"', '""', $t).'"', $tables)).' RESTART IDENTITY CASCADE');

            return;
        }

        $this->foreignKeys(false);
        try {
            foreach (array_reverse($tables) as $table) {
                $connection->table($table)->delete();
            }
        } finally {
            $this->foreignKeys(true);
        }
    }

    private function foreignKeys(bool $on): void
    {
        $schema = $this->inventory->connection->getSchemaBuilder();
        $on ? $schema->enableForeignKeyConstraints() : $schema->disableForeignKeyConstraints();
    }

    /**
     * @param  array<int, string>  $tables
     */
    private function resetSequences(array $tables): void
    {
        if ($this->inventory->driver() !== 'pgsql') {
            return;
        }

        $connection = $this->inventory->connection;
        foreach ($tables as $table) {
            foreach ($this->inventory->columns($table) as $column) {
                if (! ($column['auto_increment'] ?? false)) {
                    continue;
                }
                $sequence = $connection->selectOne('select pg_get_serial_sequence(?, ?) as name', [$table, $column['name']])->name ?? null;
                if ($sequence) {
                    $max = (int) $connection->table($table)->max($column['name']);
                    $connection->select('select setval(?, ?, ?)', [$sequence, max($max, 1), $max > 0]);
                }
            }
        }
    }

    private function cast(mixed $value, string $type): mixed
    {
        if ($value === null) {
            return null;
        }

        return match (true) {
            in_array($type, ['bool', 'boolean'], true) => in_array($value, [true, 1, '1', 't', 'true'], true),
            in_array($type, ['tinyint'], true) && is_bool($value) => (int) $value,
            in_array($type, ['json', 'jsonb'], true) && is_array($value) => json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            default => $value,
        };
    }

    private function report(string $line): void
    {
        if ($this->progress) {
            ($this->progress)($line);
        }
    }
}
