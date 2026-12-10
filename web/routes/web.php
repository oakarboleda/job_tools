<?php

use App\Http\Controllers\ApplicationTrackerController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\BoardDirectoryController;
use App\Http\Controllers\CoverLetterController;
use App\Http\Controllers\ExtensionConnectController;
use App\Http\Controllers\FilterSettingsController;
use App\Http\Controllers\GoogleOAuthController;
use App\Http\Controllers\JobFeedController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ResumePrepController;
use App\Http\Controllers\ResumeSettingsController;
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
    Route::post('/jobs/{job}/resume', [JobFeedController::class, 'prepareResume'])->name('jobs.resume');
    Route::post('/jobs/{job}/status', [JobFeedController::class, 'setStatus'])->name('jobs.status');

    Route::redirect('/scraper-filters', '/settings');

    Route::get('/tracker', [ApplicationTrackerController::class, 'index'])->name('tracker.index');
    Route::post('/tracker/rows', [ApplicationTrackerController::class, 'storeRow'])->name('tracker.rows.store');
    Route::post('/tracker/columns', [ApplicationTrackerController::class, 'storeColumn'])->name('tracker.columns.store');
    Route::patch('/tracker/columns/{column}', [ApplicationTrackerController::class, 'updateColumn'])->name('tracker.columns.update');
    Route::delete('/tracker/columns/{column}', [ApplicationTrackerController::class, 'destroyColumn'])->name('tracker.columns.destroy');
    Route::patch('/tracker/{application}/job', [ApplicationTrackerController::class, 'updateJob'])->name('tracker.job');
    Route::patch('/tracker/{application}/status', [ApplicationTrackerController::class, 'updateStatus'])->name('tracker.status');
    Route::patch('/tracker/{application}/notes', [ApplicationTrackerController::class, 'updateNotes'])->name('tracker.notes');
    Route::patch('/tracker/{application}/cells/{column}', [ApplicationTrackerController::class, 'updateCell'])->name('tracker.cells.update');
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
    Route::post('/settings/first-scrape', [FilterSettingsController::class, 'startFirstScrape'])->name('settings.first-scrape');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::get('/profile/documents/{document}', [ResumePrepController::class, 'showProfileDocument'])->name('profile.documents.show');
    Route::get('/profile/documents/{document}/download', [ResumePrepController::class, 'downloadProfileDocument'])->name('profile.documents.download');
    Route::delete('/profile/documents/{document}', [ResumePrepController::class, 'destroyDocument'])->name('profile.documents.destroy');
    Route::post('/applications/{application}/resume/profile', [ResumePrepController::class, 'saveToProfile'])->name('applications.resume.profile');
    Route::post('/profile/resumes', [ProfileController::class, 'uploadResume'])->name('profile.resumes.store');
    Route::delete('/profile/resumes/{import}', [ProfileController::class, 'destroyResumeImport'])->name('profile.resumes.destroy');
    Route::put('/profile/library', [ProfileController::class, 'updateLibrary'])->name('profile.library.update');

    Route::get('/resumes', [ResumePrepController::class, 'index'])->name('resumes.index');
    Route::get('/resumes/metrics', [ResumePrepController::class, 'metrics'])->name('resumes.metrics');
    Route::redirect('/resume-settings', '/resumes');
    Route::get('/resumes/settings', [ResumeSettingsController::class, 'edit'])->name('resume-settings.edit');
    Route::put('/resumes/settings', [ResumeSettingsController::class, 'update'])->name('resume-settings.update');
    Route::get('/google/redirect', [GoogleOAuthController::class, 'redirect'])->name('google.redirect');
    Route::get('/google/callback', [GoogleOAuthController::class, 'callback'])->name('google.callback');
    Route::post('/google/disconnect', [GoogleOAuthController::class, 'disconnect'])->name('google.disconnect');
    Route::get('/google/drive/folders', [GoogleOAuthController::class, 'listFolders'])->name('google.drive.folders');
    Route::get('/google/drive/files', [GoogleOAuthController::class, 'listFiles'])->name('google.drive.files');

    Route::get('/applications/{application}/resume', [ResumePrepController::class, 'show'])->name('applications.resume');
    Route::post('/applications/{application}/resume/library', [ResumePrepController::class, 'library'])->name('applications.resume.library');
    Route::post('/applications/{application}/resume/save', [ResumePrepController::class, 'save'])->name('applications.resume.save');
    Route::post('/applications/{application}/resume/retry-history', [ResumePrepController::class, 'retryHistory'])->name('applications.resume.retry-history');

    Route::get('/applications/{application}/cover-letter', [CoverLetterController::class, 'show'])->name('applications.cover-letter');
    Route::post('/applications/{application}/cover-letter', [CoverLetterController::class, 'store'])->name('applications.cover-letter.store');

    Route::get('/extension/connect', [ExtensionConnectController::class, 'show'])->name('extension.connect');
    Route::post('/extension/connect', [ExtensionConnectController::class, 'store'])->name('extension.connect.store');

    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
});
