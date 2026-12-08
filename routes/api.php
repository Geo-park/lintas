<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\API\InforArsipVerificationController;

/*
|--------------------------------------------------------------------------
| API Routes — MBKM Fakultas
|--------------------------------------------------------------------------
|
| Rute API terautentikasi untuk integrasi antar-sistem (Service-to-Service).
|
*/

Route::prefix('v1/infor-arsip')->middleware(['throttle:60,1'])->group(function () {
    Route::post('/verify-approval', [InforArsipVerificationController::class, 'verifyApproval']);
    Route::post('/webhook/document-published', [InforArsipVerificationController::class, 'webhookPublished']);
    Route::post('/webhook/document-failed', [InforArsipVerificationController::class, 'webhookFailed']);
});
