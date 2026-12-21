<?php

declare(strict_types=1);

namespace App\Support\Database;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Foreign key to a uuid primary key that works whatever type that key was created with. On MariaDB 10.7+ the
 * "mariadb" driver makes uuid() a native UUID column, while tables created earlier (or by the "mysql" driver) hold
 * char(36); a foreign key between the two fails with errno 150. The new column copies the parent's type instead.
 */
final class UuidKey
{
    public static function foreignTo(Blueprint $table, string $column, string $parentTable, string $constraint, bool $cascadeOnDelete = true): void
    {
        $parentType = collect(Schema::getColumns($parentTable))->firstWhere('name', 'id')['type_name'] ?? 'char';

        if ($parentType === 'uuid') {
            $table->uuid($column);
        } else {
            $table->char($column, 36);
        }

        $foreign = $table->foreign($column, $constraint)->references('id')->on($parentTable);

        if ($cascadeOnDelete) {
            $foreign->cascadeOnDelete();
        }
    }
}
