<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateActivityLogTable extends Migration
{
    public function up()
    {
        Schema::connection(config('activitylog.database_connection'))->create(config('activitylog.table_name'), function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('log_name')->nullable();
            $table->text('description');
            $table->string('subject_type')->nullable();
            $table->string('event')->nullable();
            // UUID and integer keys both fit. PostgreSQL pads CHAR with spaces on read, so it gets VARCHAR.
            $keyType = Schema::getConnection()->getDriverName() === 'pgsql' ? 'string' : 'char';
            $table->{$keyType}('subject_id', 36)->nullable();
            $table->string('causer_type')->nullable();
            $table->{$keyType}('causer_id', 36)->nullable();
            $table->json('properties')->nullable();
            $table->string('batch_uuid', 36)->nullable();
            $table->timestamps();
            $table->index('log_name');
            $table->index(['subject_type', 'subject_id'], 'subject');
            $table->index(['causer_type', 'causer_id'], 'causer');
        });
    }

    public function down()
    {
        Schema::connection(config('activitylog.database_connection'))->dropIfExists(config('activitylog.table_name'));
    }
}
