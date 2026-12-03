<?php

use App\Http\Controllers\Api\V1\CoreBankingAccountOpeningController;
use App\Http\Controllers\Api\V1\CoreBankingSandboxController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

/*
| Core banking integration for approved account openings (see config/core_banking.php).
*/
Route::prefix('v1/core-banking')->name('api.core-banking.')->group(function () {
    Route::middleware(['auth:sanctum', 'permission:push account openings to core banking', 'throttle:120,1'])
        ->prefix('account-openings')->name('account-openings.')->group(function () {
            Route::get('/', [CoreBankingAccountOpeningController::class, 'index'])->name('index');
            Route::get('/{accountOpeningRequest}', [CoreBankingAccountOpeningController::class, 'show'])->name('show');
            Route::get('/{accountOpeningRequest}/attachments/{attachment}', [CoreBankingAccountOpeningController::class, 'attachment'])->name('attachments.show');
            Route::post('/{accountOpeningRequest}/acknowledge', [CoreBankingAccountOpeningController::class, 'acknowledge'])->name('acknowledge');
        });

    Route::post('/sandbox/account-openings', CoreBankingSandboxController::class)->middleware('throttle:60,1')->name('sandbox.receive');
});
