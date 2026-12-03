<?php

declare(strict_types=1);

namespace App\Support\Database;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;

/**
 * SQL fragments that differ between the databases the application runs on (MySQL / MariaDB, PostgreSQL 16+ and
 * SQLite for tests). Use them inside selectRaw / whereRaw / groupBy instead of writing a vendor's function directly.
 * Column names passed in are trusted code, never user input.
 */
final class Sql
{
    public static function driver(?Connection $connection = null): string
    {
        return ($connection ?? DB::connection())->getDriverName();
    }

    /** "2026-12" for a date or timestamp column. */
    public static function yearMonth(string $column, ?Connection $connection = null): string
    {
        return match (self::driver($connection)) {
            'sqlite' => "strftime('%Y-%m', {$column})",
            'pgsql' => "to_char({$column}, 'YYYY-MM')",
            default => "date_format({$column}, '%Y-%m')",
        };
    }

    /** "2026-12-03" for a date or timestamp column. */
    public static function date(string $column, ?Connection $connection = null): string
    {
        return match (self::driver($connection)) {
            'sqlite' => "strftime('%Y-%m-%d', {$column})",
            'pgsql' => "to_char({$column}, 'YYYY-MM-DD')",
            default => "date_format({$column}, '%Y-%m-%d')",
        };
    }

    /** The year of a date column, as an integer. */
    public static function year(string $column, ?Connection $connection = null): string
    {
        return match (self::driver($connection)) {
            'sqlite' => "cast(strftime('%Y', {$column}) as integer)",
            'pgsql' => "cast(extract(year from {$column}) as integer)",
            default => "year({$column})",
        };
    }

    /** The month (1-12) of a date column, as an integer. */
    public static function month(string $column, ?Connection $connection = null): string
    {
        return match (self::driver($connection)) {
            'sqlite' => "cast(strftime('%m', {$column}) as integer)",
            'pgsql' => "cast(extract(month from {$column}) as integer)",
            default => "month({$column})",
        };
    }

    /** Whole days from one date/timestamp column (or expression) to another: $to - $from. */
    public static function daysBetween(string $from, string $to, ?Connection $connection = null): string
    {
        return match (self::driver($connection)) {
            'sqlite' => "(julianday({$to}) - julianday({$from}))",
            'pgsql' => "(extract(epoch from ({$to} - {$from})) / 86400.0)",
            default => "(timestampdiff(second, {$from}, {$to}) / 86400.0)",
        };
    }

    /** Hours from one timestamp column to another: $to - $from. */
    public static function hoursBetween(string $from, string $to, ?Connection $connection = null): string
    {
        return match (self::driver($connection)) {
            'sqlite' => "((julianday({$to}) - julianday({$from})) * 24.0)",
            'pgsql' => "(extract(epoch from ({$to} - {$from})) / 3600.0)",
            default => "(timestampdiff(second, {$from}, {$to}) / 3600.0)",
        };
    }

    /** A condition that is true when a boolean column is set (true on PostgreSQL, 1 elsewhere). */
    public static function isTrue(string $column, ?Connection $connection = null): string
    {
        return self::driver($connection) === 'pgsql' ? "{$column} = true" : "{$column} = 1";
    }

    /** Case-insensitive LIKE operator: ILIKE on PostgreSQL (its LIKE is case-sensitive), LIKE elsewhere. */
    public static function likeOperator(?Connection $connection = null): string
    {
        return self::driver($connection) === 'pgsql' ? 'ilike' : 'like';
    }

    /** A JSON / JSONB column as text, so it can be searched with LIKE. */
    public static function jsonAsText(string $column, ?Connection $connection = null): string
    {
        return self::driver($connection) === 'pgsql' ? "cast({$column} as text)" : $column;
    }
}
