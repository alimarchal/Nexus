<?php

declare(strict_types=1);

use App\Support\Workflow\AofStandardRoute;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Issue #334 (revised workflow diagram): Compliance's "Clear" goes on to the Operations Manager and its observations go
 * to the Regional Officer, whoever sent the case. Until now both went back to the sender. "Send to Compliance" from
 * the Regional Officer also needs the risk category, which the Operations Manager cannot set.
 *
 * The published and draft versions of the account opening route are changed in place, so running cases follow the new
 * route at their next step. A version whose Compliance answers an admin changed in Settings > Workflows is left alone.
 */
return new class extends Migration
{
    /** Compliance action => the stage it now always goes to. */
    private const TARGETS = ['clear' => 'manager_confirm', 'observe' => 'desk_review'];

    public function up(): void
    {
        $versionIds = DB::table('workflow_versions')
            ->whereIn('definition_id', DB::table('workflow_definitions')->where('key', AofStandardRoute::KEY)->select('id'))
            ->whereIn('status', ['published', 'draft'])
            ->pluck('id');

        foreach ($versionIds as $versionId) {
            $stages = DB::table('workflow_stages')->where('version_id', $versionId)->pluck('id', 'key');
            if (! isset($stages['compliance_review'], $stages['manager_confirm'], $stages['desk_review'])) {
                continue;
            }

            foreach (self::TARGETS as $action => $target) {
                $this->routeAlways($stages, $action, $target);
            }

            $this->requireRiskCategory((int) $stages['desk_review']);
        }
    }

    public function down(): void
    {
        // The earlier route (answers back to the sender) can be rebuilt in Settings > Workflows if it is ever needed.
    }

    /**
     * The standard shape is two rows: "from the Operations Manager" to manager_confirm, and a catch-all to desk_review.
     * The row that already goes to the target stays, as the catch-all; the other is removed.
     *
     * @param  Collection<string, int>  $stages
     */
    private function routeAlways(Collection $stages, string $action, string $target): void
    {
        $rows = DB::table('workflow_transitions')->where('from_stage_id', $stages['compliance_review'])->where('action', $action)->get();
        $toManager = $rows->first(fn ($row) => (int) $row->to_stage_id === (int) $stages['manager_confirm'] && $this->isFromManagerCondition($row->condition));
        $toDesk = $rows->first(fn ($row) => (int) $row->to_stage_id === (int) $stages['desk_review'] && $row->condition === null);

        if ($rows->count() !== 2 || $toManager === null || $toDesk === null) {
            return;
        }

        [$keep, $drop] = $target === 'manager_confirm' ? [$toManager, $toDesk] : [$toDesk, $toManager];

        DB::table('workflow_transitions')->where('id', $keep->id)->update(['condition' => null, 'priority' => 100, 'updated_at' => now()]);
        DB::table('workflow_transitions')->where('id', $drop->id)->delete();
    }

    private function isFromManagerCondition(?string $condition): bool
    {
        $rules = json_decode((string) $condition, true)['all'] ?? null;

        return is_array($rules) && count($rules) === 1
            && ($rules[0]['field'] ?? null) === 'previous_stage' && ($rules[0]['value'] ?? null) === 'manager_confirm';
    }

    private function requireRiskCategory(int $deskStageId): void
    {
        $sendToCompliance = DB::table('workflow_transitions')->where('from_stage_id', $deskStageId)->where('action', 'send_to_compliance')->get();

        foreach ($sendToCompliance as $row) {
            $fields = json_decode((string) $row->requires_fields, true) ?: [];
            if (! in_array('risk_category.code', $fields, true)) {
                DB::table('workflow_transitions')->where('id', $row->id)->update(['requires_fields' => json_encode([...$fields, 'risk_category.code']), 'updated_at' => now()]);
            }
        }
    }
};
