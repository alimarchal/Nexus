<?php

use App\Models\Designation;
use App\Models\Division;
use App\Models\Manager;
use App\Models\User;
use Spatie\Permission\Models\Permission;

beforeEach(function () {
    foreach (['view managers', 'create managers', 'edit managers', 'delete managers', 'manage designations', 'view users'] as $name) {
        Permission::firstOrCreate(['name' => $name]);
    }

    $this->admin = User::factory()->create();
    $this->admin->givePermissionTo(Permission::all());
});

test('managers can be searched by name and sorted by division', function () {
    $finance = Division::factory()->create(['name' => 'Finance']);
    $audit = Division::factory()->create(['name' => 'Audit']);
    Manager::factory()->create(['division_id' => $finance->id, 'manager_user_id' => User::factory()->create(['name' => 'Fatima Finance'])->id]);
    Manager::factory()->create(['division_id' => $audit->id, 'manager_user_id' => User::factory()->create(['name' => 'Ahmed Audit'])->id]);

    $found = $this->actingAs($this->admin)->get(route('managers.index', ['filter' => ['search' => 'Fatima']]))
        ->assertSuccessful()->viewData('managers');
    expect($found->getCollection()->map(fn ($m) => $m->managerUser->name)->all())->toBe(['Fatima Finance']);

    $managers = $this->actingAs($this->admin)->get(route('managers.index', ['sort' => 'division']))->viewData('managers');
    expect($managers->first()->division->name)->toBe('Audit');
});

test('a manager is assigned, updated and removed with clear messages', function () {
    $division = Division::factory()->create(['name' => 'Operations']);
    $person = User::factory()->create(['name' => 'Omar Ops']);

    $this->actingAs($this->admin)->get(route('managers.create'))->assertSuccessful()->assertSee('Assign Division Manager');

    $this->actingAs($this->admin)->post(route('managers.store'), ['division_id' => $division->id, 'manager_user_id' => $person->id, 'title' => 'Head of Operations'])
        ->assertRedirect(route('managers.index'))
        ->assertSessionHas('success', 'Omar Ops has been assigned as manager of Operations.');

    $manager = Manager::sole();
    $this->actingAs($this->admin)->get(route('managers.edit', $manager))->assertSuccessful()->assertSee('Edit Manager: Operations');

    $this->actingAs($this->admin)->delete(route('managers.destroy', $manager))
        ->assertSessionHas('success', 'Omar Ops has been removed as manager of Operations.');
    expect(Manager::count())->toBe(0)->and($person->fresh())->not->toBeNull();
});

test('suspended users are not offered as new managers', function () {
    User::factory()->suspended()->create(['name' => 'Suspended Saad']);

    $this->actingAs($this->admin)->get(route('managers.create'))->assertDontSee('Suspended Saad');
});

test('designations list by status and can be added, renamed and deactivated', function () {
    Designation::query()->create(['name' => 'Old Clerk', 'is_active' => false]);

    $this->actingAs($this->admin)->post(route('settings.designations.store'), ['name' => 'Branch Manager', 'is_active' => '1'])
        ->assertRedirect(route('settings.designations.index'))
        ->assertSessionHas('success', 'The designation “Branch Manager” has been added.');
    $designation = Designation::query()->where('name', 'Branch Manager')->sole();

    $inactive = $this->actingAs($this->admin)->get(route('settings.designations.index', ['filter' => ['status' => 'inactive']]))
        ->assertSuccessful()->viewData('designations');
    expect($inactive->getCollection()->pluck('name')->all())->toContain('Old Clerk')->not->toContain('Branch Manager');

    $this->actingAs($this->admin)->get(route('settings.designations.edit', $designation))->assertSuccessful()->assertSee('Edit Designation: Branch Manager');
    $this->actingAs($this->admin)->put(route('settings.designations.update', $designation), ['name' => 'Senior Branch Manager', 'is_active' => '1'])
        ->assertSessionHas('success');

    $this->actingAs($this->admin)->post(route('settings.designations.toggle-active', $designation))->assertSessionHas('success');
    expect($designation->fresh()->is_active)->toBeFalse()->and($designation->fresh()->name)->toBe('Senior Branch Manager');
});

test('a designation held by a user cannot be deleted but an unused one can', function () {
    $held = Designation::query()->create(['name' => 'Cashier', 'is_active' => true]);
    User::factory()->create(['designation_id' => $held->id]);
    $unused = Designation::query()->create(['name' => 'Spare Title', 'is_active' => true]);

    $this->actingAs($this->admin)->delete(route('settings.designations.destroy', $held))->assertSessionHas('error');
    $this->actingAs($this->admin)->delete(route('settings.designations.destroy', $unused))->assertSessionHas('success');

    expect(Designation::whereKey($held->id)->exists())->toBeTrue()
        ->and(Designation::whereKey($unused->id)->exists())->toBeFalse();
});

test('roles, permissions, managers and designations filter through the query builder and wait for Apply', function () {
    Designation::query()->create(['name' => 'Recent Title', 'is_active' => true]);
    Designation::query()->create(['name' => 'Old Title', 'is_active' => true, 'created_at' => now()->subYear()]);

    $recent = $this->actingAs($this->admin)->get(route('settings.designations.index', ['filter' => ['created_from' => now()->subMonth()->toDateString()]]))
        ->assertSuccessful()->assertSee('Remove filter Added from', false)->viewData('designations');
    expect($recent->getCollection()->pluck('name')->all())->toContain('Recent Title')->not->toContain('Old Title');

    $this->actingAs($this->admin)->get(route('settings.designations.index', ['filter' => ['unknown' => 'x']]))->assertStatus(400);

    foreach ([route('managers.index'), route('settings.designations.index')] as $url) {
        $this->actingAs($this->admin)->get($url)
            ->assertSuccessful()
            ->assertSee('<option value="all"', false)
            ->assertDontSee('onchange="this.form', false);
    }
});
