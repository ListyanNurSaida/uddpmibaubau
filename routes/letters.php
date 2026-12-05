<?php

use App\Http\Controllers\Letters\DispositionController;
use App\Http\Controllers\Letters\IncomingLetterController;
use App\Http\Controllers\Letters\LetterFileController;
use App\Http\Controllers\Letters\OutgoingLetterController;
use App\Http\Controllers\Settings\LetterSettingController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Persuratan (PRD 9)
|--------------------------------------------------------------------------
*/

Route::middleware(['auth'])->prefix('letters')->name('letters.')->group(function () {
    Route::controller(IncomingLetterController::class)->prefix('incoming')->name('incoming.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('export', 'export')->name('export');
        Route::get('{letter}', 'show')->name('show');
        Route::get('{letter}/edit', 'edit')->name('edit');
        Route::put('{letter}', 'update')->name('update');
        Route::post('{letter}/submit', 'submit')->name('submit');
        Route::post('{letter}/dispose', 'dispose')->name('dispose');
        Route::post('{letter}/close', 'close')->name('close');
        Route::post('{letter}/archive', 'archive')->name('archive');
        Route::post('{letter}/files', 'upload')->name('files.store');
    });

    Route::get('dispositions', [DispositionController::class, 'index'])->name('dispositions.index');
    Route::post('dispositions/{disposition}/respond', [DispositionController::class, 'respond'])->name('dispositions.respond');

    Route::controller(OutgoingLetterController::class)->prefix('outgoing')->name('outgoing.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('export', 'export')->name('export');
        Route::get('{letter}', 'show')->name('show');
        Route::get('{letter}/edit', 'edit')->name('edit');
        Route::put('{letter}', 'update')->name('update');
        Route::get('{letter}/print', 'print')->name('print');
        Route::get('{letter}/signature', 'signature')->name('signature');
        Route::post('{letter}/submit', 'submit')->name('submit');
        Route::post('{letter}/approve', 'approve')->name('approve');
        Route::post('{letter}/return', 'returnForRevision')->name('return');
        Route::post('{letter}/send', 'send')->name('send');
        Route::post('{letter}/archive', 'archive')->name('archive');
        Route::post('{letter}/cancel', 'cancel')->name('cancel');
        Route::post('{letter}/revise', 'revise')->name('revise');
        Route::post('{letter}/files', 'upload')->name('files.store');
    });

    Route::get('files/{file}', [LetterFileController::class, 'show'])->name('files.show');
});

Route::middleware(['auth'])->prefix('settings')->name('settings.')->group(function () {
    Route::get('letters', [LetterSettingController::class, 'index'])->name('letters.index');
    Route::put('letters', [LetterSettingController::class, 'update'])->name('letters.update');
    Route::post('letters/default-categories', [LetterSettingController::class, 'loadDefaults'])->name('letters.defaults');
});
