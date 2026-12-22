<?php

declare(strict_types=1);

namespace App\Support\Workflow;

use App\Models\AccountOpeningRequest;
use App\Models\User;
use App\Models\WorkflowDefinition;
use App\Models\WorkflowTransition;
use App\Models\WorkflowVersion;
use Illuminate\Support\Facades\DB;

/**
 * The "AOF standard" route, version 1 (spec section 5): inputter -> branch checker -> Regional Officer desk
 * (with Compliance when the desk sends it) -> Operations Manager -> core banking. Observations travel down to the branch and
 * back up. Same route for the new and the old form; only the core banking system at the end differs.
 */
final class AofStandardRoute
{
    public const KEY = 'account_opening';

    public const COMPLIANCE_QUEUE = 'desk:compliance';

    /** Stage key => attributes. */
    public static function stages(): array
    {
        return [
            'maker' => ['name' => 'Inputter', 'kind' => 'start', 'actor_permission' => 'make account openings', 'scope' => 'own_branch', 'queue_mode' => 'creator', 'form_editable' => true,
                'description' => 'The inputter fills in the form and submits it. The form locks on submit.'],
            'branch_check' => ['name' => 'Branch checker', 'actor_permission' => 'check account openings', 'scope' => 'own_branch', 'queue_mode' => 'shared',
                'description' => 'The branch manager, operations officer or credit officer approves, returns or declines.'],
            'desk_review' => ['name' => 'Regional Officer', 'actor_permission' => 'work account opening desk', 'scope' => 'region_desk', 'queue_mode' => 'shared_pick',
                'description' => 'The Operations Division desk for the branch\'s region picks the case, sets the risk category and reviews it.'],
            'compliance_review' => ['name' => 'Compliance', 'actor_permission' => 'review account opening compliance', 'scope' => 'queue:'.self::COMPLIANCE_QUEUE, 'queue_mode' => 'shared_pick',
                'description' => 'Compliance reviews a case the desk sent and answers back: clear, observations or a decline recommendation.'],
            'manager_confirm' => ['name' => 'Operations Manager', 'actor_permission' => 'manage account opening desk', 'scope' => 'all', 'queue_mode' => 'shared',
                'description' => 'The Operations Manager confirms and pushes the case to core banking, or sends it back with observations.'],
            'branch_observation' => ['name' => 'Branch answers observations', 'actor_permission' => 'check account openings', 'scope' => 'own_branch', 'queue_mode' => 'shared',
                'description' => 'The branch checker answers each observation, or sends the form to the inputter for a data change.'],
            'maker_correction' => ['name' => 'Inputter correction', 'actor_permission' => 'make account openings', 'scope' => 'own_branch', 'queue_mode' => 'shared', 'form_editable' => true,
                'description' => 'The inputter changes the data the observations ask for and resubmits to the branch checker.'],
            'core_banking' => ['name' => 'Core banking', 'kind' => 'system', 'scope' => 'system', 'queue_mode' => 'shared',
                'description' => 'The case is sent to the core banking system of its form edition. A failed hand-off waits for a retry.'],
            'completed' => ['name' => 'Completed', 'kind' => 'terminal', 'terminal_outcome' => 'completed', 'scope' => 'system', 'queue_mode' => 'shared',
                'description' => 'Core banking accepted the account.'],
            'declined' => ['name' => 'Declined', 'kind' => 'terminal', 'terminal_outcome' => 'declined', 'scope' => 'system', 'queue_mode' => 'shared',
                'description' => 'The case was declined and is closed.'],
        ];
    }

    /**
     * [from, action, to, attributes].
     *
     * @return array<int, array{0: string, 1: string, 2: string, 3?: array<string, mixed>}>
     */
    public static function transitions(): array
    {
        // Whole stages, not only the submit click: whoever filled in or changed the form (step_saved) is a maker too.
        $branchMakers = ['maker', 'maker_correction'];
        $deskApprover = ['desk_review:approve'];
        $fromManager = ['all' => [['field' => 'previous_stage', 'op' => '=', 'value' => 'manager_confirm']]];

        // A decline recommendation goes back to whoever sent the case to Compliance.
        $toSender = fn (string $action, array $attributes): array => [
            ['compliance_review', $action, 'manager_confirm', ['priority' => 10, 'condition' => $fromManager, ...$attributes]],
            ['compliance_review', $action, 'desk_review', ['priority' => 100, ...$attributes]],
        ];

        return [
            ['maker', 'submit', 'branch_check', ['label' => 'Submit to branch checker']],

            ['branch_check', 'approve', 'desk_review', ['label' => 'Approve and send to Regional Officer', 'exclude_actors' => $branchMakers]],
            ['branch_check', 'return', 'maker', ['label' => 'Return to inputter', 'requires_reason' => true, 'style' => 'secondary', 'exclude_actors' => $branchMakers]],
            ['branch_check', 'decline', 'declined', ['label' => 'Decline', 'requires_reason' => true, 'style' => 'danger', 'exclude_actors' => $branchMakers]],

            ['desk_review', 'approve', 'manager_confirm', ['label' => 'Approve and send to Operations Manager', 'requires_fields' => ['risk_category.code'], 'requires_observations' => 'all_closed']],
            ['desk_review', 'observe', 'branch_observation', ['label' => 'Send observations to branch', 'requires_observations' => 'has_open', 'style' => 'secondary']],
            // The risk category comes first: a cleared case goes to the Operations Manager, who cannot set it (#334).
            ['desk_review', 'send_to_compliance', 'compliance_review', ['label' => 'Send to Compliance', 'requires_reason' => true, 'requires_fields' => ['risk_category.code'], 'style' => 'secondary']],

            // Issue #334 (revised diagram): "Clear" goes on to the Operations Manager and observations go to the Regional
            // Officer, whoever sent the case to Compliance.
            ['compliance_review', 'clear', 'manager_confirm', ['label' => 'Clear (Compliance reviewed)', 'requires_reason' => true]],
            ['compliance_review', 'observe', 'desk_review', ['label' => 'Send observations back', 'requires_observations' => 'has_open', 'style' => 'secondary']],
            ...$toSender('recommend_decline', ['label' => 'Recommend decline', 'requires_reason' => true, 'style' => 'danger']),

            ['manager_confirm', 'push_core_banking', 'core_banking', ['label' => 'Confirm and push to core banking', 'requires_fields' => ['risk_category.code'], 'requires_observations' => 'all_closed', 'exclude_actors' => $deskApprover]],
            ['manager_confirm', 'observe', 'desk_review', ['label' => 'Send observations to the Regional Officer', 'requires_observations' => 'has_open', 'style' => 'secondary', 'exclude_actors' => $deskApprover]],
            ['manager_confirm', 'send_to_compliance', 'compliance_review', ['label' => 'Send to Compliance', 'requires_reason' => true, 'style' => 'secondary', 'exclude_actors' => $deskApprover]],
            ['manager_confirm', 'decline', 'declined', ['label' => 'Decline', 'requires_reason' => true, 'style' => 'danger', 'exclude_actors' => $deskApprover]],
            // Issue #343: to a Regional Officer the Operations Manager chooses (any region), with the Reassign form.
            ['manager_confirm', 'reassign', 'desk_review', ['label' => 'Reassign to a Regional Officer', 'requires_reason' => true, 'style' => 'secondary']],

            ['branch_observation', 'answer_up', 'desk_review', ['label' => 'Send answers to the Regional Officer', 'requires_observations' => 'none_open', 'exclude_actors' => $branchMakers]],
            ['branch_observation', 'send_to_maker', 'maker_correction', ['label' => 'Send to inputter for a data change', 'requires_reason' => true, 'style' => 'secondary', 'exclude_actors' => $branchMakers]],

            ['maker_correction', 'resubmit', 'branch_observation', ['label' => 'Resubmit to branch checker', 'requires_reason' => true]],

            ['core_banking', 'system_accepted', 'completed', ['label' => 'Accepted by core banking']],
            ['core_banking', 'retry_push', 'core_banking', ['label' => 'Retry core banking', 'style' => 'secondary']],
            // A hand-off core banking refused for good (e.g. the customer already has an account) can be closed; the subject
            // adapter offers it only after a failed hand-off (AccountOpeningSubject::allowsAtSystemStage).
            ['core_banking', 'decline', 'declined', ['label' => 'Decline', 'requires_reason' => true, 'style' => 'danger']],
        ];
    }

    /** Creates the definition and its published version 1, unless the definition already exists. */
    public static function install(?User $by = null): WorkflowVersion
    {
        $existing = WorkflowDefinition::query()->where('key', self::KEY)->first();
        if ($existing?->activeVersion !== null) {
            return $existing->activeVersion;
        }

        return DB::transaction(function () use ($by): WorkflowVersion {
            $definition = WorkflowDefinition::query()->firstOrCreate(
                ['key' => self::KEY],
                ['subject_type' => (new AccountOpeningRequest)->getMorphClass(), 'name' => 'Account opening (AOF standard)'],
            );
            $version = $definition->versions()->create([
                'number' => (int) $definition->versions()->max('number') + 1,
                'status' => WorkflowVersion::STATUS_PUBLISHED,
                'change_note' => 'AOF standard route, version 1.',
                'created_by' => $by?->id,
                'published_by' => $by?->id,
                'published_at' => now(),
            ]);
            self::build($version);
            $definition->update(['active_version_id' => $version->id]);

            return $version;
        });
    }

    /** Writes the standard stages and transitions into an empty version. */
    public static function build(WorkflowVersion $version): void
    {
        $ids = [];
        $sort = 0;
        foreach (self::stages() as $key => $attributes) {
            $ids[$key] = $version->stages()->create(['key' => $key, 'sort' => ++$sort, 'kind' => 'work', ...$attributes])->id;
        }

        foreach (self::transitions() as [$from, $action, $to, $attributes]) {
            WorkflowTransition::query()->create([
                'version_id' => $version->id,
                'from_stage_id' => $ids[$from],
                'to_stage_id' => $ids[$to],
                'action' => $action,
                'label' => WorkflowTransition::ACTIONS[$action],
                ...$attributes,
            ]);
        }
    }
}
