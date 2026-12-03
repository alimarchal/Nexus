<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * The activity log keeps who did something (causer_id) and to what (subject_id) as char(36), so both integer and
     * UUID keys fit. MySQL drops a CHAR column's trailing spaces when it is read, PostgreSQL does not: user 5 came back
     * as "5" and 35 spaces and never matched its user, so the history showed no names. On PostgreSQL the two columns
     * become varchar(36) (the cast trims the padding of existing rows). MySQL, MariaDB and SQLite are left as they are.
     */
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        $table = config('activitylog.table_name', 'activity_log');

        DB::statement("alter table \"{$table}\" alter column \"subject_id\" type varchar(36)");
        DB::statement("alter table \"{$table}\" alter column \"causer_id\" type varchar(36)");
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        $table = config('activitylog.table_name', 'activity_log');

        DB::statement("alter table \"{$table}\" alter column \"subject_id\" type char(36)");
        DB::statement("alter table \"{$table}\" alter column \"causer_id\" type char(36)");
    }
};
