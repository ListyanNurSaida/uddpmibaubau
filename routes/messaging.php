<?php

use App\Http\Controllers\Messaging\MessageTemplateController;
use App\Http\Controllers\Messaging\RecipientCommunicationController;
use App\Http\Controllers\Settings\MessagingSettingController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Komunikasi Penerima (WhatsApp/SMS)
|--------------------------------------------------------------------------
*/

Route::middleware(['auth'])->group(function () {
    Route::get('communications', [RecipientCommunicationController::class, 'index'])->name('communications.index');
    Route::get('communications/messages/{message}', [RecipientCommunicationController::class, 'show'])->name('communications.show');
    Route::post('communications/messages/{message}/resend', [RecipientCommunicationController::class, 'resend'])->name('communications.resend');
    Route::get('requests/{bloodRequest}/communications', [RecipientCommunicationController::class, 'create'])->name('communications.create');
    Route::post('requests/{bloodRequest}/communications', [RecipientCommunicationController::class, 'store'])->name('communications.store');
    Route::post('requests/{bloodRequest}/contacts', [RecipientCommunicationController::class, 'storeContact'])->name('communications.contacts.store');
    Route::post('recipient-contacts/{contact}/revoke', [RecipientCommunicationController::class, 'revokeContact'])->name('communications.contacts.revoke');

    Route::get('communications/templates', [MessageTemplateController::class, 'index'])->name('message-templates.index');
    Route::post('communications/templates', [MessageTemplateController::class, 'store'])->name('message-templates.store');
    Route::put('communications/templates/{template}', [MessageTemplateController::class, 'update'])->name('message-templates.update');
    Route::post('communications/templates/{template}/submit', [MessageTemplateController::class, 'submit'])->name('message-templates.submit');
    Route::post('communications/templates/{template}/approve', [MessageTemplateController::class, 'approve'])->name('message-templates.approve');
    Route::post('communications/templates/{template}/reject', [MessageTemplateController::class, 'reject'])->name('message-templates.reject');
    Route::post('communications/templates/{template}/revise', [MessageTemplateController::class, 'revise'])->name('message-templates.revise');
    Route::post('communications/templates/{template}/archive', [MessageTemplateController::class, 'archive'])->name('message-templates.archive');

    Route::get('settings/messaging', [MessagingSettingController::class, 'index'])->name('settings.messaging.index');
    Route::put('settings/messaging/{channel}', [MessagingSettingController::class, 'update'])->name('settings.messaging.update');
    Route::post('settings/messaging/{channel}/test', [MessagingSettingController::class, 'test'])->name('settings.messaging.test');
});
