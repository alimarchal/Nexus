<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;

/**
 * Issue #289: moves the photographs, signatures and documents of new-form account openings from the public disk to
 * the private one (AOF_FILES_DISK), so they no longer open without a login. A file that cannot be moved is reported
 * and still served from the public disk; run `php artisan aof:move-files-to-private` again to retry.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Artisan::call('aof:move-files-to-private') !== 0) {
            Log::warning('Some account opening files could not be moved to the private disk.', ['output' => Artisan::output()]);
        }
    }

    public function down(): void
    {
        // The files stay on the private disk: they open through the protected route either way.
    }
};
