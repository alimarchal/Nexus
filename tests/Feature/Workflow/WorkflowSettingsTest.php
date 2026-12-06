<?php

use App\Models\Designation;
use App\Models\RiskCategory;
use App\Models\User;
use App\Models\UserProfileChange;
use App\Models\WorkflowDefinition;
use App\Models\WorkflowStage;
use App\Models\WorkflowVersion;
use App\Services\AccountOpeningWorkflow;
use App\Support\Workflow\AofStandardRoute;
use Database\Seeders\BajkAccountOpeningSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Storage;
use Tests\Support\AofActors;

beforeEach(function (): void {
    coreBankingAnswers();
    Storage::fake('public');
    Storage::fake('local');
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(BajkAccountOpeningSeeder::class);
    AofActors::create($this);
    $this->admin = User::factory()->create(['name' => 'Settings Admin']);
    $this->admin->assignRole('super-admin');
    $this->definition = WorkflowDefinition::query()->where('key', AofStandardRoute::KEY)->sole();
    $this->published = $this->definition->activeVersion;
});

/** A draft of the AOF route, made through the editor. */
function editorDraft(object $test): WorkflowVersion
{
    actAs($test, $test->admin)->post(route('settings.workflows.draft', $test->definition))->assertRedirect();

    return $test->definition->fresh()->draftVersion();
}

test('only manage account opening workflows can open the editor', function (): void {
    actAs($this, $this->manager)->get(route('settings.workflows.index'))->assertForbidden();
    actAs($this, $this->manager)->get(route('settings.workflows.show', $this->published))->assertForbidden();
    actAs($this, $this->manager)->post(route('settings.workflows.draft', $this->definition))->assertForbidden();

    actAs($this, $this->admin)->get(route('settings.workflows.index'))->assertOk()
        ->assertSee($this->definition->name)
        ->assertSee('Version '.$this->published->number);
});

test('editing creates a draft and leaves the published version running', function (): void {
    $draft = editorDraft($this);

    expect($draft->status)->toBe(WorkflowVersion::STATUS_DRAFT)
        ->and($draft->stages()->count())->toBe($this->published->stages()->count())
        ->and($draft->transitions()->count())->toBe($this->published->transitions()->count())
        ->and($this->definition->fresh()->active_version_id)->toBe($this->published->id);

    $request = completeAof($this, $this->maker);
    expect(app(AccountOpeningWorkflow::class)->instance($request)->version_id)->toBe($this->published->id);

    // A published version is read-only: no stage can be added to it.
    actAs($this, $this->admin)->post(route('settings.workflows.stages.store', $this->published), ['key' => 'x', 'name' => 'X', 'kind' => 'work', 'scope' => 'all', 'queue_mode' => 'shared', 'sort' => 1])
        ->assertSessionHas('error');
    actAs($this, $this->admin)->get(route('settings.workflows.show', $draft))->assertOk()->assertSee('data-stage-form', false);
    actAs($this, $this->admin)->get(route('settings.workflows.show', $this->published))->assertOk()->assertDontSee('data-stage-form', false);
});

test('adding a stage and a transition then publishing applies to new cases', function (): void {
    $draft = editorDraft($this);
    $stage = fn (string $key) => $draft->stages()->where('key', $key)->sole();

    actAs($this, $this->admin)->post(route('settings.workflows.stages.store', $draft), [
        'key' => 'audit_review', 'name' => 'Internal audit', 'kind' => 'work', 'actor_permission' => 'manage account opening desk',
        'scope' => 'all', 'queue_mode' => 'shared', 'sort' => 3,
    ])->assertSessionHas('success');
    $audit = $stage('audit_review');

    // Old-form cases go through Internal audit after the branch checker; everything else as before (the catch-all).
    actAs($this, $this->admin)->post(route('settings.workflows.transitions.store', $draft), [
        'from_stage_id' => $stage('branch_check')->id, 'to_stage_id' => $audit->id, 'action' => 'approve', 'label' => 'Approve',
        'priority' => 10, 'requires_observations' => 'none', 'style' => 'primary', 'exclude_actors' => 'maker:submit, maker_correction:resubmit',
        'condition' => json_encode(['all' => [['field' => 'form_edition', 'op' => '=', 'value' => 'old']]]),
    ])->assertSessionHas('success');
    actAs($this, $this->admin)->post(route('settings.workflows.transitions.store', $draft), [
        'from_stage_id' => $audit->id, 'to_stage_id' => $stage('desk_review')->id, 'action' => 'approve', 'label' => 'Audit cleared', 'priority' => 100, 'requires_observations' => 'none', 'style' => 'primary',
    ])->assertSessionHas('success');
    actAs($this, $this->admin)->post(route('settings.workflows.transitions.store', $draft), [
        'from_stage_id' => $audit->id, 'to_stage_id' => $stage('declined')->id, 'action' => 'decline', 'label' => 'Decline', 'requires_reason' => '1', 'priority' => 100, 'requires_observations' => 'none', 'style' => 'danger',
    ])->assertSessionHas('success');

    $saved = $draft->transitions()->where('from_stage_id', $stage('branch_check')->id)->where('to_stage_id', $audit->id)->sole();
    expect($saved->condition)->toBe(['all' => [['field' => 'form_edition', 'op' => '=', 'value' => 'old']]])
        ->and($saved->exclude_actors)->toBe(['maker:submit', 'maker_correction:resubmit']);

    actAs($this, $this->admin)->post(route('settings.workflows.publish', $draft), ['note' => ''])->assertSessionHas('error');
    actAs($this, $this->admin)->post(route('settings.workflows.publish', $draft), ['note' => 'Old forms get an internal audit.'])->assertSessionHas('success');

    expect($this->definition->fresh()->active_version_id)->toBe($draft->id)
        ->and($this->published->fresh()->status)->toBe(WorkflowVersion::STATUS_RETIRED);

    $old = completeOldAof($this, $this->maker);
    app(AccountOpeningWorkflow::class)->submit($old->fresh(), $this->maker);
    $old = AofActors::act($old, $this->checker, 'approve');
    expect(app(AccountOpeningWorkflow::class)->instance($old)->stage->key)->toBe('audit_review');

    $new = AofActors::toDesk($this, completeAof($this, $this->maker));
    expect(app(AccountOpeningWorkflow::class)->instance($new)->stage->key)->toBe('desk_review');
});

test('the editor refuses a condition on a field the workflow does not offer', function (): void {
    $draft = editorDraft($this);
    $branchCheck = $draft->stages()->where('key', 'branch_check')->sole();

    actAs($this, $this->admin)->post(route('settings.workflows.transitions.store', $draft), [
        'from_stage_id' => $branchCheck->id, 'to_stage_id' => $branchCheck->id, 'action' => 'approve', 'label' => 'Bad', 'priority' => 1, 'requires_observations' => 'none', 'style' => 'primary',
        'condition' => json_encode(['all' => [['field' => 'customer.password', 'op' => '=', 'value' => 'x']]]),
    ])->assertSessionHasErrors('condition');
});

test('the chart lists every stage', function (): void {
    $response = actAs($this, $this->admin)->get(route('settings.workflows.show', $this->published))->assertOk()
        ->assertSee('<svg', false)
        ->assertSee('data-workflow-chart', false);

    foreach ($this->published->stages as $stage) {
        $response->assertSee('data-chart-stage="'.$stage->key.'"', false)->assertSee($stage->name);
    }
});

test('a risk category in use cannot be deleted', function (): void {
    $low = RiskCategory::query()->where('code', 'LOW')->sole();
    $request = completeAof($this, $this->maker);
    $request->forceFill(['risk_category_id' => $low->id])->save();

    actAs($this, $this->manager)->get(route('settings.risk-categories.index'))->assertForbidden();
    actAs($this, $this->admin)->get(route('settings.risk-categories.index'))->assertOk()->assertSee('Low');

    actAs($this, $this->admin)->delete(route('settings.risk-categories.destroy', $low))->assertSessionHas('error');
    expect($low->fresh())->not->toBeNull();

    actAs($this, $this->admin)->put(route('settings.risk-categories.update', $low), ['code' => 'LOW', 'name' => 'Low', 'level' => 1, 'is_active' => '0'])->assertSessionHas('success');
    expect($low->fresh()->is_active)->toBeFalse();

    actAs($this, $this->admin)->post(route('settings.risk-categories.store'), ['code' => 'pep', 'name' => 'PEP (SBP)', 'level' => 4, 'requires_compliance' => '1', 'is_active' => '1', 'note' => 'SBP AML circular'])->assertSessionHas('success');
    $pep = RiskCategory::query()->where('code', 'PEP')->sole();
    expect($pep->requires_compliance)->toBeTrue();
    actAs($this, $this->admin)->delete(route('settings.risk-categories.destroy', $pep))->assertSessionHas('success');
    expect(RiskCategory::query()->whereKey($pep->id)->exists())->toBeFalse();
});

test('designation saved on user and logged', function (): void {
    actAs($this, $this->admin)->post(route('settings.designations.store'), ['name' => 'Officer Grade I', 'is_active' => '1'])->assertSessionHas('success');
    $designation = Designation::query()->where('name', 'Officer Grade I')->sole();

    actAs($this, $this->admin)->put(route('users.update', $this->officer), [
        'name' => $this->officer->name, 'email' => $this->officer->email, 'designation_id' => $designation->id,
        'is_super_admin' => 'No', 'is_active' => 'Yes', 'roles' => $this->officer->roles->pluck('id')->map(fn ($id) => (string) $id)->all(),
    ])->assertSessionHasNoErrors();

    expect($this->officer->fresh()->designation_id)->toBe($designation->id)
        ->and(UserProfileChange::query()->where('user_id', $this->officer->id)->where('field', 'designation_id')->value('new_value'))->toBe((string) $designation->id);

    actAs($this, $this->admin)->get(route('users.show', $this->officer))->assertOk()
        ->assertSee('Profile change log')
        ->assertSee('data-profile-change="designation_id"', false)
        ->assertSee('Officer Grade I');

    // A designation in use is deactivated, not deleted.
    actAs($this, $this->admin)->delete(route('settings.designations.destroy', $designation))->assertSessionHas('error');
    expect($designation->fresh())->not->toBeNull();
    actAs($this, $this->manager)->get(route('settings.designations.index'))->assertForbidden();
});

test('a stage key is unique in its version and the draft can be deleted', function (): void {
    $draft = editorDraft($this);

    actAs($this, $this->admin)->post(route('settings.workflows.stages.store', $draft), ['key' => 'desk_review', 'name' => 'Again', 'kind' => 'work', 'scope' => 'all', 'queue_mode' => 'shared', 'sort' => 1])
        ->assertSessionHasErrors('key');

    actAs($this, $this->admin)->delete(route('settings.workflows.draft.destroy', $draft))->assertRedirect(route('settings.workflows.index'));
    expect(WorkflowVersion::query()->whereKey($draft->id)->exists())->toBeFalse()
        ->and(WorkflowStage::query()->where('version_id', $draft->id)->exists())->toBeFalse();
});
