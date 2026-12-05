<?php

use App\Http\Controllers\Activity\ActivityController;
use App\Http\Controllers\Activity\ActivityMediaController;
use App\Http\Controllers\Activity\ActivityReportController;
use App\Http\Controllers\Target\TargetController;
use App\Http\Controllers\Target\TargetPeriodController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Target, Pencapaian, dan Kegiatan (Task 13, PRD 11 & 12)
|--------------------------------------------------------------------------
*/

Route::middleware(['auth'])->prefix('targets')->name('targets.')->group(function () {
    Route::controller(TargetPeriodController::class)->prefix('periods')->name('periods.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::post('{period}/status', 'updateStatus')->name('status');
        Route::put('week-start', 'updateWeekStart')->name('week-start');
    });

    Route::controller(TargetController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('export', 'export')->name('export');
        Route::get('{target}', 'show')->name('show');
        Route::get('{target}/edit', 'edit')->name('edit');
        Route::put('{target}', 'update')->name('update');
        Route::post('{target}/submit', 'submit')->name('submit');
        Route::post('{target}/approve', 'approve')->name('approve');
        Route::post('{target}/reject', 'reject')->name('reject');
        Route::post('{target}/revisions', 'requestRevision')->name('revisions.store');
        Route::post('revisions/{revision}/approve', 'approveRevision')->name('revisions.approve');
        Route::post('revisions/{revision}/reject', 'rejectRevision')->name('revisions.reject');
        Route::post('{target}/manual-actual', 'updateManualActual')->name('manual-actual');
    });
});

Route::middleware(['auth'])->prefix('activities')->name('activities.')->group(function () {
    Route::get('report', [ActivityReportController::class, 'index'])->name('report');
    Route::get('report/export', [ActivityReportController::class, 'export'])->name('report.export');

    Route::controller(ActivityController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('export', 'export')->name('export');
        Route::get('{activity}', 'show')->name('show');
        Route::get('{activity}/edit', 'edit')->name('edit');
        Route::put('{activity}', 'update')->name('update');
        Route::post('{activity}/submit', 'submit')->name('submit');
        Route::post('{activity}/publish', 'publish')->name('publish');
        Route::post('{activity}/return', 'returnToDraft')->name('return');
        Route::post('{activity}/archive', 'archive')->name('archive');
    });

    Route::controller(ActivityMediaController::class)->group(function () {
        Route::post('{activity}/media', 'store')->name('media.store');
        Route::post('{activity}/media/reorder', 'reorder')->name('media.reorder');
        Route::put('media/{media}', 'update')->name('media.update');
        Route::delete('media/{media}', 'destroy')->name('media.destroy');
        Route::get('media/{media}/preview', 'show')->name('media.show');
    });
});
