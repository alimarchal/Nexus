<?php

declare(strict_types=1);

namespace App\Support\Workflow;

use App\Models\Branch;
use App\Models\Designation;
use App\Models\Division;
use App\Models\Region;
use App\Models\User;
use App\Models\WorkflowQueueMember;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * The people of the account opening route, created by a migration so "php artisan migrate" brings them in:
 * a maker and a checker for every branch, a desk officer for every region, one desk manager and one Compliance officer.
 *
 * Every user is found by a stable seed_key first, so a re-run never duplicates anyone and never overwrites a name or
 * email the admin changed later. Passwords are set only when a user is created.
 */
final class AofSeededUsers
{
    public const DESIGNATIONS = [
        'Branch Manager', 'Operations Manager', 'Officer (Inputter)', 'Credit Officer',
        'Operations Desk Officer', 'Operations Desk Manager', 'Compliance Officer',
    ];

    public const SEED_KEY_PREFIXES = ['aof-maker:', 'aof-checker:', 'aof-desk-officer:', 'aof-desk-manager', 'aof-compliance'];

    private const DOMAIN = '@bankajk.com';

    /** @var array<string, int> */
    private array $designations = [];

    public static function install(): void
    {
        (new self)->run();
    }

    private function run(): void
    {
        // A fresh install has no branches while migrating; DatabaseSeeder runs this again once they exist.
        if (! Branch::query()->exists()) {
            return;
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (['branch', 'aof-branch-maker', 'aof-branch-checker', 'aof-desk-officer', 'aof-desk-manager', 'aof-compliance'] as $role) {
            Role::findOrCreate($role, 'web');
        }

        foreach (self::DESIGNATIONS as $name) {
            $this->designations[$name] = (int) Designation::query()->firstOrCreate(['name' => $name], ['is_active' => true])->id;
        }

        DB::transaction(function (): void {
            foreach (Branch::query()->orderBy('code')->get() as $branch) {
                $this->checker($branch);
                $this->maker($branch);
            }

            $operations = Division::query()->where('name', 'Operations Division')->value('id');
            foreach (Region::query()->orderBy('id')->get() as $region) {
                $officer = $this->person('aof-desk-officer:'.$region->id, 'aof.desk.'.Str::slug($region->name).self::DOMAIN, [
                    'name' => 'Operations Desk Officer '.$region->name, 'division_id' => $operations, 'region_id' => $region->id,
                ], ['aof-desk-officer'], 'Operations Desk Officer');
                $this->joinQueue($officer, WorkflowQueueMember::regionQueue((int) $region->id));
            }

            $this->person('aof-desk-manager', 'aof.desk.manager'.self::DOMAIN, [
                'name' => 'Operations Desk Manager', 'division_id' => $operations,
            ], ['aof-desk-manager'], 'Operations Desk Manager');

            $compliance = $this->person('aof-compliance', 'aof.compliance'.self::DOMAIN, [
                'name' => 'Compliance Officer', 'division_id' => Division::query()->where('name', 'Compliance Division')->value('id'),
            ], ['aof-compliance'], 'Compliance Officer');
            $this->joinQueue($compliance, AofStandardRoute::COMPLIANCE_QUEUE);
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** The branch's existing manager login becomes its checker; a branch without one gets it created. */
    private function checker(Branch $branch): void
    {
        $seedKey = 'aof-checker:'.$branch->code;
        $user = User::withTrashed()->where('seed_key', $seedKey)->first()
            ?? User::withTrashed()->where('email', 'manager'.$branch->code.self::DOMAIN)->first()
            ?? User::role('branch')->where('branch_id', $branch->id)->whereNull('seed_key')->orderBy('id')->first();

        // An admin deleted this login: it stays deleted, and is neither restored nor created again.
        if ($user?->trashed()) {
            return;
        }

        if ($user === null) {
            $this->person($seedKey, 'manager'.$branch->code.self::DOMAIN, [
                'name' => 'Branch Manager '.$branch->code.' '.$branch->name, 'branch_id' => $branch->id,
            ], ['branch', 'aof-branch-checker'], 'Branch Manager');

            return;
        }

        $this->claim($user, $seedKey, ['branch', 'aof-branch-checker'], 'Branch Manager');
    }

    private function maker(Branch $branch): void
    {
        $this->person('aof-maker:'.$branch->code, 'maker'.$branch->code.self::DOMAIN, [
            'name' => 'Maker '.$branch->code.' '.$branch->name, 'branch_id' => $branch->id,
        ], ['branch', 'aof-branch-maker'], 'Officer (Inputter)');
    }

    /**
     * Finds the user by seed key, then by email; creates them only when neither exists. A user an admin deleted stays
     * deleted, so null is returned and nobody is created in their place (the deleted row still holds the email).
     *
     * @param  array<string, mixed>  $attributes  used only when the user is created
     * @param  list<string>  $roles
     */
    private function person(string $seedKey, string $email, array $attributes, array $roles, string $designation): ?User
    {
        $user = User::withTrashed()->where('seed_key', $seedKey)->first()
            ?? User::withTrashed()->where('email', $email)->first();

        if ($user?->trashed()) {
            return null;
        }

        if ($user === null) {
            $user = new User;
            $user->forceFill([
                ...$attributes,
                'email' => $email,
                'password' => Hash::make((string) config('workflow.default_user_password')),
                'email_verified_at' => now(),
                'is_active' => 'Yes',
                'designation_id' => $this->designations[$designation] ?? null,
                'seed_key' => $seedKey,
            ])->save();
        }

        return $this->claim($user, $seedKey, $roles, $designation, isset($attributes['division_id']) ? (int) $attributes['division_id'] : null);
    }

    /**
     * @param  list<string>  $roles
     */
    private function claim(User $user, string $seedKey, array $roles, string $designation, ?int $division = null): User
    {
        $changes = [];
        if ($user->seed_key === null) {
            $changes['seed_key'] = $seedKey;
        }
        if ($user->designation_id === null) {
            $changes['designation_id'] = $this->designations[$designation] ?? null;
        }
        if ($user->division_id === null && ($division ?? null) !== null) {
            $changes['division_id'] = $division;
        }
        if ($changes !== []) {
            $user->forceFill($changes)->save();
        }

        foreach ($roles as $role) {
            if (! $user->hasRole($role)) {
                $user->assignRole($role);
            }
        }

        return $user;
    }

    private function joinQueue(?User $user, string $queueKey): void
    {
        if ($user === null) {
            return;
        }

        WorkflowQueueMember::query()->firstOrCreate(['queue_key' => $queueKey, 'user_id' => $user->id], ['is_active' => true]);
    }
}
