<?php

use App\Http\Controllers\Distribution\AllocationController;
use App\Http\Controllers\Distribution\BloodOutflowController;
use App\Http\Controllers\Distribution\BloodRequestController;
use App\Http\Controllers\Distribution\DispatchController;
use App\Http\Controllers\Distribution\DistributionReportController;
use App\Http\Controllers\Distribution\UsageConfirmationController;
use App\Http\Controllers\Portal\PortalRequestController;
use App\Http\Controllers\PublicWebsite\PublicBloodRequestController;
use App\Http\Controllers\Settings\HospitalAccountController;
use App\Http\Middleware\EnsureHospitalPortalUser;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Domain Permintaan & Distribusi Darah
|--------------------------------------------------------------------------
*/

// Formulir publik (Blade). Dibatasi laju untuk mencegah penyalahgunaan.
Route::get('permintaan-darah', [PublicBloodRequestController::class, 'create'])->name('public.blood-request.create');
Route::post('permintaan-darah', [PublicBloodRequestController::class, 'store'])->middleware('throttle:5,10')->name('public.blood-request.store');
Route::get('permintaan-darah/terkirim', [PublicBloodRequestController::class, 'sent'])->name('public.blood-request.sent');
Route::get('permintaan-darah/status', [PublicBloodRequestController::class, 'status'])->name('public.blood-request.status');
Route::post('permintaan-darah/status', [PublicBloodRequestController::class, 'lookup'])->middleware('throttle:10,10')->name('public.blood-request.lookup');

Route::middleware(['auth'])->group(function () {
    Route::get('requests', [BloodRequestController::class, 'index'])->name('requests.index');
    Route::get('requests/create', [BloodRequestController::class, 'create'])->name('requests.create');
    Route::post('requests', [BloodRequestController::class, 'store'])->name('requests.store');
    Route::get('requests/export', [BloodRequestController::class, 'export'])->name('requests.export');
    Route::get('requests/report', [DistributionReportController::class, 'index'])->name('requests.report');
    Route::get('requests/report/export', [DistributionReportController::class, 'export'])->name('requests.report.export');

    Route::get('distributions', [BloodOutflowController::class, 'index'])->name('distributions.index');
    Route::get('distributions/export', [BloodOutflowController::class, 'export'])->name('distributions.export');
    Route::get('distributions/usage-report', [BloodOutflowController::class, 'report'])->name('distributions.report');
    Route::get('distributions/usage-report/export', [BloodOutflowController::class, 'reportExport'])->name('distributions.report.export');
    Route::get('distributions/{allocation}', [BloodOutflowController::class, 'show'])->name('distributions.show');
    Route::get('requests/{bloodRequest}', [BloodRequestController::class, 'show'])->name('requests.show');
    Route::post('requests/{bloodRequest}/verify', [BloodRequestController::class, 'verify'])->name('requests.verify');
    Route::post('requests/{bloodRequest}/approve', [BloodRequestController::class, 'approve'])->name('requests.approve');
    Route::post('requests/{bloodRequest}/reject', [BloodRequestController::class, 'reject'])->name('requests.reject');
    Route::post('requests/{bloodRequest}/close', [BloodRequestController::class, 'close'])->name('requests.close');
    Route::post('requests/{bloodRequest}/hospital', [BloodRequestController::class, 'setHospital'])->name('requests.set-hospital');
    Route::post('requests/{bloodRequest}/dispatches', [DispatchController::class, 'store'])->name('dispatches.store');
    Route::get('request-attachments/{attachment}', [BloodRequestController::class, 'attachment'])->name('requests.attachments.show');

    Route::post('request-items/{item}/allocations', [AllocationController::class, 'store'])->name('allocations.store');
    Route::delete('allocations/{allocation}', [AllocationController::class, 'destroy'])->name('allocations.destroy');
    Route::post('allocations/{allocation}/confirmations', [UsageConfirmationController::class, 'store'])->name('allocations.confirm');
    Route::get('allocations/{allocation}/evidence', [UsageConfirmationController::class, 'evidence'])->name('allocations.evidence');

    Route::get('dispatches/{dispatch}', [DispatchController::class, 'show'])->name('dispatches.show');
    Route::post('dispatches/{dispatch}/evidence', [DispatchController::class, 'evidence'])->name('dispatches.evidence.store');
    Route::get('dispatches/{dispatch}/evidence', [DispatchController::class, 'downloadEvidence'])->name('dispatches.evidence.show');

    Route::get('settings/hospitals/{hospital}/accounts', [HospitalAccountController::class, 'index'])->name('settings.hospitals.accounts.index');
    Route::post('settings/hospitals/{hospital}/accounts', [HospitalAccountController::class, 'store'])->name('settings.hospitals.accounts.store');
    Route::post('settings/hospitals/{hospital}/accounts/{user}/reset-password', [HospitalAccountController::class, 'resetPassword'])->name('settings.hospitals.accounts.reset');
    Route::post('settings/hospitals/{hospital}/accounts/{user}/toggle', [HospitalAccountController::class, 'toggle'])->name('settings.hospitals.accounts.toggle');

    Route::middleware(EnsureHospitalPortalUser::class)->prefix('portal')->name('portal.')->group(function () {
        Route::get('/', [PortalRequestController::class, 'index'])->name('index');
        Route::get('requests/create', [PortalRequestController::class, 'create'])->name('requests.create');
        Route::post('requests', [PortalRequestController::class, 'store'])->name('requests.store');
        Route::get('requests/{bloodRequest}', [PortalRequestController::class, 'show'])->name('requests.show');
        Route::post('requests/{bloodRequest}/cancel', [PortalRequestController::class, 'cancel'])->name('requests.cancel');
        Route::post('allocations/{allocation}/confirm', [PortalRequestController::class, 'confirm'])->name('allocations.confirm');
    });
});
