<?php

use App\Http\Controllers\Api\HealthController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\InquiryController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\WholesalerController;
use Illuminate\Support\Facades\Route;

// Public lightweight keep-alive endpoints for Render Auto-Ping
Route::get('/ping', [HealthController::class, 'ping'])->name('ping');
Route::get('/health', [HealthController::class, 'health'])->name('health');

// Authentication routes
Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:6,1')->name('login.submit');

// Protected web interface
Route::middleware('web.auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/whatsapp/status', [DashboardController::class, 'whatsappStatus'])->name('whatsapp.status');
    Route::post('/whatsapp/disconnect', [DashboardController::class, 'disconnectWhatsapp'])->name('whatsapp.disconnect');
    Route::get('/guide-pdf', [DashboardController::class, 'downloadGuidePdf'])->name('guide.pdf');

    Route::post('/auto-ping/trigger', [DashboardController::class, 'triggerPing'])->name('auto-ping.trigger');
    Route::post('/nvidia/test', [DashboardController::class, 'testNvidia'])->name('nvidia.test');
    Route::post('/simulate', [DashboardController::class, 'simulate'])->name('simulate');

    Route::get('/products', [ProductController::class, 'index'])->name('products.index');
    Route::post('/products', [ProductController::class, 'store'])->name('products.store');
    Route::put('/products/{product}', [ProductController::class, 'update'])->name('products.update');
    Route::post('/products/{product}/adjust', [ProductController::class, 'adjustStock'])->name('products.adjust');
    Route::delete('/products/{product}', [ProductController::class, 'destroy'])->name('products.destroy');

    Route::get('/wholesalers', [WholesalerController::class, 'index'])->name('wholesalers.index');
    Route::post('/wholesalers', [WholesalerController::class, 'store'])->name('wholesalers.store');
    Route::delete('/wholesalers/{wholesaler}', [WholesalerController::class, 'destroy'])->name('wholesalers.destroy');

    Route::get('/inquiries', [InquiryController::class, 'index'])->name('inquiries.index');
});
