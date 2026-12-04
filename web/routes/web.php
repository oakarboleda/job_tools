<?php

use App\Http\Controllers\ApplicationTrackerController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\BoardDirectoryController;
use App\Http\Controllers\FilterSettingsController;
use App\Http\Controllers\JobFeedController;
use App\Http\Controllers\ScrapeMonitorController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->name('login.store');
    Route::get('/register', [RegisteredUserController::class, 'create'])->name('register');
    Route::post('/register', [RegisteredUserController::class, 'store'])->name('register.store');
});

Route::middleware('auth')->group(function () {
    Route::redirect('/', '/jobs');

    Route::get('/jobs', [JobFeedController::class, 'index'])->name('jobs.index');
    Route::post('/jobs/{job}/status', [JobFeedController::class, 'setStatus'])->name('jobs.status');

    Route::get('/tracker', [ApplicationTrackerController::class, 'index'])->name('tracker.index');
    Route::patch('/tracker/{application}/status', [ApplicationTrackerController::class, 'updateStatus'])->name('tracker.status');
    Route::patch('/tracker/{application}/notes', [ApplicationTrackerController::class, 'updateNotes'])->name('tracker.notes');
    Route::delete('/tracker/{application}', [ApplicationTrackerController::class, 'destroy'])->name('tracker.destroy');

    Route::get('/boards', [BoardDirectoryController::class, 'index'])->name('boards.index');
    Route::patch('/boards/{board}/toggle', [BoardDirectoryController::class, 'toggle'])->name('boards.toggle');
    Route::post('/boards/{board}/check', [BoardDirectoryController::class, 'checkBoard'])->name('boards.check');
    Route::post('/boards/providers/{ats}/check', [BoardDirectoryController::class, 'checkProvider'])->name('boards.provider-check');

    Route::get('/runs', [ScrapeMonitorController::class, 'index'])->name('runs.index');
    Route::post('/runs/ats-check', [ScrapeMonitorController::class, 'atsCheck'])->name('runs.ats-check');
    Route::post('/runs/ats-discovery', [ScrapeMonitorController::class, 'atsDiscovery'])->name('runs.ats-discovery');
    Route::post('/runs/source', [ScrapeMonitorController::class, 'source'])->name('runs.source');

    Route::get('/settings', [FilterSettingsController::class, 'edit'])->name('settings.index');
    Route::put('/settings', [FilterSettingsController::class, 'update'])->name('settings.update');

    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
});
