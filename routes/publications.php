<?php

use App\Http\Controllers\Publication\PublicationAssetController;
use App\Http\Controllers\Publication\PublicationController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Studio Publikasi Media Sosial (Task 14, PRD 13)
|--------------------------------------------------------------------------
*/

Route::middleware(['auth'])->prefix('publications')->name('publications.')->group(function () {
    Route::get('qr-preview', [PublicationController::class, 'qrPreview'])->name('qr-preview');

    Route::controller(PublicationController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('{publication}/edit', 'edit')->name('edit');
        Route::put('{publication}', 'update')->name('update');
        Route::post('{publication}/duplicate', 'duplicate')->name('duplicate');
        Route::post('{publication}/revise', 'revise')->name('revise');
        Route::post('{publication}/refresh-stock', 'refreshStock')->name('refresh-stock');
        Route::post('{publication}/submit', 'submit')->name('submit');
        Route::post('{publication}/approve', 'approve')->name('approve');
        Route::post('{publication}/reject', 'reject')->name('reject');
        Route::post('{publication}/archive', 'archive')->name('archive');
        Route::get('{publication}/export', 'export')->name('export');
    });

    Route::controller(PublicationAssetController::class)->group(function () {
        Route::post('{publication}/assets', 'store')->name('assets.store');
        Route::get('assets/{asset}', 'show')->name('assets.show');
        Route::delete('assets/{asset}', 'destroy')->name('assets.destroy');
    });
});
