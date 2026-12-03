<?php

declare(strict_types=1);

namespace App\Support\Database;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Change the allowed values of an enum column on every supported database.
 *
 * MySQL and SQLite change the column with the schema builder. PostgreSQL has no ENUM column: Laravel stores an
 * enum as varchar with a CHECK constraint named "{table}_{column}_check", and "->change()" on it is not supported,
 * so the constraint is replaced instead.
 */
final class EnumColumn
{
    /**
     * @param  array<int, string>  $values
     */
    public static function change(string $table, string $column, array $values, ?string $default = null, bool $nullable = false, ?string $comment = null): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            Schema::table($table, function (Blueprint $blueprint) use ($column, $values, $default, $nullable, $comment): void {
                $definition = $blueprint->enum($column, $values)->nullable($nullable);

                if ($default !== null) {
                    $definition->default($default);
                }

                if ($comment !== null) {
                    $definition->comment($comment);
                }

                $definition->change();
            });

            return;
        }

        $constraint = "{$table}_{$column}_check";
        $list = implode(', ', array_map(fn (string $value): string => DB::getPdo()->quote($value), $values));

        DB::statement("alter table \"{$table}\" drop constraint if exists \"{$constraint}\"");
        DB::statement("alter table \"{$table}\" add constraint \"{$constraint}\" check (\"{$column}\" in ({$list}))");

        if ($default !== null) {
            DB::statement("alter table \"{$table}\" alter column \"{$column}\" set default ".DB::getPdo()->quote($default));
        }

        if ($comment !== null) {
            DB::statement("comment on column \"{$table}\".\"{$column}\" is ".DB::getPdo()->quote($comment));
        }
    }
}
