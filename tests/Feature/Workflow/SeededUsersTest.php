<?php

use App\Models\Branch;
use App\Models\Region;
use App\Models\User;
use App\Models\WorkflowEvent;
use App\Models\WorkflowInstance;
use App\Models\WorkflowQueueMember;
use App\Support\Workflow\AofStandardRoute;
use Database\Seeders\BajkAccountOpeningSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\Support\AofActors;

beforeEach(function (): void {
    Storage::fake('public');
    Storage::fake('local');
    $this->seed(RolesAndPermissionsSeeder::class);

    foreach (['Operations Division' => 'OD', 'Compliance Division' => 'CD'] as $name => $short) {
        DB::table('divisions')->insert(['name' => $name, 'short_name' => $short, 'created_at' => now(), 'updated_at' => now()]);
    }

    $this->regions = collect(['Muzaffarabad', 'Rawalakot', 'Kotli', 'Mirpur'])
        ->map(fn (string $name) => Region::factory()->create(['name' => $name]));
    $this->branchWithLogin = Branch::factory()->create(['code' => '0001', 'name' => 'Main Branch', 'region_id' => $this->regions[0]->id]);
    $this->branchWithout = Branch::factory()->create(['code' => '0088', 'name' => 'Leepa', 'region_id' => $this->regions[2]->id]);

    $this->existingManager = User::factory()->create(['email' => 'manager0001@bankajk.com', 'name' => 'Branch 0001-1-1', 'branch_id' => $this->branchWithLogin->id]);
    $this->existingManager->assignRole('branch');
});

function runSeededUsersMigration(): void
{
    (require database_path('migrations/2026_12_06_000003_seed_aof_users_and_desks.php'))->up();
}

function usersWithRole(string $role, ?int $branchId = null): Collection
{
    return User::role($role)->when($branchId !== null, fn ($query) => $query->where('branch_id', $branchId))->get();
}

test('every branch has one maker and one checker after migrate', function (): void {
    runSeededUsersMigration();

    foreach ([$this->branchWithLogin, $this->branchWithout] as $branch) {
        $makers = usersWithRole('aof-branch-maker', $branch->id);
        $checkers = usersWithRole('aof-branch-checker', $branch->id);

        expect($makers)->toHaveCount(1)
            ->and($checkers)->toHaveCount(1)
            ->and($makers->first()->email)->toBe("maker{$branch->code}@bankajk.com")
            ->and($makers->first()->name)->toBe("Maker {$branch->code} {$branch->name}")
            ->and($makers->first()->hasRole('branch'))->toBeTrue()
            ->and(Hash::check('password@999', $makers->first()->password))->toBeTrue()
            ->and($checkers->first()->email)->toBe("manager{$branch->code}@bankajk.com");
    }

    // The existing branch login became the checker; it was not duplicated or renamed.
    expect(usersWithRole('aof-branch-checker', $this->branchWithLogin->id)->first()->id)->toBe($this->existingManager->id)
        ->and($this->existingManager->fresh()->name)->toBe('Branch 0001-1-1')
        ->and(User::query()->where('email', 'manager0001@bankajk.com')->count())->toBe(1)
        ->and(User::query()->where('email', 'manager0088@bankajk.com')->value('name'))->toBe('Branch Manager 0088 Leepa')
        ->and(usersWithRole('aof-branch-maker', $this->branchWithLogin->id)->first()->designation?->name)->toBe('Officer (Inputter)')
        ->and(User::query()->where('email', 'manager0088@bankajk.com')->first()->designation?->name)->toBe('Branch Manager');
});

test('running the seeding twice creates no duplicates and keeps a renamed user\'s name', function (): void {
    runSeededUsersMigration();
    $usersAfterFirstRun = User::query()->count();

    $maker = usersWithRole('aof-branch-maker', $this->branchWithLogin->id)->first();
    $maker->update(['name' => 'Ayesha Khan', 'email' => 'ayesha.khan@bankajk.com']);
    $officer = User::query()->where('email', 'aof.desk.kotli@bankajk.com')->firstOrFail();
    $officer->update(['name' => 'Kamran Ali']);

    runSeededUsersMigration();

    expect(User::query()->count())->toBe($usersAfterFirstRun)
        ->and($maker->fresh()->name)->toBe('Ayesha Khan')
        ->and($maker->fresh()->email)->toBe('ayesha.khan@bankajk.com')
        ->and($officer->fresh()->name)->toBe('Kamran Ali')
        ->and(WorkflowQueueMember::query()->where('user_id', $officer->id)->count())->toBe(1);
});

test('seeded users an admin deleted stay deleted when the seeding runs again', function (): void {
    runSeededUsersMigration();

    $maker = usersWithRole('aof-branch-maker', $this->branchWithLogin->id)->first();
    $officer = User::query()->where('email', 'aof.desk.kotli@bankajk.com')->firstOrFail();
    $checker = User::query()->where('email', 'manager0088@bankajk.com')->firstOrFail();
    $usersAfterFirstRun = User::withTrashed()->count();
    collect([$maker, $officer, $checker])->each->delete();

    runSeededUsersMigration();

    expect(User::withTrashed()->count())->toBe($usersAfterFirstRun)
        ->and($maker->fresh()->trashed())->toBeTrue()
        ->and($officer->fresh()->trashed())->toBeTrue()
        ->and($checker->fresh()->trashed())->toBeTrue()
        ->and(User::query()->where('email', 'maker0001@bankajk.com')->exists())->toBeFalse();
});

test('each region desk has one officer', function (): void {
    runSeededUsersMigration();

    foreach ($this->regions as $region) {
        $members = WorkflowQueueMember::query()->where('queue_key', WorkflowQueueMember::regionQueue($region->id))->where('is_active', true)->get();
        $officer = User::query()->findOrFail($members->first()->user_id);

        expect($members)->toHaveCount(1)
            ->and($officer->email)->toBe('aof.desk.'.strtolower($region->name).'@bankajk.com')
            ->and($officer->name)->toBe("Operations Desk Officer {$region->name}")
            ->and($officer->hasRole('aof-desk-officer'))->toBeTrue()
            ->and($officer->division?->name)->toBe('Operations Division')
            ->and($officer->designation?->name)->toBe('Operations Desk Officer');
    }

    $manager = User::query()->where('email', 'aof.desk.manager@bankajk.com')->firstOrFail();
    $compliance = User::query()->where('email', 'aof.compliance@bankajk.com')->firstOrFail();

    expect($manager->hasRole('aof-desk-manager'))->toBeTrue()
        ->and($manager->division?->name)->toBe('Operations Division')
        ->and($compliance->hasRole('aof-compliance'))->toBeTrue()
        ->and($compliance->division?->name)->toBe('Compliance Division')
        ->and(WorkflowQueueMember::query()->where('queue_key', AofStandardRoute::COMPLIANCE_QUEUE)->pluck('user_id')->all())->toBe([$compliance->id]);
});

test('existing requests start on the workflow: acknowledged ones completed, the rest back with their maker', function (): void {
    coreBankingAnswers();
    $this->seed(BajkAccountOpeningSeeder::class);
    $this->region = $this->regions[0];
    AofActors::create($this);

    // Two requests from before the engine: no instance, statuses from the old flow.
    $acknowledged = completeAof($this, $this->maker);
    $pending = completeAof($this, $this->maker);
    $deleted = completeAof($this, $this->maker);
    foreach ([$acknowledged, $pending, $deleted] as $i => $request) {
        DB::table('account_opening_requests')->where('id', $request->id)->update(['workflow_instance_id' => null]);
        // Detached, not deleted: the audit trail's trigger refuses to delete events (PostgreSQL fires it on a cascade).
        WorkflowInstance::query()->where('subject_id', $request->id)->update(['subject_id' => "detached-{$i}"]);
    }
    DB::table('account_opening_requests')->where('id', $acknowledged->id)->update(['status' => 'approved', 'cbs_status' => 'acknowledged']);
    DB::table('account_opening_requests')->where('id', $pending->id)->update(['status' => 'approved', 'cbs_status' => 'pending', 'locked_at' => now()]);
    $deleted->delete();

    (require database_path('migrations/2026_12_06_000004_start_workflow_for_existing_account_openings.php'))->up();

    $done = WorkflowInstance::query()->where('subject_id', $acknowledged->id)->firstOrFail();
    $back = WorkflowInstance::query()->where('subject_id', $pending->id)->firstOrFail();

    expect($done->stage->key)->toBe('completed')
        ->and($done->status)->toBe('completed')
        ->and($acknowledged->fresh()->workflow_instance_id)->toBe($done->id)
        ->and($acknowledged->fresh()->status)->toBe('approved')
        ->and($back->stage->key)->toBe('maker')
        ->and($back->status)->toBe(WorkflowInstance::STATUS_ACTIVE)
        ->and($back->assigned_user_id)->toBe($this->maker->id)
        ->and($pending->fresh()->status)->toBe('draft')
        ->and($pending->fresh()->locked_at)->toBeNull()
        ->and(WorkflowEvent::query()->where('instance_id', $back->id)->where('event', 'started')->count())->toBe(1)
        ->and(WorkflowInstance::query()->where('subject_id', $deleted->id)->firstOrFail()->stage->key)->toBe('maker');

    // A second run leaves them alone.
    (require database_path('migrations/2026_12_06_000004_start_workflow_for_existing_account_openings.php'))->up();
    expect(WorkflowInstance::query()->whereIn('subject_id', [$acknowledged->id, $pending->id, $deleted->id])->count())->toBe(3);
});
