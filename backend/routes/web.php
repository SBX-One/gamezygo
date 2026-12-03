<?php

use App\Http\Controllers\Api\V1\User\Payment\PaymentWebhookController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// Fallback webhook route for requests hitting root /payments/webhook directly
Route::match(['get', 'post'], 'payments/webhook', [PaymentWebhookController::class, 'handleWebhook']);
