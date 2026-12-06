<?php

declare(strict_types=1);

namespace App\Support\Database;

use Illuminate\Support\Facades\DB;

/**
 * Database triggers that refuse any UPDATE or DELETE on workflow_events (MySQL / MariaDB and PostgreSQL), so the
 * audit trail stays intact even outside the application. SQLite has none; the WorkflowEvent model guards it there.
 * A database restore drops them while it replaces the data and creates them again afterwards.
 */
final class WorkflowAuditTriggers
{
    public const MESSAGE = 'The audit trail cannot be changed.';

    public static function create(): void
    {
        $message = self::MESSAGE;

        match (DB::connection()->getDriverName()) {
            'mysql', 'mariadb' => self::run([
                "CREATE TRIGGER workflow_events_no_update BEFORE UPDATE ON workflow_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$message}'",
                "CREATE TRIGGER workflow_events_no_delete BEFORE DELETE ON workflow_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$message}'",
            ]),
            'pgsql' => self::run([
                "CREATE OR REPLACE FUNCTION workflow_events_immutable() RETURNS trigger AS \$\$ BEGIN RAISE EXCEPTION '{$message}'; END; \$\$ LANGUAGE plpgsql",
                'CREATE TRIGGER workflow_events_no_update BEFORE UPDATE ON workflow_events FOR EACH ROW EXECUTE FUNCTION workflow_events_immutable()',
                'CREATE TRIGGER workflow_events_no_delete BEFORE DELETE ON workflow_events FOR EACH ROW EXECUTE FUNCTION workflow_events_immutable()',
            ]),
            default => null,
        };
    }

    public static function drop(): void
    {
        match (DB::connection()->getDriverName()) {
            'mysql', 'mariadb' => self::run([
                'DROP TRIGGER IF EXISTS workflow_events_no_update',
                'DROP TRIGGER IF EXISTS workflow_events_no_delete',
            ]),
            'pgsql' => self::run([
                'DROP TRIGGER IF EXISTS workflow_events_no_update ON workflow_events',
                'DROP TRIGGER IF EXISTS workflow_events_no_delete ON workflow_events',
            ]),
            default => null,
        };
    }

    /**
     * @param  array<int, string>  $statements
     */
    private static function run(array $statements): void
    {
        foreach ($statements as $statement) {
            DB::unprepared($statement);
        }
    }
}
