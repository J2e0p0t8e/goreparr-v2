<?php

use App\Http\Controllers\Api\BotApiController;
use App\Http\Controllers\Api\HealthController;
use App\Http\Controllers\Api\WhatsappWebhookController;
use Illuminate\Support\Facades\Route;

Route::get('/ping', [HealthController::class, 'ping'])->name('api.ping');
Route::get('/health', [HealthController::class, 'health'])->name('api.health');
Route::post('/auto-ping', [HealthController::class, 'triggerAutoPing'])->name('api.auto-ping');

Route::middleware('bot.token')->group(function () {
    Route::prefix('whatsapp')->group(function () {
        Route::get('/status', [WhatsappWebhookController::class, 'getStatus'])->name('api.whatsapp.status');
        Route::post('/incoming', [WhatsappWebhookController::class, 'incoming'])->name('api.whatsapp.incoming');
        Route::post('/chat-messages', [WhatsappWebhookController::class, 'storeChatMessage'])->name('api.whatsapp.chat-messages.store');
        Route::post('/status', [WhatsappWebhookController::class, 'updateStatus'])->name('api.whatsapp.update-status');

        Route::post('/auth-get-batch', [WhatsappWebhookController::class, 'batchGetAuthState'])->name('api.whatsapp.auth.batch-get');
        Route::post('/auth-batch', [WhatsappWebhookController::class, 'batchSetAuthState'])->name('api.whatsapp.auth.batch-set');
        Route::get('/auth/{key}', [WhatsappWebhookController::class, 'getAuthState'])->name('api.whatsapp.auth.get');
        Route::post('/auth/{key}', [WhatsappWebhookController::class, 'setAuthState'])->name('api.whatsapp.auth.set');
        Route::delete('/auth/{key}', [WhatsappWebhookController::class, 'deleteAuthState'])->name('api.whatsapp.auth.delete');
    });

    Route::prefix('bot')->group(function () {
        Route::get('/config', [BotApiController::class, 'getConfig'])->name('api.bot.config.get');
        Route::post('/config', [BotApiController::class, 'updateConfig'])->name('api.bot.config.update');
        Route::post('/events', [BotApiController::class, 'storeEvent'])->name('api.bot.events.store');

        Route::post('/ai-ask', [BotApiController::class, 'aiAsk'])->name('api.bot.ai.ask');
        Route::post('/ai-clear', [BotApiController::class, 'aiClear'])->name('api.bot.ai.clear');
        Route::get('/ai-stats', [BotApiController::class, 'aiStats'])->name('api.bot.ai.stats');

        Route::get('/tasks', [BotApiController::class, 'listTasks'])->name('api.bot.tasks.index');
        Route::post('/tasks', [BotApiController::class, 'createTask'])->name('api.bot.tasks.store');
        Route::patch('/tasks/{task}', [BotApiController::class, 'updateTask'])->name('api.bot.tasks.update');
        Route::delete('/tasks/{task}', [BotApiController::class, 'deleteTask'])->name('api.bot.tasks.destroy');
        Route::delete('/tasks', [BotApiController::class, 'resetTasks'])->name('api.bot.tasks.reset');

        Route::get('/offers', [BotApiController::class, 'listOffers'])->name('api.bot.offers.index');
        Route::post('/orders', [BotApiController::class, 'createOrder'])->name('api.bot.orders.store');
    });
});
