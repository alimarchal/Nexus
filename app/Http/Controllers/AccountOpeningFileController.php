<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\AccountOpeningRequest;
use App\Support\AccountOpeningFiles;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Opens one customer file of a new-form account opening (photograph, witness signature, specimen signature, thumb,
 * stamp, due diligence document) for a logged-in user who may see the form. Anything else is a 404 (issue #289).
 */
class AccountOpeningFileController extends Controller
{
    public function show(Request $request, AccountOpeningRequest $accountOpeningRequest): StreamedResponse
    {
        abort_unless(AccountOpeningRequest::visibleTo($request->user())->whereKey($accountOpeningRequest->id)->exists(), 404);

        $path = (string) $request->query('path', '');
        // Its saved files, or an image held after a step failed validation, shown again until it saves (issue #330).
        abort_unless(in_array($path, AccountOpeningFiles::pathsOf($accountOpeningRequest), true) || AccountOpeningFiles::isHeld($accountOpeningRequest, $path), 404);

        $disk = AccountOpeningFiles::diskHolding($path) ?? abort(404);
        $name = $accountOpeningRequest->documents->flatMap->versions->firstWhere('file_path', $path)?->file_name
            ?? $accountOpeningRequest->documents->firstWhere('file_path', $path)?->file_name
            ?? basename($path);

        return $disk->response($path, $name, ['Cache-Control' => 'private, no-store']);
    }
}
