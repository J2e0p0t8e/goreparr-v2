<?php

use App\Http\Controllers\Api\HealthController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BotEventController;
use App\Http\Controllers\BusinessController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\PersonalityController;
use App\Http\Controllers\PublicShowcaseController;
use App\Http\Controllers\SchedulerController;
use Illuminate\Support\Facades\Route;

// Public lightweight keep-alive endpoints for Render Auto-Ping
Route::get('/ping', [HealthController::class, 'ping'])->name('ping');
Route::get('/health', [HealthController::class, 'health'])->name('health');

// Root URL renders a genuine 404 inaccessible page (real entry point is /work)
Route::get('/', static fn () => response()->view('welcome', [], 404))->name('home');

// Public Skills & Services Showcase (shareable on WhatsApp/bio/groups)
Route::get('/offres', [PublicShowcaseController::class, 'index'])->name('offres.index');
Route::post('/offres/commander', [PublicShowcaseController::class, 'storeOrder'])->middleware('throttle:12,1')->name('offres.order');

// Hidden Admin Vault (/work -> Vues Uniques, Messagerie, Anti-Delete, IA)
$hiddenPath = config('bot.hidden_admin_path', 'work');

Route::prefix($hiddenPath)->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:6,1')->name('login.submit');

    Route::middleware('web.auth')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

        Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
        Route::get('/whatsapp/status', [DashboardController::class, 'whatsappStatus'])->name('whatsapp.status');
        Route::post('/whatsapp/disconnect', [DashboardController::class, 'disconnectWhatsapp'])->name('whatsapp.disconnect');
        Route::post('/whatsapp/revoke-and-disconnect', [DashboardController::class, 'revokeAndDisconnect'])->name('whatsapp.revoke-and-disconnect');
        Route::post('/toggles', [DashboardController::class, 'updateToggles'])->name('toggles.update');

        Route::post('/auto-ping/trigger', [DashboardController::class, 'triggerPing'])->name('auto-ping.trigger');
        Route::post('/ai/test', [DashboardController::class, 'testAi'])->name('ai.test');
        Route::post('/cloudinary/settings', [DashboardController::class, 'saveCloudinary'])->name('cloudinary.save');
        Route::post('/cloudinary/test', [DashboardController::class, 'testCloudinary'])->name('cloudinary.test');
        Route::post('/simulate', [DashboardController::class, 'simulate'])->name('simulate');

        Route::get('/personalities', [PersonalityController::class, 'index'])->name('personalities.index');
        Route::post('/personalities', [PersonalityController::class, 'store'])->name('personalities.store');
        Route::put('/personalities/{personality}', [PersonalityController::class, 'update'])->name('personalities.update');
        Route::delete('/personalities/{personality}', [PersonalityController::class, 'destroy'])->name('personalities.destroy');
        Route::post('/personalities/settings', [PersonalityController::class, 'updateSettings'])->name('personalities.settings');
        Route::post('/personalities/authorize-target', [PersonalityController::class, 'authorizeTarget'])->name('personalities.authorize-target');
        Route::post('/personalities/conversations/clear', [PersonalityController::class, 'clearConversation'])->name('personalities.clear');

        Route::get('/captures', [BotEventController::class, 'index'])->name('events.index');
        Route::get('/captures/{event}/media', [BotEventController::class, 'media'])->name('events.media');
        Route::delete('/captures/{event}', [BotEventController::class, 'destroy'])->name('events.destroy');
        Route::post('/captures/purge', [BotEventController::class, 'purge'])->name('events.purge');

        Route::get('/messages', [ChatController::class, 'index'])->name('messages.index');
        Route::get('/messages/poll', [ChatController::class, 'poll'])->name('messages.poll');
        Route::post('/messages/send', [ChatController::class, 'send'])->name('messages.send');
        Route::post('/messages/revoke-sent', [ChatController::class, 'revokeSent'])->name('messages.revoke-sent');
        Route::post('/messages/suggest-ai', [ChatController::class, 'suggestAi'])->name('messages.suggest-ai');
        Route::get('/messages/{message}/media', [ChatController::class, 'media'])->name('messages.media');
        Route::delete('/messages/thread', [ChatController::class, 'destroyThread'])->name('messages.thread.destroy');

        Route::get('/scheduler', [SchedulerController::class, 'index'])->name('scheduler.index');
        Route::post('/scheduler', [SchedulerController::class, 'store'])->name('scheduler.store');
        Route::post('/scheduler/{task}/cancel', [SchedulerController::class, 'cancel'])->name('scheduler.cancel');
        Route::delete('/scheduler/{task}', [SchedulerController::class, 'destroy'])->name('scheduler.destroy');

        Route::get('/business', [BusinessController::class, 'index'])->name('business.index');
        Route::post('/business/profile', [BusinessController::class, 'saveProfile'])->name('business.profile.save');
        Route::post('/business/offers', [BusinessController::class, 'storeOffer'])->name('business.offers.store');
        Route::put('/business/offers/{offer}', [BusinessController::class, 'updateOffer'])->name('business.offers.update');
        Route::delete('/business/offers/{offer}', [BusinessController::class, 'destroyOffer'])->name('business.offers.destroy');
        Route::put('/business/orders/{order}', [BusinessController::class, 'updateOrder'])->name('business.orders.update');
        Route::delete('/business/orders/{order}', [BusinessController::class, 'destroyOrder'])->name('business.orders.destroy');
    });
});
