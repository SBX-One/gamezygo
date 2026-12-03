<?php

use App\Http\Controllers\Api\V1\User\Payment\PaymentController;
use App\Http\Controllers\Api\V1\User\Payment\PaymentWebhookController;
use Illuminate\Support\Facades\Route;

require __DIR__.'/auth.php';
require __DIR__.'/user.php';
require __DIR__.'/admin.php';

// Public Midtrans Webhook Notification
Route::match(['get', 'post'], 'payments/webhook', [PaymentWebhookController::class, 'handleWebhook'])->name('payments.webhook');

// Ensure user payments status route is always reachable
Route::middleware(['auth:api,sanctum', 'user.not_banned'])->prefix('user')->group(function () {
    Route::get('payments/{reference}/status', [PaymentController::class, 'status']);
});
