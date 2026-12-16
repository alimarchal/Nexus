<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The SBP turnaround due date of an account opening request (#325): set when the branch submits it. Requests already
 * submitted get theirs here, counted in working days (Monday to Friday) from their submission: 5 for the Government /
 * company / NGO form, 2 for every other. The holiday list starts empty, so no holiday is skipped for them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('account_opening_requests', function (Blueprint $table) {
            $table->date('due_on')->nullable()->after('submitted_at')->index();
        });

        DB::table('account_opening_requests')
            ->whereNotNull('submitted_at')
            ->select(['id', 'submitted_at', 'aof_form_type'])
            ->orderBy('id')
            ->each(function (object $request): void {
                $day = Carbon::parse($request->submitted_at)->startOfDay();
                $left = $request->aof_form_type === 'entity' ? 5 : 2;

                while ($left > 0) {
                    $day->addDay();
                    if (! $day->isWeekend()) {
                        $left--;
                    }
                }

                DB::table('account_opening_requests')->where('id', $request->id)->update(['due_on' => $day->toDateString()]);
            });
    }

    public function down(): void
    {
        Schema::table('account_opening_requests', function (Blueprint $table) {
            $table->dropIndex(['due_on']);
            $table->dropColumn('due_on');
        });
    }
};
