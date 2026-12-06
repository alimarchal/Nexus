<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\WorkflowDefinition;
use App\Models\WorkflowStage;
use App\Models\WorkflowTransition;
use App\Models\WorkflowVersion;
use Spatie\Permission\Models\Permission;
use Tests\Support\Workflow\BranchSubjectAdapter;

/**
 * A small published workflow on Branch subjects (BranchSubjectAdapter) for engine tests:
 *
 *   maker --submit--> check --approve--> desk --approve [risk=high]--> senior --approve--> done
 *                       |  \--return--> maker   \--approve (catch-all)--> done
 *                       \--decline--> declined   \--push--> cbs (system) --system_accepted--> done
 */
final class WorkflowFixtures
{
    public static function linear(): WorkflowVersion
    {
        config(['workflow.subjects.branch_test' => BranchSubjectAdapter::class]);
        BranchSubjectAdapter::$values = [];
        BranchSubjectAdapter::$entered = [];
        BranchSubjectAdapter::$systemAction = null;
        foreach (['make account openings', 'check account openings', 'work account opening desk', 'manage account opening desk'] as $permission) {
            Permission::findOrCreate($permission);
        }

        $definition = WorkflowDefinition::query()->create(['key' => 'branch_test', 'subject_type' => 'branch', 'name' => 'Branch test']);
        $version = $definition->versions()->create(['number' => 1, 'status' => WorkflowVersion::STATUS_PUBLISHED, 'published_at' => now()]);
        $definition->update(['active_version_id' => $version->id]);

        $stages = [];
        $stage = function (string $key, array $attributes) use ($version, &$stages): WorkflowStage {
            return $stages[$key] = $version->stages()->create(['key' => $key, 'name' => ucfirst($key), 'sort' => count($stages), ...$attributes]);
        };
        $stage('maker', ['kind' => 'start', 'actor_permission' => 'make account openings', 'scope' => 'own_branch', 'queue_mode' => 'creator', 'form_editable' => true]);
        $stage('check', ['actor_permission' => 'check account openings', 'scope' => 'own_branch']);
        $stage('desk', ['actor_permission' => 'work account opening desk', 'scope' => 'region_desk', 'queue_mode' => 'shared_pick']);
        $stage('senior', ['actor_permission' => 'manage account opening desk', 'scope' => 'all']);
        $stage('cbs', ['kind' => 'system', 'scope' => 'system']);
        $stage('done', ['kind' => 'terminal', 'terminal_outcome' => 'completed', 'scope' => 'system']);
        $stage('declined', ['kind' => 'terminal', 'terminal_outcome' => 'declined', 'scope' => 'system']);

        $move = function (string $from, string $action, string $to, array $attributes = []) use ($version, &$stages): WorkflowTransition {
            return WorkflowTransition::query()->create([
                'version_id' => $version->id, 'from_stage_id' => $stages[$from]->id, 'to_stage_id' => $stages[$to]->id,
                'action' => $action, 'label' => WorkflowTransition::ACTIONS[$action], ...$attributes,
            ]);
        };
        $move('maker', 'submit', 'check');
        $move('check', 'approve', 'desk', ['exclude_actors' => ['maker:submit']]);
        $move('check', 'return', 'maker', ['requires_reason' => true, 'style' => 'secondary']);
        $move('check', 'decline', 'declined', ['requires_reason' => true, 'style' => 'danger']);
        $move('desk', 'approve', 'senior', ['priority' => 10, 'condition' => ['all' => [['field' => 'risk', 'op' => '=', 'value' => 'high']]], 'requires_fields' => ['risk']]);
        $move('desk', 'approve', 'done', ['priority' => 100, 'requires_fields' => ['risk'], 'requires_observations' => 'all_closed']);
        $move('desk', 'push_core_banking', 'cbs');
        $move('senior', 'approve', 'done', ['exclude_actors' => ['desk:approve']]);
        $move('cbs', 'system_accepted', 'done');

        return $version->fresh();
    }
}
