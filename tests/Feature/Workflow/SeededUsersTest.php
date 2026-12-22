<?php

use App\Models\Branch;
use App\Models\Region;
use App\Models\User;
use App\Models\WorkflowQueueMember;
use App\Support\Workflow\AofStandardRoute;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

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
