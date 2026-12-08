<?php

use App\Http\Controllers\Api\V1\ApplicationController;
use App\Http\Controllers\Api\V1\AuthTokenController;
use App\Http\Controllers\Api\V1\ImportController;
use App\Http\Controllers\Api\V1\JobCaptureController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\ProfileController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {
        Route::get('/me', [MeController::class, 'show'])->name('api.v1.me');
        Route::delete('/auth/token', [AuthTokenController::class, 'destroy'])->name('api.v1.auth.token.destroy');

        Route::get('/profile/autofill', [ProfileController::class, 'autofill'])->name('api.v1.profile.autofill');
        Route::put('/profile', [ProfileController::class, 'update'])->name('api.v1.profile.update');

        Route::post('/jobs/capture', [JobCaptureController::class, 'store'])->name('api.v1.jobs.capture');
        Route::get('/applications/{application}', [ApplicationController::class, 'show'])->name('api.v1.applications.show');

        Route::post('/import/preview', [ImportController::class, 'preview'])->name('api.v1.import.preview');
        Route::post('/import', [ImportController::class, 'store'])->name('api.v1.import.store');
    });
});
