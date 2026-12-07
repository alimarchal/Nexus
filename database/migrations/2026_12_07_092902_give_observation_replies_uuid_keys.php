<?php

use App\Models\WorkflowObservationReply;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * workflow_observation_replies got uuid keys after its first release (attachments need them: media.model_id is a uuid
 * column). A database that had already created the table kept an integer id, so every branch reply failed there. This
 * rebuilds such a table with uuid keys, keeping any row and pointing its files at the new key. A table that already
 * has uuid keys is left alone.
 */
return new class extends Migration
{
    private const TABLE = 'workflow_observation_replies';

    public function up(): void
    {
        if (! Schema::hasTable(self::TABLE) || ! in_array(strtolower(Schema::getColumnType(self::TABLE, 'id')), ['bigint', 'int8', 'integer', 'int', 'int4'], true)) {
            return;
        }

        $rows = DB::table(self::TABLE)->orderBy('id')->get();

        Schema::drop(self::TABLE);
        Schema::create(self::TABLE, function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('observation_id')->constrained('workflow_observations', indexName: 'wf_replies_observation_fk')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users', indexName: 'wf_replies_user_fk')->nullOnDelete();
            $table->string('user_name')->nullable();
            $table->string('user_designation', 120)->nullable();
            $table->string('user_office')->nullable();
            $table->text('body');
            $table->timestamps();
        });

        // Where media.model_id is a native uuid column no file can point at an integer key, so there is nothing to move.
        $mediaKeysAreText = Schema::hasTable('media') && strtolower(Schema::getColumnType('media', 'model_id')) !== 'uuid';

        foreach ($rows as $row) {
            $id = (string) Str::uuid7();
            DB::table(self::TABLE)->insert(['id' => $id] + collect((array) $row)->except('id')->all());
            if ($mediaKeysAreText) {
                DB::table('media')->where('model_type', WorkflowObservationReply::class)->where('model_id', (string) $row->id)->update(['model_id' => $id]);
            }
        }
    }

    /**
     * The uuid keys stay: an integer key is what broke replies.
     */
    public function down(): void {}
};
