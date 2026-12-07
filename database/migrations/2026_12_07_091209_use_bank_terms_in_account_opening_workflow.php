<?php

declare(strict_types=1);

use App\Support\Workflow\AofStandardRoute;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Issue #288: the account opening route uses the bank's names for its people: Inputter, Branch checker, Regional
 * Officer, Operations Manager, Compliance. Stage names and button labels of every version are renamed where they
 * still carry the old default; a name an admin changed in Settings > Workflows is kept.
 */
return new class extends Migration
{
    /** @var array<string, string> */
    private const STAGES = [
        'Branch maker' => 'Inputter',
        'Operations desk' => 'Regional Officer',
        'Desk manager' => 'Operations Manager',
        'Maker correction' => 'Inputter correction',
    ];

    /** @var array<string, string> */
    private const LABELS = [
        'Approve and send to Operations desk' => 'Approve and send to Regional Officer',
        'Return to maker' => 'Return to inputter',
        'Approve and send to desk manager' => 'Approve and send to Operations Manager',
        'Send observations to the desk' => 'Send observations to the Regional Officer',
        'Send answers to the desk' => 'Send answers to the Regional Officer',
        'Send to maker for a data change' => 'Send to inputter for a data change',
    ];

    public function up(): void
    {
        $this->rename(self::STAGES, self::LABELS);
    }

    public function down(): void
    {
        $this->rename(array_flip(self::STAGES), array_flip(self::LABELS));
    }

    /**
     * @param  array<string, string>  $stages
     * @param  array<string, string>  $labels
     */
    private function rename(array $stages, array $labels): void
    {
        $versionIds = DB::table('workflow_versions')
            ->whereIn('definition_id', DB::table('workflow_definitions')->where('key', AofStandardRoute::KEY)->select('id'))
            ->pluck('id');
        if ($versionIds->isEmpty()) {
            return;
        }

        foreach ($stages as $from => $to) {
            DB::table('workflow_stages')->whereIn('version_id', $versionIds)->where('name', $from)->update(['name' => $to]);
        }

        $stageIds = DB::table('workflow_stages')->whereIn('version_id', $versionIds)->pluck('id');
        foreach ($labels as $from => $to) {
            DB::table('workflow_transitions')->whereIn('from_stage_id', $stageIds)->where('label', $from)->update(['label' => $to]);
        }
    }
};
