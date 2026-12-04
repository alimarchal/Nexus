<?php

namespace App\Services\Database;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;

/**
 * What a database holds, the same way on MySQL / MariaDB, PostgreSQL and SQLite: its tables (in an order that loads
 * parents before children), their columns, primary keys and foreign keys, and a canonical form of each row, so an
 * export and an import can be compared row for row (checksums) even across database engines.
 */
class DatabaseInventory
{
    /** Tables that only hold throw-away state; left out unless asked for. */
    public const VOLATILE_TABLES = ['cache', 'cache_locks', 'sessions', 'jobs', 'job_batches', 'failed_jobs', 'password_reset_tokens'];

    public function __construct(public readonly Connection $connection) {}

    public static function for(?string $connection = null): self
    {
        return new self(DB::connection($connection));
    }

    public function driver(): string
    {
        return $this->connection->getDriverName();
    }

    /**
     * Base tables of the current database / schema, by name.
     *
     * @return array<int, string>
     */
    public function tables(): array
    {
        $schema = $this->connection->getSchemaBuilder();
        $tables = $this->driver() === 'sqlite' ? $schema->getTables() : $schema->getTables($schema->getCurrentSchemaName());

        return collect($tables)->pluck('name')
            ->reject(fn (string $name) => str_starts_with($name, 'sqlite_'))
            ->sort()->values()->all();
    }

    /**
     * @return array<int, array{name: string, type_name: string, type: string, nullable: bool, default: mixed, auto_increment: bool}>
     */
    public function columns(string $table): array
    {
        return $this->connection->getSchemaBuilder()->getColumns($table);
    }

    /**
     * Columns of the primary key (empty when the table has none).
     *
     * @return array<int, string>
     */
    public function primaryKey(string $table): array
    {
        foreach ($this->connection->getSchemaBuilder()->getIndexes($table) as $index) {
            if ($index['primary'] ?? false) {
                return $index['columns'];
            }
        }

        return [];
    }

    /**
     * @return array<int, array{columns: array<int, string>, foreign_table: string, foreign_columns: array<int, string>}>
     */
    public function foreignKeys(string $table): array
    {
        return $this->connection->getSchemaBuilder()->getForeignKeys($table);
    }

    /**
     * Tables ordered so that a referenced table comes before the tables pointing at it. Foreign keys that close a
     * cycle (a table pointing at itself, or two tables at each other) are returned as deferred: their columns are
     * loaded as NULL first and filled in once every row is in.
     *
     * @param  array<int, string>  $tables
     * @return array{order: array<int, string>, deferred: array<string, array<int, string>>}
     */
    public function loadOrder(array $tables): array
    {
        $edges = [];
        foreach ($tables as $table) {
            foreach ($this->foreignKeys($table) as $foreignKey) {
                $edges[$table][] = ['to' => $foreignKey['foreign_table'], 'columns' => $foreignKey['columns']];
            }
        }

        $order = [];
        $deferred = [];
        $state = [];
        $visit = function (string $table) use (&$visit, &$order, &$deferred, &$state, $edges, $tables): void {
            $state[$table] = 'visiting';
            foreach ($edges[$table] ?? [] as $edge) {
                if (! in_array($edge['to'], $tables, true)) {
                    continue;
                }
                if ($edge['to'] === $table || ($state[$edge['to']] ?? null) === 'visiting') {
                    $deferred[$table] = array_values(array_unique([...($deferred[$table] ?? []), ...$edge['columns']]));

                    continue;
                }
                if (! isset($state[$edge['to']])) {
                    $visit($edge['to']);
                }
            }
            $state[$table] = 'done';
            $order[] = $table;
        };

        foreach ($tables as $table) {
            if (! isset($state[$table])) {
                $visit($table);
            }
        }

        return ['order' => $order, 'deferred' => $deferred];
    }

    /**
     * Read a table in primary-key order, in chunks, as plain arrays.
     *
     * @return \Generator<int, array<string, mixed>>
     */
    public function rows(string $table, int $chunk = 1000): \Generator
    {
        $order = $this->primaryKey($table) ?: array_column($this->columns($table), 'name');
        $offset = 0;

        do {
            $query = $this->connection->table($table);
            foreach ($order as $column) {
                $query->orderBy($column);
            }
            $batch = $query->offset($offset)->limit($chunk)->get();
            foreach ($batch as $row) {
                yield (array) $row;
            }
            $offset += $chunk;
        } while ($batch->count() === $chunk);
    }

    /**
     * Turn a value read from the database into something JSON can carry exactly: binary data and streams become
     * {"$base64": "..."}; everything else stays as read.
     */
    public static function exportValue(mixed $value): mixed
    {
        if (is_resource($value)) {
            $value = stream_get_contents($value);

            return ['$base64' => base64_encode((string) $value)];
        }
        if (is_string($value) && ! mb_check_encoding($value, 'UTF-8')) {
            return ['$base64' => base64_encode($value)];
        }

        return $value;
    }

    public static function importValue(mixed $value): mixed
    {
        if (is_array($value) && array_key_exists('$base64', $value)) {
            return base64_decode((string) $value['$base64'], true);
        }

        return $value;
    }

    /**
     * One canonical string per value, so the same data reads the same on every engine: booleans as 1/0, decimals
     * without trailing zeros, JSON with sorted keys, binary as base64.
     */
    public static function canonical(mixed $value): string
    {
        $value = self::exportValue($value);

        return match (true) {
            $value === null => "\0NULL",
            is_bool($value) => $value ? '1' : '0',
            is_array($value) => 'b64:'.$value['$base64'],
            is_int($value) => (string) $value,
            is_float($value) => self::number(rtrim(rtrim(sprintf('%.10F', $value), '0'), '.')),
            default => self::text((string) $value),
        };
    }

    /**
     * sha256 of a table's rows in canonical form (rows sorted, so the order they were read in does not matter).
     *
     * @param  iterable<array<string, mixed>>  $rows
     * @param  array<int, string>  $columns
     */
    public static function checksum(iterable $rows, array $columns): string
    {
        sort($columns);
        $lines = [];
        foreach ($rows as $row) {
            $lines[] = hash('sha256', implode("\x1f", array_map(fn (string $c) => self::canonical(self::importValue($row[$c] ?? null)), $columns)));
        }
        sort($lines);

        return hash('sha256', implode("\n", $lines));
    }

    private static function text(string $value): string
    {
        if (preg_match('/^-?\d+\.\d+$/', $value)) {
            return self::number($value);
        }
        if ($value !== '' && ($value[0] === '{' || $value[0] === '[')) {
            $decoded = json_decode($value, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                return 'json:'.json_encode(self::sortKeys($decoded), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
            }
        }
        // PostgreSQL may return timestamps with a fraction or zone the other engines do not keep.
        if (preg_match('/^(\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2})(\.0+)?([+-]00(:?00)?)?$/', $value, $match)) {
            return str_replace('T', ' ', $match[1]);
        }

        return $value;
    }

    private static function number(string $value): string
    {
        if (str_contains($value, '.')) {
            $value = rtrim(rtrim($value, '0'), '.');
        }

        return $value === '-0' ? '0' : $value;
    }

    /**
     * @param  array<mixed>  $value
     * @return array<mixed>
     */
    private static function sortKeys(array $value): array
    {
        if (! array_is_list($value)) {
            ksort($value);
        }

        return array_map(fn ($item) => is_array($item) ? self::sortKeys($item) : $item, $value);
    }
}
