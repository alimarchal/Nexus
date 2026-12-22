<?php

declare(strict_types=1);

use App\Support\Workflow\AofStandardRoute;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Issue #343 (revised workflow diagram): the Operations Manager can reassign a case waiting for their confirmation to a
 * Regional Officer they choose, of any region, with a reason. The case goes back to the Regional Officer stage, held by
 * that officer. Added to the published and draft versions of the account opening route that do not have it yet.
 */
return new class extends Migration
{
    public function up(): void
    {
        $versionIds = DB::table('workflow_versions')
            ->whereIn('definition_id', DB::table('workflow_definitions')->where('key', AofStandardRoute::KEY)->select('id'))
            ->whereIn('status', ['published', 'draft'])
            ->pluck('id');

        foreach ($versionIds as $versionId) {
            $stages = DB::table('workflow_stages')->where('version_id', $versionId)->pluck('id', 'key');
            if (! isset($stages['manager_confirm'], $stages['desk_review'])) {
                continue;
            }

            $exists = DB::table('workflow_transitions')->where('from_stage_id', $stages['manager_confirm'])->where('action', 'reassign')->exists();
            if ($exists) {
                continue;
            }

            DB::table('workflow_transitions')->insert([
                'version_id' => $versionId,
                'from_stage_id' => $stages['manager_confirm'],
                'to_stage_id' => $stages['desk_review'],
                'action' => 'reassign',
                'label' => 'Reassign to a Regional Officer',
                'requires_reason' => true,
                'style' => 'secondary',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        $stageIds = DB::table('workflow_stages')
            ->where('key', 'manager_confirm')
            ->whereIn('version_id', DB::table('workflow_versions')->whereIn('definition_id', DB::table('workflow_definitions')->where('key', AofStandardRoute::KEY)->select('id'))->select('id'))
            ->pluck('id');

        DB::table('workflow_transitions')->whereIn('from_stage_id', $stageIds)->where('action', 'reassign')->delete();
    }
};
