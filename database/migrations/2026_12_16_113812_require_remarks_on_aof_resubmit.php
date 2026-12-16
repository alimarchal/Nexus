<?php

declare(strict_types=1);

use App\Support\Workflow\AofStandardRoute;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Issue #329: the inputter writes remarks (what they corrected) when sending a returned form again. The "resubmit" step
 * of every account opening version now requires a reason; that one setting (Settings > Workflows) also covers a form
 * the branch checker returned, which goes back up through "submit".
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->requireReason(true);
    }

    public function down(): void
    {
        $this->requireReason(false);
    }

    private function requireReason(bool $required): void
    {
        $stageIds = DB::table('workflow_stages')->whereIn('version_id', DB::table('workflow_versions')
            ->whereIn('definition_id', DB::table('workflow_definitions')->where('key', AofStandardRoute::KEY)->select('id'))
            ->select('id'))
            ->select('id');

        DB::table('workflow_transitions')->whereIn('from_stage_id', $stageIds)->where('action', 'resubmit')->update(['requires_reason' => $required]);
    }
};
