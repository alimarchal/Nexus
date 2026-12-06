<?php

use App\Models\User;
use App\Models\WorkflowEvent;
use App\Services\Database\DatabaseExporter;
use App\Services\Database\DatabaseInventory;
use App\Services\Database\PortableImporter;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->create();
    $this->admin->assignRole('super-admin');
    $this->exports = [];
});

afterEach(function () {
    foreach ($this->exports as $file) {
        File::delete(DatabaseExporter::directory().'/'.$file);
    }
});

test('only super admin or the export permission opens the database page', function () {
    $user = User::factory()->create();
    actAs($this, $user)->get(route('settings.database.index'))->assertForbidden();
    actAs($this, $user)->post(route('settings.database.store'), ['format' => 'sql'])->assertForbidden();

    $user->givePermissionTo('export database backups');
    actAs($this, $user)->get(route('settings.database.index'))->assertOk()->assertSee('Portable (.zip)');
});

test('a portable export carries every row with counts and checksums, and loads back exactly', function () {
    DB::table('users')->where('id', $this->admin->id)->update(['name' => "Ünïcode 'quoted' \"name\" اردو"]);

    actAs($this, $this->admin)->post(route('settings.database.store'), ['format' => 'portable'])->assertSessionHas('exported');
    $file = session('exported');
    $this->exports[] = $file;

    $zip = new ZipArchive;
    $zip->open(DatabaseExporter::directory().'/'.$file);
    $manifest = json_decode($zip->getFromName('manifest.json'), true);
    expect($manifest['format'])->toBe('nexus-portable-db')
        ->and($manifest['tables']['users']['rows'])->toBe(User::count())
        ->and($manifest['tables'])->not->toHaveKey('sessions')
        ->and($zip->getFromName('data/users.jsonl'))->toContain('اردو');
    $zip->close();

    $before = DatabaseInventory::checksum(DatabaseInventory::for()->rows('users'), array_column(DatabaseInventory::for()->columns('users'), 'name'));
    DB::table('users')->update(['name' => 'changed']);

    $result = (new PortableImporter(DatabaseInventory::for()))->import(DatabaseExporter::directory().'/'.$file);

    expect(collect($result['verified'])->every(fn ($check) => $check['ok']))->toBeTrue()
        ->and(DatabaseInventory::checksum(DatabaseInventory::for()->rows('users'), array_column(DatabaseInventory::for()->columns('users'), 'name')))->toBe($before)
        ->and(User::find($this->admin->id)->name)->toBe("Ünïcode 'quoted' \"name\" اردو");
});

test('the sql export is a phpMyAdmin-style script with the tables and inserts, and is downloaded through the app only', function () {
    actAs($this, $this->admin)->post(route('settings.database.store'), ['format' => 'sql', 'zip' => '0'])->assertSessionHas('exported');
    $file = session('exported');
    $this->exports[] = $file;
    $sql = File::get(DatabaseExporter::directory().'/'.$file);

    expect($sql)->toContain('CREATE TABLE')->toContain('INSERT INTO')->toMatch('/[`"]users[`"]/')->toContain('COMMIT;');

    actAs($this, $this->admin)->get(route('settings.database.download', $file))->assertOk()->assertDownload($file);
    actAs($this, $this->admin)->get(route('settings.database.download', '..%2F.env'))->assertNotFound();
    actAs($this, $this->admin)->delete(route('settings.database.destroy', $file))->assertRedirect();
    expect(File::exists(DatabaseExporter::directory().'/'.$file))->toBeFalse();
});

test('the import command verifies the data', function () {
    $this->artisan('db:export', ['--format' => 'portable'])->assertSuccessful();
    $file = collect(File::files(DatabaseExporter::directory()))->sortByDesc(fn ($f) => $f->getMTime())->first()->getFilename();
    $this->exports[] = $file;

    $this->artisan('db:import-portable', ['path' => DatabaseExporter::directory().'/'.$file, '--force' => true])
        ->expectsOutputToContain('Every table verified')->assertSuccessful();
});

test('a restore brings back the workflow audit trail and logs that its protection was lifted', function () {
    WorkflowEvent::query()->create(['event' => 'started', 'actor_name' => 'Maker One']);

    actAs($this, $this->admin)->post(route('settings.database.store'), ['format' => 'portable'])->assertSessionHas('exported');
    $file = session('exported');
    $this->exports[] = $file;

    $result = (new PortableImporter(DatabaseInventory::for()))->import(DatabaseExporter::directory().'/'.$file);

    expect($result['verified']['workflow_events']['ok'])->toBeTrue()
        ->and(WorkflowEvent::query()->sole()->actor_name)->toBe('Maker One')
        ->and(DB::table('activity_log')->where('event', 'database_restore_trigger_bypass')->count())->toBe(1);
});
