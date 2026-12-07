<?php

use App\Models\WorkflowObservationReply;
use App\Services\AccountOpeningWorkflow;
use App\Services\Workflow\ObservationService;
use Database\Seeders\BajkAccountOpeningSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\AofActors;

/*
 * A database that created workflow_observation_replies before its key became a uuid kept an integer id, so every
 * branch reply failed there. The migration rebuilds the table with uuid keys and keeps any reply (and its files).
 */
beforeEach(function (): void {
    Storage::fake('public');
    Storage::fake('local');
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(BajkAccountOpeningSeeder::class);
    AofActors::create($this);
    $workflow = app(AccountOpeningWorkflow::class);
    $request = AofActors::toDesk($this, completeAof($this, $this->maker));
    $workflow->engine()->pick($workflow->instance($request), $this->officer);
    $this->observationId = app(ObservationService::class)->raise($workflow->instance($request), $this->officer, ['field_key' => null, 'field_label' => null, 'section' => null, 'body' => 'Attach the salary certificate'])->id;
});

function migrateReplyKeys(): void
{
    (require database_path('migrations/2026_12_07_092902_give_observation_replies_uuid_keys.php'))->up();
}

test('an integer-keyed replies table is rebuilt with uuid keys, keeping its rows and their files', function (): void {
    Schema::drop('workflow_observation_replies');
    Schema::create('workflow_observation_replies', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('observation_id')->constrained('workflow_observations');
        $table->unsignedBigInteger('user_id')->nullable();
        $table->string('user_name')->nullable();
        $table->string('user_designation', 120)->nullable();
        $table->string('user_office')->nullable();
        $table->text('body');
        $table->timestamps();
    });
    DB::table('workflow_observation_replies')->insert(['id' => 7, 'observation_id' => $this->observationId, 'body' => 'Old reply', 'created_at' => now(), 'updated_at' => now()]);
    // A file on the old integer key can only exist where media.model_id is a text column (SQLite, MySQL).
    $mediaKeysAreText = strtolower(Schema::getColumnType('media', 'model_id')) !== 'uuid';
    if ($mediaKeysAreText) {
        DB::table('media')->insert([
            'model_type' => WorkflowObservationReply::class, 'model_id' => '7', 'uuid' => (string) Str::uuid(),
            'collection_name' => 'attachments', 'name' => 'a', 'file_name' => 'a.pdf', 'disk' => 'local', 'size' => 1,
            'manipulations' => '[]', 'custom_properties' => '[]', 'generated_conversions' => '[]', 'responsive_images' => '[]',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    migrateReplyKeys();

    $row = DB::table('workflow_observation_replies')->first();
    expect(Str::isUuid($row->id))->toBeTrue()
        ->and($row->body)->toBe('Old reply');
    if ($mediaKeysAreText) {
        expect(DB::table('media')->where('model_type', WorkflowObservationReply::class)->value('model_id'))->toBe($row->id);
    }

    DB::table('workflow_observation_replies')->insert(['id' => (string) Str::uuid(), 'observation_id' => $this->observationId, 'body' => 'New reply', 'created_at' => now(), 'updated_at' => now()]);
    expect(DB::table('workflow_observation_replies')->count())->toBe(2);
});

test('a table that already has uuid keys is left alone', function (): void {
    $before = Schema::getColumnType('workflow_observation_replies', 'id');

    migrateReplyKeys();

    expect(Schema::getColumnType('workflow_observation_replies', 'id'))->toBe($before)
        ->and(Schema::hasColumn('workflow_observation_replies', 'body'))->toBeTrue();
});
