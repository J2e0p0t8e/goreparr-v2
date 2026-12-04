<?php

use App\Http\Controllers\Api\HealthController;
use App\Http\Controllers\Api\ProductApiController;
use App\Http\Controllers\Api\WhatsappWebhookController;
use Illuminate\Support\Facades\Route;

Route::get('/ping', [HealthController::class, 'ping'])->name('api.ping');
Route::get('/health', [HealthController::class, 'health'])->name('api.health');
Route::post('/auto-ping', [HealthController::class, 'triggerAutoPing'])->name('api.auto-ping');

Route::get('/products', [ProductApiController::class, 'index'])->name('api.products.index');
Route::get('/products/check', [ProductApiController::class, 'check'])->name('api.products.check');

Route::middleware('bot.token')->prefix('whatsapp')->group(function () {
    Route::get('/status', [WhatsappWebhookController::class, 'getStatus'])->name('api.whatsapp.status');
    Route::post('/incoming', [WhatsappWebhookController::class, 'incoming'])->name('api.whatsapp.incoming');
    Route::post('/status', [WhatsappWebhookController::class, 'updateStatus'])->name('api.whatsapp.update-status');

    Route::post('/auth-get-batch', [WhatsappWebhookController::class, 'batchGetAuthState'])->name('api.whatsapp.auth.batch-get');
    Route::post('/auth-batch', [WhatsappWebhookController::class, 'batchSetAuthState'])->name('api.whatsapp.auth.batch-set');
    Route::get('/auth/{key}', [WhatsappWebhookController::class, 'getAuthState'])->name('api.whatsapp.auth.get');
    Route::post('/auth/{key}', [WhatsappWebhookController::class, 'setAuthState'])->name('api.whatsapp.auth.set');
    Route::delete('/auth/{key}', [WhatsappWebhookController::class, 'deleteAuthState'])->name('api.whatsapp.auth.delete');
});
