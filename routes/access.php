<?php

use App\Http\Controllers\IdentityAccess\AccessCopyController;
use App\Http\Controllers\IdentityAccess\RoleController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Domain Identity & Access
|--------------------------------------------------------------------------
*/
Route::middleware(['auth'])->prefix('access')->name('access.')->group(function () {
    Route::resource('roles', RoleController::class)->except('show');

    Route::get('copy', [AccessCopyController::class, 'create'])->name('copy.create');
    Route::post('copy/preview', [AccessCopyController::class, 'preview'])->name('copy.preview');
    Route::get('copy/preview', fn () => to_route('access.copy.create'));
    Route::post('copy', [AccessCopyController::class, 'store'])->name('copy.store');
});
