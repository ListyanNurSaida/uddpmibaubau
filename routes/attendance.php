<?php

use App\Http\Controllers\Attendance\AttendanceCorrectionController;
use App\Http\Controllers\Attendance\AttendanceEvidenceController;
use App\Http\Controllers\Attendance\AttendanceRecapController;
use App\Http\Controllers\Attendance\AttendanceSettingController;
use App\Http\Controllers\Attendance\LeaveRequestController;
use App\Http\Controllers\Attendance\MyAttendanceController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Domain Pegawai & Absensi
|--------------------------------------------------------------------------
*/
Route::middleware(['auth'])->prefix('attendance')->name('attendance.')->group(function () {
    Route::get('/', [MyAttendanceController::class, 'index'])->name('my');
    Route::post('check-in', [MyAttendanceController::class, 'checkIn'])->middleware('throttle:10,1')->name('check-in');
    Route::post('check-out', [MyAttendanceController::class, 'checkOut'])->middleware('throttle:10,1')->name('check-out');
    Route::get('evidence/{evidence}', [AttendanceEvidenceController::class, 'show'])->name('evidence.show');

    Route::get('leave-requests', [LeaveRequestController::class, 'index'])->name('leave-requests.index');
    Route::post('leave-requests', [LeaveRequestController::class, 'store'])->name('leave-requests.store');
    Route::delete('leave-requests/{leaveRequest}', [LeaveRequestController::class, 'destroy'])->name('leave-requests.destroy');
    Route::post('leave-requests/{leaveRequest}/approve', [LeaveRequestController::class, 'approve'])->name('leave-requests.approve');
    Route::post('leave-requests/{leaveRequest}/reject', [LeaveRequestController::class, 'reject'])->name('leave-requests.reject');
    Route::get('leave-requests/{leaveRequest}/attachment', [LeaveRequestController::class, 'attachment'])->name('leave-requests.attachment');

    Route::get('corrections', [AttendanceCorrectionController::class, 'index'])->name('corrections.index');
    Route::post('corrections', [AttendanceCorrectionController::class, 'store'])->name('corrections.store');
    Route::post('corrections/{correction}/approve', [AttendanceCorrectionController::class, 'approve'])->name('corrections.approve');
    Route::post('corrections/{correction}/reject', [AttendanceCorrectionController::class, 'reject'])->name('corrections.reject');

    Route::get('recap', [AttendanceRecapController::class, 'index'])->name('recap');
    Route::get('recap/export', [AttendanceRecapController::class, 'export'])->name('recap.export');

    Route::prefix('settings')->name('settings.')->controller(AttendanceSettingController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::put('/', 'update')->name('update');
        Route::post('locations', 'storeLocation')->name('locations.store');
        Route::put('locations/{location}', 'updateLocation')->name('locations.update');
        Route::delete('locations/{location}', 'destroyLocation')->name('locations.destroy');
        Route::post('shifts', 'storeShift')->name('shifts.store');
        Route::put('shifts/{shift}', 'updateShift')->name('shifts.update');
        Route::delete('shifts/{shift}', 'destroyShift')->name('shifts.destroy');
        Route::post('holidays', 'storeHoliday')->name('holidays.store');
        Route::delete('holidays/{holiday}', 'destroyHoliday')->name('holidays.destroy');
    });
});
