<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\MenuController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\PaymentWebhookController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\AuditLogController;


Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1');
Route::get('/menu', [MenuController::class, 'index']);

// Called by the payment gateway. No token: it is protected by the HMAC signature instead.
Route::post('/webhooks/mock-gcash', [PaymentWebhookController::class, 'mockGcash'])
    ->middleware('throttle:60,1');

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);

    Route::get('/orders', [OrderController::class, 'index']);
    Route::post('/orders', [OrderController::class, 'store'])->middleware('throttle:20,1');
    Route::get('/orders/{order}', [OrderController::class, 'show'])->whereNumber('order');

    Route::middleware('role:staff,admin')->group(function () {
        Route::get('/staff/orders', [OrderController::class, 'staffIndex']);
        Route::post('/staff/claim', [OrderController::class, 'claim'])->middleware('throttle:30,1');
    });

    Route::middleware('auth:sanctum')->group(function () {
    Route::get('/reports', [ReportController::class, 'index']);
    Route::get('/audit-log', [AuditLogController::class, 'index']);
});
});