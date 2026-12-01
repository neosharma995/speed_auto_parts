<?php

declare(strict_types=1);

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\PasswordResetOtpController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\Auth\SupplierAuthController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    // Customer Registration & Sign In
    Route::get('register', [RegisteredUserController::class, 'create'])
        ->name('register');

    Route::post('register/send-otp', [RegisteredUserController::class, 'sendOtp'])
        ->middleware('throttle:10,1')
        ->name('register.send-otp');

    Route::post('register', [RegisteredUserController::class, 'store']);

    Route::get('login', [AuthenticatedSessionController::class, 'create'])
        ->name('login');

    Route::post('login', [AuthenticatedSessionController::class, 'store']);

    // Dedicated Supplier Registration & Sign In
    Route::get('supplier/register', [SupplierAuthController::class, 'showRegister'])
        ->name('supplier.register');

    Route::post('supplier/register/send-otp', [SupplierAuthController::class, 'sendOtp'])
        ->middleware('throttle:10,1')
        ->name('supplier.register.send-otp');

    Route::post('supplier/register', [SupplierAuthController::class, 'register']);

    Route::get('supplier/login', [SupplierAuthController::class, 'showLogin'])
        ->name('supplier.login');

    Route::post('supplier/login', [SupplierAuthController::class, 'login']);

    Route::get('forgot-password', [PasswordResetOtpController::class, 'create'])
        ->name('password.request');

    Route::post('forgot-password', [PasswordResetOtpController::class, 'sendOtp'])
        ->middleware('throttle:10,1')
        ->name('password.email');

    Route::post('forgot-password/reset', [PasswordResetOtpController::class, 'reset'])
        ->middleware('throttle:10,1')
        ->name('password.otp-reset');
});

Route::middleware('auth')->group(function () {
    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])
        ->name('logout');
});
