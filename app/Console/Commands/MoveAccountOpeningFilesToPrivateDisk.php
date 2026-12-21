<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\AccountOpeningFiles;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Moves the customer files of new-form account openings that were saved on the public disk (before issue #289) to
 * the private files disk, so they no longer open without a login. The stored paths stay the same. Safe to run again.
 */
class MoveAccountOpeningFilesToPrivateDisk extends Command
{
    /** The tables and columns that hold account opening file paths. @var array<string, array<int, string>> */
    public const COLUMNS = [
        'customer_individuals' => ['photograph_path', 'witness_signature_path'],
        'specimen_signatures' => ['signature_image_path', 'thumb_left_image_path', 'organization_stamp_path'],
        'customer_documents' => ['file_path'],
        'customer_document_versions' => ['file_path'],
    ];

    protected $signature = 'aof:move-files-to-private';

    protected $description = 'Move account opening photographs, signatures and documents from the public disk to the private one';

    public function handle(): int
    {
        $target = AccountOpeningFiles::disk();
        if ($target === AccountOpeningFiles::LEGACY_DISK) {
            $this->warn('AOF_FILES_DISK is the public disk: nothing to move.');

            return self::SUCCESS;
        }

        $from = Storage::disk(AccountOpeningFiles::LEGACY_DISK);
        $to = Storage::disk($target);
        $moved = 0;
        $failed = 0;

        foreach (self::COLUMNS as $table => $columns) {
            // A migration runs this command before the later tables exist.
            if (! Schema::hasTable($table)) {
                continue;
            }

            foreach ($columns as $column) {
                DB::table($table)->whereNotNull($column)->where($column, '!=', '')->orderBy('id')
                    ->select(['id', $column])
                    ->chunk(500, function ($rows) use ($column, $from, $to, &$moved, &$failed): void {
                        foreach ($rows as $row) {
                            $path = (string) $row->{$column};
                            if (str_contains($path, '..') || ! $from->exists($path)) {
                                continue;
                            }

                            $stream = $from->readStream($path);
                            $written = $to->exists($path) || $to->writeStream($path, $stream);
                            if (is_resource($stream)) {
                                fclose($stream);
                            }

                            if ($written && $to->exists($path)) {
                                $from->delete($path);
                                $moved++;
                            } else {
                                $failed++;
                                $this->error("Could not move {$path}.");
                            }
                        }
                    });
            }
        }

        $this->info("Moved {$moved} ".str('file')->plural($moved)." to the \"{$target}\" disk.".($failed ? " {$failed} could not be moved." : ''));

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
