<?php

use App\Http\Controllers\Settings\GeneralSettingController;
use App\Http\Controllers\Settings\HospitalController;
use App\Http\Controllers\Settings\MasterDataController;
use App\Http\Controllers\Settings\PlatformSettingController;
use App\Http\Controllers\Settings\SettingsHubController;
use App\Http\Controllers\Settings\SignatoryController;
use App\Http\Controllers\Settings\WebsiteContentController;
use App\Http\Controllers\System\AuditLogController;
use App\Http\Controllers\System\BackupController;
use App\Http\Controllers\System\SignedFileController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Domain Pengaturan (sistem). Pengaturan akun pribadi ada di routes/settings.php.
|--------------------------------------------------------------------------
*/
Route::middleware(['auth'])->prefix('settings')->name('settings.')->group(function () {
    Route::get('hub', SettingsHubController::class)->name('center');

    Route::controller(PlatformSettingController::class)->prefix('platform')->name('platform.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::put('publications', 'updatePublications')->name('publications');
        Route::put('exports', 'updateExports')->name('exports');
        Route::put('backup', 'updateBackup')->name('backup');
        Route::put('audit', 'updateAudit')->name('audit');
        Route::put('integrations/{provider}', 'updateIntegration')->name('integrations');
    });
    Route::controller(GeneralSettingController::class)->prefix('general')->name('general.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::put('profile', 'updateProfile')->name('profile');
        Route::put('system', 'updateSystem')->name('system');
        Route::post('assets/{asset}', 'uploadAsset')->name('assets.upload');
        Route::delete('assets/{asset}', 'deleteAsset')->name('assets.delete');
    });

    Route::get('website', [WebsiteContentController::class, 'index'])->name('website.index');
    Route::put('website', [WebsiteContentController::class, 'update'])->name('website.update');

    Route::get('master-data/{type?}', [MasterDataController::class, 'index'])->name('master-data.index');
    Route::post('master-data/{type}/options/{field}', [MasterDataController::class, 'storeOption'])->name('master-data.options.store');
    Route::put('master-data/{type}/options/{field}/{option}', [MasterDataController::class, 'updateOption'])->name('master-data.options.update');
    Route::delete('master-data/{type}/options/{field}/{option}', [MasterDataController::class, 'destroyOption'])->name('master-data.options.destroy');
    Route::post('master-data/{type}', [MasterDataController::class, 'store'])->name('master-data.store');
    Route::put('master-data/{type}/{item}', [MasterDataController::class, 'update'])->name('master-data.update');
    Route::delete('master-data/{type}/{item}', [MasterDataController::class, 'destroy'])->name('master-data.destroy');

    Route::get('hospitals/export', [HospitalController::class, 'export'])->name('hospitals.export');
    Route::resource('hospitals', HospitalController::class)->only(['index', 'store', 'update', 'destroy']);

    Route::resource('signatories', SignatoryController::class)->only(['index', 'store', 'update', 'destroy']);
    Route::get('signatories/{signatory}/{kind}', [SignatoryController::class, 'file'])->whereIn('kind', ['signature', 'stamp'])->name('signatories.file');
});

Route::middleware(['auth'])->group(function () {
    Route::get('audit', [AuditLogController::class, 'index'])->name('audit.index');
    Route::get('secure-download', SignedFileController::class)->middleware('signed')->name('security.signed-download');
});

Route::middleware(['auth'])->prefix('backups')->name('backups.')->controller(BackupController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('database', 'storeDatabase')->name('database.store');
    Route::post('media', 'storeMedia')->name('media.store');
    Route::post('prune', 'prune')->name('prune');
    Route::get('{backup}/download', 'download')->name('download');
    Route::post('{backup}/restore-test', 'testRestore')->name('restore-test');
    Route::post('{backup}/restore-production', 'restoreProduction')->name('restore-production');
});
