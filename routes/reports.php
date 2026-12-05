<?php

use App\Http\Controllers\Reporting\ReportController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Pusat Laporan, Grafik, & Antrean Ekspor (Task 15, PRD 14)
|--------------------------------------------------------------------------
*/

Route::middleware(['auth'])->group(function () {
    Route::prefix('reports')->name('reports.')->group(function () {
        Route::get('/', [ReportController::class, 'index'])->name('index');
        Route::get('export', [ReportController::class, 'exportSummary'])->name('export');
        Route::post('exports', [ReportController::class, 'queueExport'])->name('exports.store');
        Route::get('exports/{export}/download', [ReportController::class, 'downloadExport'])->name('exports.download');
    });

    Route::get('audit/export', [ReportController::class, 'exportAudit'])->name('audit.export');
});
