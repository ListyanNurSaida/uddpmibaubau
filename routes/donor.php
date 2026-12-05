<?php

use App\Http\Controllers\Collection\DonationController;
use App\Http\Controllers\Collection\DonationObservationController;
use App\Http\Controllers\Donor\DonorController;
use App\Http\Controllers\Donor\DonorMergeController;
use App\Http\Controllers\Donor\DonorReportController;
use App\Http\Controllers\Donor\ScreeningController;
use App\Http\Controllers\Donor\ScreeningItemController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Domain Pendonor & Pengambilan Darah
|--------------------------------------------------------------------------
*/
Route::middleware(['auth'])->group(function () {
    Route::get('donors/lookup', [DonorController::class, 'lookup'])->name('donors.lookup');
    Route::get('donors/export', [DonorController::class, 'export'])->name('donors.export');
    Route::get('donors/check-duplicates', [DonorController::class, 'checkDuplicates'])->middleware('throttle:60,1')->name('donors.check-duplicates');
    Route::get('donors/duplicates', [DonorMergeController::class, 'index'])->name('donors.duplicates');
    Route::get('donors/report', [DonorReportController::class, 'index'])->name('donors.report');
    Route::get('donors/report/export', [DonorReportController::class, 'export'])->name('donors.report.export');
    Route::resource('donors', DonorController::class);
    Route::get('donors/{donor}/merge', [DonorMergeController::class, 'create'])->name('donors.merge');
    Route::post('donors/{donor}/merge', [DonorMergeController::class, 'store'])->name('donors.merge.store');

    Route::get('donors/{donor}/screenings/create', [ScreeningController::class, 'create'])->name('screenings.create');
    Route::post('donors/{donor}/screenings', [ScreeningController::class, 'store'])->name('screenings.store');
    Route::get('screenings/{screening}', [ScreeningController::class, 'show'])->name('screenings.show');

    Route::get('donations', [DonationController::class, 'index'])->name('donations.index');
    Route::get('donations/lookup', [DonationController::class, 'lookup'])->name('donations.lookup');
    Route::get('donations/export', [DonationController::class, 'export'])->name('donations.export');
    Route::get('screenings/{screening}/donation/create', [DonationController::class, 'create'])->name('donations.create');
    Route::post('screenings/{screening}/donation', [DonationController::class, 'store'])->name('donations.store');
    Route::get('donations/{donation}', [DonationController::class, 'show'])->name('donations.show');
    Route::post('donations/{donation}/void', [DonationController::class, 'void'])->name('donations.void');
    Route::get('donations/{donation}/label', [DonationController::class, 'label'])->name('donations.label');
    Route::post('donations/{donation}/observations', [DonationObservationController::class, 'store'])->name('donations.observations.store');

    Route::prefix('settings')->name('settings.')->group(function () {
        Route::get('screening-items', [ScreeningItemController::class, 'index'])->name('screening-items.index');
        Route::post('screening-items', [ScreeningItemController::class, 'store'])->name('screening-items.store');
        Route::put('screening-items/{item}', [ScreeningItemController::class, 'update'])->name('screening-items.update');
        Route::delete('screening-items/{item}', [ScreeningItemController::class, 'destroy'])->name('screening-items.destroy');
    });
});
