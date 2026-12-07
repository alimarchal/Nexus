<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\Storage;

/**
 * Embeds an uploaded picture in a printed page.
 *
 * The print is a standalone page that is often saved as PDF or opened on
 * another machine, so a link to /storage breaks whenever the storage link or
 * APP_URL is not set up. Embedding the bytes as a data URI always renders.
 */
final class PrintImage
{
    /**
     * The data URI of the image stored at $path, or null when there is no such image.
     */
    public static function dataUri(?string $path, ?string $disk = null): ?string
    {
        if (blank($path)) {
            return null;
        }

        // An account opening file: the private files disk, or the public one for a file not moved yet.
        $storage = $disk === null ? AccountOpeningFiles::diskHolding($path) : Storage::disk($disk);

        if ($storage === null || ! $storage->exists($path)) {
            return null;
        }

        $mimeType = (string) $storage->mimeType($path);

        if (! str_starts_with($mimeType, 'image/')) {
            return null;
        }

        return 'data:'.$mimeType.';base64,'.base64_encode((string) $storage->get($path));
    }
}
