<?php

use App\Http\Controllers\Api\AuditLogController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\MenuController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\PaymentWebhookController;
use App\Http\Controllers\Api\RegisterController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\UserController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\StaffWalletController;

Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1');
Route::post('/register', [RegisterController::class, 'store'])->middleware('throttle:5,1');

// Password reset
Route::post('/password/forgot', [AuthController::class, 'forgotPassword'])->middleware('throttle:3,1');
Route::post('/password/reset', [AuthController::class, 'resetPassword'])->middleware('throttle:3,1');

Route::get('/menu', [MenuController::class, 'index']);

// Called by the payment gateway. No token: it is protected by the HMAC signature instead.
Route::post('/webhooks/mock-gcash', [PaymentWebhookController::class, 'mockGcash'])
    ->middleware('throttle:60,1');

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/password/change', [AuthController::class, 'changePassword'])->middleware('throttle:10,1');

    Route::get('/orders', [OrderController::class, 'index']);
    Route::post('/orders', [OrderController::class, 'store'])->middleware('throttle:20,1');
    Route::get('/orders/{order}', [OrderController::class, 'show'])->whereNumber('order');
    Route::delete('/orders/{order}', [OrderController::class, 'destroy'])
        ->whereNumber('order')
        ->middleware('throttle:30,1');

    Route::middleware('role:staff,admin')->group(function () {
        Route::get('/staff/menu', [MenuController::class, 'staffIndex']);
        Route::get('/staff/orders', [OrderController::class, 'staffIndex']);
        Route::post('/staff/claim', [OrderController::class, 'claim'])->middleware('throttle:30,1');
        Route::patch('/staff/orders/{order}/status', [OrderController::class, 'updateStatus'])
            ->whereNumber('order')
            ->middleware('throttle:60,1');

            Route::delete('/staff/menu/{item}', [MenuController::class, 'destroy'])
            ->whereNumber('item')
            ->middleware('throttle:10,1');

            Route::get('/claims/{code}/verify', [OrderController::class, 'verifyClaim'])
    ->middleware('throttle:30,1');
            Route::get('/staff/students', [StaffWalletController::class, 'search'])
    ->middleware('throttle:60,1');

Route::post('/staff/students/{user}/topup', [StaffWalletController::class, 'topup'])
    ->whereNumber('user')
    ->middleware('throttle:20,1');

        Route::patch('/staff/menu/{item}/restock', [MenuController::class, 'restock'])
        ->whereNumber('item')
        ->middleware('throttle:30,1');

    Route::patch('/staff/menu/{item}', [MenuController::class, 'update'])
        ->whereNumber('item')
        ->middleware('throttle:20,1');

    Route::post('/staff/menu', [MenuController::class, 'store'])->middleware('throttle:20,1');  

        Route::get('/reports', [ReportController::class, 'index']);
    });

    Route::middleware('role:admin')->group(function () {
        Route::get('/audit-log', [AuditLogController::class, 'index']);

        // User management
        Route::get('/admin/users', [UserController::class, 'index'])->middleware('throttle:30,1');
        Route::post('/admin/users', [UserController::class, 'store'])->middleware('throttle:10,1');
        Route::patch('/admin/users/{user}', [UserController::class, 'update'])->whereNumber('user')->middleware('throttle:20,1');
        Route::post('/admin/users/{user}/reset-password', [UserController::class, 'resetPassword'])->whereNumber('user')->middleware('throttle:5,1');
        Route::delete('/admin/users/{user}', [UserController::class, 'destroy'])->whereNumber('user')->middleware('throttle:5,1');
    });
    Route::get('/audit-log/verify', [AuditLogController::class, 'verify']);
});