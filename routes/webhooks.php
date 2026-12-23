<?php

use App\Modules\LeadAutomation\Email\Controllers\EmailWebhookController;
use App\Modules\LeadAutomation\Facebook\Controllers\FacebookWebhookController;
use App\Modules\LeadAutomation\Instagram\Controllers\InstagramWebhookController;
use App\Modules\LeadAutomation\Telegram\Controllers\TelegramWebhookController;
use App\Modules\LeadAutomation\WhatsApp\Controllers\WhatsAppWebhookController;
use Illuminate\Support\Facades\Route;

Route::prefix('webhooks')->group(function (): void {
    Route::get('/whatsapp', [WhatsAppWebhookController::class, 'verify'])->name('webhooks.whatsapp.verify');
    Route::post('/whatsapp', [WhatsAppWebhookController::class, 'handle'])->name('webhooks.whatsapp.handle');

    Route::post('/telegram', [TelegramWebhookController::class, 'handle'])->name('webhooks.telegram.handle');

    Route::get('/facebook', [FacebookWebhookController::class, 'verify'])->name('webhooks.facebook.verify');
    Route::post('/facebook', [FacebookWebhookController::class, 'handle'])->name('webhooks.facebook.handle');

    Route::get('/instagram', [InstagramWebhookController::class, 'verify'])->name('webhooks.instagram.verify');
    Route::post('/instagram', [InstagramWebhookController::class, 'handle'])->name('webhooks.instagram.handle');

    Route::post('/email', [EmailWebhookController::class, 'handle'])->name('webhooks.email.handle');
});
