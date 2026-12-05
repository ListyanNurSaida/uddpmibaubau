<?php

use App\Http\Controllers\Logistics\AssetController;
use App\Http\Controllers\Logistics\DocumentActionController;
use App\Http\Controllers\Logistics\DocumentController;
use App\Http\Controllers\Logistics\LogisticFileController;
use App\Http\Controllers\Logistics\LogisticMasterController;
use App\Http\Controllers\Logistics\LogisticReportController;
use App\Http\Controllers\Logistics\LogisticsDashboardController;
use App\Http\Controllers\Logistics\StockController;
use App\Http\Controllers\Settings\LogisticSettingController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Logistik & inventaris (PRD 10)
|--------------------------------------------------------------------------
*/

Route::middleware(['auth'])->prefix('logistics')->name('logistics.')->group(function () {
    Route::get('/', LogisticsDashboardController::class)->name('dashboard');

    Route::get('stock', [StockController::class, 'index'])->name('stock.index');
    Route::get('stock/export', [StockController::class, 'export'])->name('stock.export');
    Route::get('card', [StockController::class, 'card'])->name('card');
    Route::get('card/export', [StockController::class, 'cardExport'])->name('card.export');

    Route::controller(DocumentController::class)->prefix('documents')->name('documents.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('export', 'export')->name('export');
        Route::get('{document}', 'show')->name('show');
        Route::get('{document}/edit', 'edit')->name('edit');
        Route::put('{document}', 'update')->name('update');
        Route::get('{document}/print', 'print')->name('print');
    });

    Route::controller(DocumentActionController::class)->prefix('documents/{document}')->name('documents.')->group(function () {
        Route::post('approve', 'approve')->name('approve');
        Route::post('reject', 'reject')->name('reject');
        Route::post('cancel', 'cancel')->name('cancel');
        Route::post('issue-order', 'issueOrder')->name('issue-order');
        Route::post('inspect', 'inspect')->name('inspect');
        Route::post('prepare', 'prepare')->name('prepare');
        Route::post('confirm', 'confirm')->name('confirm');
        Route::post('approve-emergency', 'approveEmergency')->name('approve-emergency');
        Route::post('count', 'count')->name('count');
        Route::post('reverse', 'reverse')->name('reverse');
        Route::post('files', 'upload')->name('files.store');
    });

    Route::controller(AssetController::class)->prefix('assets')->name('assets.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('export', 'export')->name('export');
        Route::get('{asset}', 'show')->name('show');
        Route::put('{asset}', 'update')->name('update');
        Route::post('{asset}/events', 'record')->name('events.store');
        Route::post('{asset}/files', 'upload')->name('files.store');
    });

    Route::get('reports', [LogisticReportController::class, 'index'])->name('reports.index');
    Route::get('reports/export', [LogisticReportController::class, 'export'])->name('reports.export');

    Route::get('files/{file}', [LogisticFileController::class, 'show'])->name('files.show');

    Route::controller(LogisticMasterController::class)->prefix('masters/{master}')->name('masters.')->whereIn('master', array_keys(LogisticMasterController::MASTERS))->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::put('{id}', 'update')->whereNumber('id')->name('update');
        Route::delete('{id}', 'destroy')->whereNumber('id')->name('destroy');
    });
});

Route::middleware(['auth'])->prefix('settings/logistics')->name('settings.logistics.')->controller(LogisticSettingController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::put('/', 'update')->name('update');
    Route::post('defaults', 'loadDefaults')->name('defaults');
});
