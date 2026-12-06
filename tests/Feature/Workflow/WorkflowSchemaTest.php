<?php

use App\Exceptions\WorkflowException;
use App\Models\Branch;
use App\Models\User;
use App\Models\WorkflowEvent;
use Database\Seeders\BajkAccountOpeningSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

test('every workflow engine table exists', function (string $table): void {
    expect(Schema::hasTable($table))->toBeTrue();
})->with([
    'workflow_definitions', 'workflow_versions', 'workflow_stages', 'workflow_transitions', 'workflow_queue_members',
    'workflow_instances', 'workflow_participants', 'workflow_events', 'workflow_observations', 'workflow_observation_replies',
    'risk_categories', 'designations', 'user_profile_changes',
]);

test('users and account opening requests get the new columns', function (): void {
    expect(Schema::hasColumns('users', ['designation_id', 'seed_key']))->toBeTrue()
        ->and(Schema::hasColumns('account_opening_requests', ['risk_category_id', 'workflow_instance_id']))->toBeTrue();
});

test('workflow events cannot be updated or deleted', function (): void {
    $event = WorkflowEvent::query()->create(['event' => 'started', 'actor_name' => 'Maker One']);

    expect(fn () => $event->update(['actor_name' => 'Someone else']))->toThrow(WorkflowException::class, 'The audit trail cannot be changed.')
        ->and(fn () => $event->delete())->toThrow(WorkflowException::class, 'The audit trail cannot be changed.')
        ->and(WorkflowEvent::query()->sole()->actor_name)->toBe('Maker One');
});

test('account opening status accepts declined', function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(BajkAccountOpeningSeeder::class);
    $this->branch = Branch::factory()->create();
    $maker = User::factory()->create(['branch_id' => $this->branch->id]);
    $maker->assignRole('super-admin');
    $request = completeAof($this, $maker);

    DB::table('account_opening_requests')->where('id', $request->id)->update(['status' => 'declined']);

    expect($request->fresh()->status)->toBe('declined');
});
