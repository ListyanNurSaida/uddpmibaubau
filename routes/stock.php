<?php

use App\Http\Controllers\Laboratory\LabParameterController;
use App\Http\Controllers\Laboratory\LabTestController;
use App\Http\Controllers\Stock\BloodComponentController;
use App\Http\Controllers\Stock\ProcessingController;
use App\Http\Controllers\Stock\StockAdjustmentController;
use App\Http\Controllers\Stock\StockAnnouncementController;
use App\Http\Controllers\Stock\StockCardController;
use App\Http\Controllers\Stock\StockDashboardController;
use App\Http\Controllers\Stock\StockMovementController;
use App\Http\Controllers\Stock\StockSettingController;
use App\Http\Controllers\Stock\TemperatureLogController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Domain Laboratorium & Stok Darah
|--------------------------------------------------------------------------
*/
Route::middleware(['auth'])->group(function () {
    Route::prefix('lab')->name('lab.')->group(function () {
        Route::get('/', [LabTestController::class, 'index'])->name('index');
        Route::get('units/{unit}/tests/create', [LabTestController::class, 'create'])->name('tests.create');
        Route::post('units/{unit}/tests', [LabTestController::class, 'store'])->name('tests.store');
        Route::get('tests/{test}', [LabTestController::class, 'show'])->name('tests.show');
        Route::post('tests/{test}/validate', [LabTestController::class, 'validateTest'])->name('tests.validate');
        Route::post('tests/{test}/reject', [LabTestController::class, 'reject'])->name('tests.reject');
    });

    Route::prefix('stock')->name('stock.')->group(function () {
        Route::get('/', StockDashboardController::class)->name('dashboard');

        Route::get('processing', [ProcessingController::class, 'index'])->name('processing.index');
        Route::get('processing/{unit}', [ProcessingController::class, 'create'])->name('processing.create');
        Route::post('processing/{unit}', [ProcessingController::class, 'store'])->name('processing.store');

        Route::get('components', [BloodComponentController::class, 'index'])->name('components.index');
        Route::get('components/lookup', [BloodComponentController::class, 'lookup'])->name('components.lookup');
        Route::get('components/export', [BloodComponentController::class, 'export'])->name('components.export');
        Route::get('components/{component}', [BloodComponentController::class, 'show'])->name('components.show');
        Route::get('movements/{movement}/evidence', [BloodComponentController::class, 'evidence'])->name('movements.evidence');

        Route::post('components/{component}/release', [StockMovementController::class, 'release'])->name('components.release');
        Route::post('components/{component}/hold', [StockMovementController::class, 'hold'])->name('components.hold');
        Route::post('components/{component}/transfer', [StockMovementController::class, 'transfer'])->name('components.transfer');
        Route::post('components/{component}/return', [StockMovementController::class, 'return'])->name('components.return');
        Route::post('components/{component}/discard', [StockMovementController::class, 'discard'])->name('components.discard');
        Route::post('components/{component}/adjustments', [StockAdjustmentController::class, 'store'])->name('adjustments.store');

        Route::get('adjustments', [StockAdjustmentController::class, 'index'])->name('adjustments.index');
        Route::post('adjustments/{adjustment}/approve', [StockAdjustmentController::class, 'approve'])->name('adjustments.approve');
        Route::post('adjustments/{adjustment}/reject', [StockAdjustmentController::class, 'reject'])->name('adjustments.reject');
        Route::get('adjustments/{adjustment}/evidence', [StockAdjustmentController::class, 'evidence'])->name('adjustments.evidence');

        Route::get('card', [StockCardController::class, 'index'])->name('card');
        Route::get('card/export', [StockCardController::class, 'export'])->name('card.export');

        Route::get('temperatures', [TemperatureLogController::class, 'index'])->name('temperatures.index');
        Route::post('temperatures', [TemperatureLogController::class, 'store'])->name('temperatures.store');

        Route::get('announcements', [StockAnnouncementController::class, 'index'])->name('announcements.index');
        Route::get('announcements/create', [StockAnnouncementController::class, 'create'])->name('announcements.create');
        Route::post('announcements', [StockAnnouncementController::class, 'store'])->name('announcements.store');
        Route::get('announcements/{announcement}', [StockAnnouncementController::class, 'show'])->name('announcements.show');
        Route::get('announcements/{announcement}/edit', [StockAnnouncementController::class, 'edit'])->name('announcements.edit');
        Route::put('announcements/{announcement}', [StockAnnouncementController::class, 'update'])->name('announcements.update');
        Route::post('announcements/{announcement}/submit', [StockAnnouncementController::class, 'submit'])->name('announcements.submit');
        Route::post('announcements/{announcement}/approve', [StockAnnouncementController::class, 'approve'])->name('announcements.approve');
        Route::post('announcements/{announcement}/reject', [StockAnnouncementController::class, 'reject'])->name('announcements.reject');
        Route::post('announcements/{announcement}/review', [StockAnnouncementController::class, 'review'])->name('announcements.review');
        Route::post('announcements/{announcement}/archive', [StockAnnouncementController::class, 'archive'])->name('announcements.archive');
    });

    Route::prefix('settings')->name('settings.')->group(function () {
        Route::get('lab-parameters', [LabParameterController::class, 'index'])->name('lab-parameters.index');
        Route::post('lab-parameters', [LabParameterController::class, 'store'])->name('lab-parameters.store');
        Route::put('lab-parameters/{parameter}', [LabParameterController::class, 'update'])->name('lab-parameters.update');
        Route::delete('lab-parameters/{parameter}', [LabParameterController::class, 'destroy'])->name('lab-parameters.destroy');

        Route::get('stock', [StockSettingController::class, 'index'])->name('stock.index');
        Route::put('stock', [StockSettingController::class, 'update'])->name('stock.update');
        Route::post('stock/thresholds', [StockSettingController::class, 'saveThreshold'])->name('stock.thresholds.store');
        Route::delete('stock/thresholds/{threshold}', [StockSettingController::class, 'deleteThreshold'])->name('stock.thresholds.destroy');
    });
});
