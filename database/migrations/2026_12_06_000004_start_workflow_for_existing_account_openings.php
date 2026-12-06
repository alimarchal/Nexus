<?php

declare(strict_types=1);

use App\Support\Workflow\AofExistingCases;
use Illuminate\Database\Migrations\Migration;

/**
 * Every account opening from before the workflow engine gets a case on the published route: acknowledged by core
 * banking -> "completed", everything else -> back to its maker as a draft. Requests that already have a case are left alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        AofExistingCases::start();
    }

    public function down(): void
    {
        // The cases stay: removing them would leave the requests with no route at all.
    }
};
