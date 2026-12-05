<?php

use App\Http\Controllers\Notifications\NotificationController;
use App\Http\Controllers\Notifications\PushSubscriptionController;
use App\Http\Controllers\Settings\NotificationRuleController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Notifikasi in-app, Web Push, dan pengaturan penerima
|--------------------------------------------------------------------------
*/

Route::middleware(['auth'])->group(function () {
    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('notifications/feed', [NotificationController::class, 'feed'])->name('notifications.feed');
    Route::post('notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::post('notifications/{notification}/read', [NotificationController::class, 'read'])->name('notifications.read');
    Route::post('notifications/{notification}/acknowledge', [NotificationController::class, 'acknowledge'])->name('notifications.acknowledge');

    Route::post('push-subscriptions', [PushSubscriptionController::class, 'store'])->name('push-subscriptions.store');
    Route::delete('push-subscriptions', [PushSubscriptionController::class, 'destroy'])->name('push-subscriptions.destroy');
    Route::post('push-subscriptions/test', [PushSubscriptionController::class, 'test'])->name('push-subscriptions.test');

    Route::get('settings/notifications', [NotificationRuleController::class, 'index'])->name('settings.notifications.index');
    Route::post('settings/notifications', [NotificationRuleController::class, 'store'])->name('settings.notifications.store');
    Route::put('settings/notifications/{rule}', [NotificationRuleController::class, 'update'])->name('settings.notifications.update');
    Route::delete('settings/notifications/{rule}', [NotificationRuleController::class, 'destroy'])->name('settings.notifications.destroy');
});
