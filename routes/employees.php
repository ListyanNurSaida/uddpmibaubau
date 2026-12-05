<?php

use App\Http\Controllers\Employee\EmployeeController;
use App\Http\Controllers\Employee\EmployeeMasterController;
use App\Http\Controllers\Employee\EmployeeMutationController;
use App\Http\Controllers\IdentityAccess\EmployeeAccountController;
use App\Support\EmployeeMasterType;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Domain Pegawai (otorisasi detail di Policy / FormRequest / Gate)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth'])->group(function () {
    $masterTypes = collect(EmployeeMasterType::cases())->map->value->implode('|');

    Route::prefix('employees/masters')->name('employees.masters.')->group(function () use ($masterTypes) {
        Route::get('{type?}', [EmployeeMasterController::class, 'index'])->where('type', $masterTypes)->name('index');
        Route::post('{type}', [EmployeeMasterController::class, 'store'])->where('type', $masterTypes)->name('store');
        Route::put('{type}/{id}', [EmployeeMasterController::class, 'update'])->where(['type' => $masterTypes, 'id' => '[0-9]+'])->name('update');
        Route::delete('{type}/{id}', [EmployeeMasterController::class, 'destroy'])->where(['type' => $masterTypes, 'id' => '[0-9]+'])->name('destroy');
    });

    Route::get('employees/export', [EmployeeController::class, 'export'])->name('employees.export');
    Route::resource('employees', EmployeeController::class);

    Route::post('employees/{employee}/mutations', [EmployeeMutationController::class, 'store'])->name('employees.mutations.store');

    Route::prefix('employees/{employee}/account')->name('employees.account.')->group(function () {
        Route::post('/', [EmployeeAccountController::class, 'store'])->name('store');
        Route::put('access', [EmployeeAccountController::class, 'updateAccess'])->name('access');
        Route::post('deactivate', [EmployeeAccountController::class, 'deactivate'])->name('deactivate');
        Route::post('activate', [EmployeeAccountController::class, 'activate'])->name('activate');
        Route::post('force-logout', [EmployeeAccountController::class, 'forceLogout'])->name('force-logout');
    });
});
