<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\AccountOpeningRequest;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Where the customer files of a new-form account opening are kept (photograph, witness signature, specimen signature,
 * thumb impression, stamp, due diligence documents) and how they are reached.
 *
 * They go to a private disk (AOF_FILES_DISK, "local" by default) and open only through
 * account-openings.files.show, which needs a login and a form the user may see (issue #289). Files uploaded
 * before the change may still sit on the public disk until `php artisan aof:move-files-to-private` moves them;
 * reading falls back to it meanwhile.
 */
final class AccountOpeningFiles
{
    /** The disk files uploaded before issue #289 were saved on. */
    public const LEGACY_DISK = 'public';

    public static function disk(): string
    {
        return (string) config('account_opening.files_disk', 'local');
    }

    public static function store(UploadedFile $file, string $folder): string
    {
        return (string) $file->store($folder, self::disk());
    }

    /** The disk that holds the file now (the private disk, or the public one for a file not moved yet), or null. */
    public static function diskHolding(?string $path): ?Filesystem
    {
        if (blank($path) || str_contains((string) $path, '..')) {
            return null;
        }

        foreach (array_unique([self::disk(), self::LEGACY_DISK]) as $disk) {
            $storage = Storage::disk($disk);
            if (rescue(fn () => $storage->exists((string) $path), false, false)) {
                return $storage;
            }
        }

        return null;
    }

    /** The file's contents, or null when it is missing. */
    public static function get(?string $path): ?string
    {
        $contents = self::diskHolding($path)?->get((string) $path);

        return $contents === null ? null : (string) $contents;
    }

    /**
     * Where images chosen on a step that then failed validation are held until the step saves (issue #330), so the
     * inputter need not choose them again. One folder per request; it is cleared when the step saves.
     */
    public static function heldFolder(AccountOpeningRequest $request): string
    {
        return "account-openings/held/{$request->getKey()}";
    }

    /** Hold an image chosen on a step that failed validation; returns its path. */
    public static function hold(AccountOpeningRequest $request, UploadedFile $file): string
    {
        return (string) $file->store(self::heldFolder($request), self::disk());
    }

    /** Whether the path is an image held for this request that is still there. */
    public static function isHeld(AccountOpeningRequest $request, ?string $path): bool
    {
        return filled($path) && ! str_contains((string) $path, '..')
            && str_starts_with((string) $path, self::heldFolder($request).'/')
            && rescue(fn () => Storage::disk(self::disk())->exists((string) $path), false, false);
    }

    /** Moves a held image into the folder it belongs in once the step saves; null when it is not held for this request. */
    public static function claimHeld(AccountOpeningRequest $request, ?string $path, string $folder): ?string
    {
        if (! self::isHeld($request, $path)) {
            return null;
        }

        $target = $folder.'/'.basename((string) $path);
        Storage::disk(self::disk())->move((string) $path, $target);

        return $target;
    }

    /** Removes the images still held for this request (chosen, then replaced or left out). */
    public static function clearHeld(AccountOpeningRequest $request): void
    {
        Storage::disk(self::disk())->deleteDirectory(self::heldFolder($request));
    }

    /** The link that opens one of the form's files, behind login. */
    public static function url(AccountOpeningRequest $request, string $path): string
    {
        return route('account-openings.files.show', [$request, 'path' => $path]);
    }

    /**
     * Every file path that belongs to the form: its customers' photographs and witness signatures, the specimen
     * signatures, thumbs and stamps of its account's holders, and its documents.
     *
     * @return array<int, string>
     */
    public static function pathsOf(AccountOpeningRequest $request): array
    {
        $request->loadMissing(['customer.individual', 'account.holders.customer.individual', 'account.holders.specimenSignatures', 'documents.versions']);

        $individuals = collect([$request->customer?->individual])
            ->merge($request->account?->holders->map(fn ($holder) => $holder->customer?->individual) ?? []);

        return collect()
            ->merge($individuals->filter()->flatMap(fn ($individual) => [$individual->photograph_path, $individual->witness_signature_path]))
            ->merge($request->account?->holders->flatMap(fn ($holder) => $holder->specimenSignatures->flatMap(fn ($specimen) => [
                $specimen->signature_image_path, $specimen->thumb_left_image_path, $specimen->organization_stamp_path,
            ])) ?? [])
            ->merge($request->documents->pluck('file_path'))
            ->merge($request->documents->flatMap->versions->pluck('file_path'))
            ->filter(fn ($path) => filled($path))
            ->map(fn ($path): string => (string) $path)
            ->unique()
            ->values()
            ->all();
    }
}
