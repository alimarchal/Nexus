<?php

namespace App\Services\Database;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Database backup / migration export, for whatever engine the application runs on (MySQL / MariaDB, PostgreSQL,
 * SQLite).
 *
 *   portable  A .zip any engine can load with `php artisan db:import-portable`: manifest.json (engine, version, every
 *             table with its columns, row count and a canonical sha256), data/<table>.jsonl (one JSON row per line,
 *             exact values, binary as base64), schema/<engine>.sql (the source's own DDL, for reference) and,
 *             optionally, files/public/... (uploaded documents, signatures, scans).
 *   sql       A phpMyAdmin-style .sql script for the same engine: CREATE TABLE / INDEX, INSERTs, foreign keys,
 *             sequences. Optionally zipped.
 *
 * Exports are written to storage/app/private/backups (never public) and are read in primary-key order, so two exports
 * of the same data are identical apart from their timestamp.
 */
class DatabaseExporter
{
    public const DIRECTORY = 'backups';

    public const FORMAT = 'nexus-portable-db';

    public function __construct(private readonly DatabaseInventory $inventory) {}

    public static function directory(): string
    {
        $path = storage_path('app/private/'.self::DIRECTORY);
        File::ensureDirectoryExists($path, 0750);

        return $path;
    }

    /**
     * @param  array{volatile?: bool, files?: bool}  $options
     * @return array{path: string, file: string, tables: int, rows: int, bytes: int}
     */
    public function portable(array $options = []): array
    {
        $tables = $this->tables((bool) ($options['volatile'] ?? false));
        $work = storage_path('app/private/'.self::DIRECTORY.'/tmp-'.Str::random(12));
        File::ensureDirectoryExists($work.'/data');

        try {
            $manifestTables = [];
            $totalRows = 0;
            foreach ($tables as $table) {
                $columns = $this->inventory->columns($table);
                $names = array_column($columns, 'name');
                $handle = fopen("{$work}/data/{$table}.jsonl", 'wb');
                $rows = 0;
                foreach ($this->inventory->rows($table) as $row) {
                    fwrite($handle, json_encode(array_map(DatabaseInventory::exportValue(...), $row), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR)."\n");
                    $rows++;
                }
                fclose($handle);
                $totalRows += $rows;

                $manifestTables[$table] = [
                    'rows' => $rows,
                    'checksum' => DatabaseInventory::checksum(self::readJsonl("{$work}/data/{$table}.jsonl"), $names),
                    'primary_key' => $this->inventory->primaryKey($table),
                    'columns' => array_map(fn (array $c) => ['name' => $c['name'], 'type' => $c['type_name'], 'nullable' => (bool) $c['nullable']], $columns),
                ];
            }

            $order = $this->inventory->loadOrder($tables);
            File::ensureDirectoryExists($work.'/schema');
            File::put("{$work}/schema/{$this->inventory->driver()}.sql", $this->schemaSql($tables));

            $manifest = [
                'format' => self::FORMAT,
                'version' => 1,
                'created_at' => now()->toIso8601String(),
                'application' => config('app.name'),
                'source' => ['driver' => $this->inventory->driver(), 'server_version' => $this->serverVersion(), 'database' => $this->inventory->connection->getDatabaseName()],
                'load_order' => $order['order'],
                'deferred_columns' => $order['deferred'],
                'tables' => $manifestTables,
                'totals' => ['tables' => count($tables), 'rows' => $totalRows],
                'files' => ['included' => (bool) ($options['files'] ?? false)],
            ];

            $file = $this->fileName('portable', 'zip');
            $zip = new ZipArchive;
            if ($zip->open(self::directory()."/{$file}", ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Could not create the export file.');
            }
            $fileCount = 0;
            if (! empty($options['files']) && File::isDirectory(storage_path('app/public'))) {
                foreach (File::allFiles(storage_path('app/public')) as $upload) {
                    $zip->addFile($upload->getPathname(), 'files/public/'.str_replace('\\', '/', $upload->getRelativePathname()));
                    $fileCount++;
                }
            }
            $manifest['files']['count'] = $fileCount;
            $zip->addFromString('manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
            $zip->addFromString('README.txt', $this->readme($manifest));
            foreach (File::allFiles($work) as $part) {
                $zip->addFile($part->getPathname(), str_replace('\\', '/', $part->getRelativePathname()));
            }
            $zip->close();
        } finally {
            File::deleteDirectory($work);
        }

        $path = self::directory()."/{$file}";

        return ['path' => $path, 'file' => $file, 'tables' => count($tables), 'rows' => $totalRows, 'bytes' => (int) filesize($path)];
    }

    /**
     * @param  array{volatile?: bool, zip?: bool}  $options
     * @return array{path: string, file: string, tables: int, rows: int, bytes: int}
     */
    public function sql(array $options = []): array
    {
        $tables = $this->tables((bool) ($options['volatile'] ?? false));
        $file = $this->fileName('sql', 'sql');
        $path = self::directory()."/{$file}";
        $out = fopen($path, 'wb');
        $driver = $this->inventory->driver();
        $rows = 0;

        fwrite($out, "-- ".config('app.name')." database export (phpMyAdmin-style SQL)\n-- Engine: {$driver} ".$this->serverVersion()."\n-- Database: ".$this->inventory->connection->getDatabaseName()."\n-- Created: ".now()->toDateTimeString()."\n-- Tables: ".count($tables)."\n\n");
        fwrite($out, match ($driver) {
            'mysql', 'mariadb' => "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\nSET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';\nSET time_zone = '+00:00';\nSTART TRANSACTION;\n\n",
            'pgsql' => "SET client_encoding = 'UTF8';\nSET standard_conforming_strings = on;\nBEGIN;\n\n",
            default => "PRAGMA foreign_keys = OFF;\nBEGIN TRANSACTION;\n\n",
        });

        $deferredSql = [];
        foreach ($tables as $table) {
            [$create, $after] = $this->tableDdl($table);
            fwrite($out, "-- --------------------------------------------------------\n-- Table: {$table}\n-- --------------------------------------------------------\n\n{$create}\n\n");
            $deferredSql = [...$deferredSql, ...$after];

            $columns = array_column($this->inventory->columns($table), 'name');
            $quotedColumns = implode(', ', array_map(fn ($c) => $this->quoteIdentifier($c), $columns));
            $batch = [];
            foreach ($this->inventory->rows($table) as $row) {
                $batch[] = '('.implode(', ', array_map(fn ($c) => $this->literal($row[$c] ?? null), $columns)).')';
                $rows++;
                if (count($batch) === 100) {
                    fwrite($out, 'INSERT INTO '.$this->quoteIdentifier($table)." ({$quotedColumns}) VALUES\n".implode(",\n", $batch).";\n");
                    $batch = [];
                }
            }
            if ($batch) {
                fwrite($out, 'INSERT INTO '.$this->quoteIdentifier($table)." ({$quotedColumns}) VALUES\n".implode(",\n", $batch).";\n");
            }
            fwrite($out, "\n");
        }

        if ($deferredSql) {
            fwrite($out, "-- Foreign keys, indexes and sequences\n".implode("\n", $deferredSql)."\n\n");
        }
        fwrite($out, match ($driver) {
            'mysql', 'mariadb' => "SET FOREIGN_KEY_CHECKS = 1;\nCOMMIT;\n",
            'pgsql' => "COMMIT;\n",
            default => "COMMIT;\nPRAGMA foreign_keys = ON;\n",
        });
        fclose($out);

        if (! empty($options['zip'])) {
            $zipFile = Str::replaceLast('.sql', '.sql.zip', $file);
            $zip = new ZipArchive;
            $zip->open(self::directory()."/{$zipFile}", ZipArchive::CREATE | ZipArchive::OVERWRITE);
            $zip->addFile($path, $file);
            $zip->close();
            File::delete($path);
            [$file, $path] = [$zipFile, self::directory()."/{$zipFile}"];
        }

        return ['path' => $path, 'file' => $file, 'tables' => count($tables), 'rows' => $rows, 'bytes' => (int) filesize($path)];
    }

    /**
     * The source's DDL only (portable export's schema/<engine>.sql).
     *
     * @param  array<int, string>  $tables
     */
    public function schemaSql(array $tables): string
    {
        $create = [];
        $after = [];
        foreach ($tables as $table) {
            [$ddl, $more] = $this->tableDdl($table);
            $create[] = $ddl;
            $after = [...$after, ...$more];
        }

        return implode("\n\n", $create)."\n\n".implode("\n", $after)."\n";
    }

    /**
     * @return array<int, string>
     */
    public function tables(bool $volatile = false): array
    {
        return array_values(array_filter($this->inventory->tables(), fn (string $t) => $volatile || ! in_array($t, DatabaseInventory::VOLATILE_TABLES, true)));
    }

    public function serverVersion(): string
    {
        return (string) rescue(fn () => $this->inventory->connection->getPdo()->getAttribute(\PDO::ATTR_SERVER_VERSION), '', false);
    }

    /**
     * CREATE TABLE for one table, plus statements that must run after all data is in (PostgreSQL foreign keys,
     * indexes and sequence positions; SQLite indexes).
     *
     * @return array{0: string, 1: array<int, string>}
     */
    private function tableDdl(string $table): array
    {
        $connection = $this->inventory->connection;

        return match ($this->inventory->driver()) {
            'mysql', 'mariadb' => ['DROP TABLE IF EXISTS '.$this->quoteIdentifier($table).";\n".((array) $connection->selectOne('SHOW CREATE TABLE '.$this->quoteIdentifier($table)))['Create Table'].';', []],
            'pgsql' => $this->postgresDdl($table),
            default => $this->sqliteDdl($table),
        };
    }

    /**
     * @return array{0: string, 1: array<int, string>}
     */
    private function sqliteDdl(string $table): array
    {
        $connection = $this->inventory->connection;
        $create = (string) $connection->selectOne("select sql from sqlite_master where type = 'table' and name = ?", [$table])->sql;
        $indexes = collect($connection->select("select sql from sqlite_master where type = 'index' and tbl_name = ? and sql is not null", [$table]))->map(fn ($r) => $r->sql.';')->all();

        return ['DROP TABLE IF EXISTS '.$this->quoteIdentifier($table).";\n{$create};", $indexes];
    }

    /**
     * @return array{0: string, 1: array<int, string>}
     */
    private function postgresDdl(string $table): array
    {
        $connection = $this->inventory->connection;
        $schema = $connection->getSchemaBuilder()->getCurrentSchemaName() ?? 'public';
        $relation = $connection->selectOne('select c.oid from pg_class c join pg_namespace n on n.oid = c.relnamespace where n.nspname = ? and c.relname = ?', [$schema, $table]);
        $oid = (int) $relation->oid;
        $quoted = $this->quoteIdentifier($table);

        $columns = $connection->select(<<<'SQL'
            select a.attname as name, format_type(a.atttypid, a.atttypmod) as type, a.attnotnull as not_null,
                   pg_get_expr(d.adbin, d.adrelid) as default_value, a.attidentity as identity, a.attgenerated as generated
            from pg_attribute a left join pg_attrdef d on d.adrelid = a.attrelid and d.adnum = a.attnum
            where a.attrelid = ? and a.attnum > 0 and not a.attisdropped order by a.attnum
            SQL, [$oid]);

        $before = [];
        $lines = [];
        foreach ($columns as $column) {
            if ($column->default_value && preg_match("/nextval\\('([^']+)'::regclass\\)/", $column->default_value, $sequence)) {
                $before[] = 'CREATE SEQUENCE IF NOT EXISTS '.$sequence[1].';';
            }
            $line = '    '.$this->quoteIdentifier($column->name).' '.$column->type;
            if ($column->identity === 'a' || $column->identity === 'd') {
                $line .= ' GENERATED '.($column->identity === 'a' ? 'ALWAYS' : 'BY DEFAULT').' AS IDENTITY';
            } elseif ($column->generated === 's') {
                $line .= ' GENERATED ALWAYS AS ('.$column->default_value.') STORED';
            } elseif ($column->default_value !== null) {
                $line .= ' DEFAULT '.$column->default_value;
            }
            if ($column->not_null) {
                $line .= ' NOT NULL';
            }
            $lines[] = $line;
        }

        $after = [];
        foreach ($connection->select("select conname, contype, pg_get_constraintdef(oid) as definition from pg_constraint where conrelid = ? order by contype, conname", [$oid]) as $constraint) {
            $definition = 'CONSTRAINT '.$this->quoteIdentifier($constraint->conname).' '.$constraint->definition;
            if ($constraint->contype === 'f') {
                $after[] = "ALTER TABLE {$quoted} ADD {$definition};";
            } else {
                $lines[] = '    '.$definition;
            }
        }
        foreach ($connection->select('select indexdef from pg_indexes where schemaname = ? and tablename = ? and indexname not in (select conname from pg_constraint where conrelid = ?) order by indexname', [$schema, $table, $oid]) as $index) {
            $after[] = $index->indexdef.';';
        }
        foreach ($columns as $column) {
            if ($column->default_value && preg_match("/nextval\\('([^']+)'::regclass\\)/", $column->default_value, $sequence)) {
                $after[] = "SELECT setval('{$sequence[1]}', COALESCE((SELECT MAX(".$this->quoteIdentifier($column->name).") FROM {$quoted}), 0) + 1, false);";
            } elseif ($column->identity === 'a' || $column->identity === 'd') {
                $after[] = "SELECT setval(pg_get_serial_sequence('{$table}', '{$column->name}'), COALESCE((SELECT MAX(".$this->quoteIdentifier($column->name).") FROM {$quoted}), 0) + 1, false);";
            }
        }

        $create = implode("\n", $before).($before ? "\n" : '')."DROP TABLE IF EXISTS {$quoted} CASCADE;\nCREATE TABLE {$quoted} (\n".implode(",\n", $lines)."\n);";

        return [$create, $after];
    }

    private function literal(mixed $value): string
    {
        $driver = $this->inventory->driver();
        if (is_resource($value)) {
            $value = stream_get_contents($value);
            $binary = true;
        }
        $binary ??= is_string($value) && ! mb_check_encoding($value, 'UTF-8');

        return match (true) {
            $value === null => 'NULL',
            is_bool($value) => $driver === 'pgsql' ? ($value ? 'TRUE' : 'FALSE') : ($value ? '1' : '0'),
            is_int($value), is_float($value) => (string) $value,
            $binary => $driver === 'pgsql' ? "'\\x".bin2hex($value)."'::bytea" : "X'".bin2hex($value)."'",
            default => $this->inventory->connection->getPdo()->quote((string) $value),
        };
    }

    private function quoteIdentifier(string $name): string
    {
        return in_array($this->inventory->driver(), ['mysql', 'mariadb'], true) ? '`'.str_replace('`', '``', $name).'`' : '"'.str_replace('"', '""', $name).'"';
    }

    private function fileName(string $kind, string $extension): string
    {
        $database = Str::slug((string) basename((string) $this->inventory->connection->getDatabaseName())) ?: 'database';

        return "nexus-{$database}-{$this->inventory->driver()}-{$kind}-".now()->format('Ymd-His').'-'.Str::lower(Str::random(4)).".{$extension}";
    }

    /**
     * @return \Generator<int, array<string, mixed>>
     */
    public static function readJsonl(string $path): \Generator
    {
        $handle = fopen($path, 'rb');
        while (($line = fgets($handle)) !== false) {
            if (trim($line) !== '') {
                yield json_decode($line, true, flags: JSON_THROW_ON_ERROR);
            }
        }
        fclose($handle);
    }

    /**
     * @param  array<string, mixed>  $manifest
     */
    private function readme(array $manifest): string
    {
        return implode("\n", [
            'Nexus portable database export',
            '==============================',
            'Source: '.$manifest['source']['driver'].' '.$manifest['source']['server_version'].' ('.$manifest['source']['database'].')',
            'Created: '.$manifest['created_at'],
            'Tables: '.$manifest['totals']['tables'].', rows: '.$manifest['totals']['rows'],
            '',
            'Load it into any supported database (MySQL / MariaDB, PostgreSQL, SQLite):',
            '  1. Point .env at the new, empty database.',
            '  2. php artisan db:import-portable /path/to/this.zip --migrate',
            '     (creates the tables with the application\'s migrations, loads every row in foreign-key order,',
            '      resets sequences and checks every table\'s row count and checksum against manifest.json)',
            '  3. Add --files to restore uploaded documents into storage/app/public.',
            '',
            'data/<table>.jsonl  one JSON object per row; binary values as {"$base64": "..."}',
            'schema/<engine>.sql the source engine\'s own DDL, for reference',
        ])."\n";
    }
}
