<?php

declare(strict_types=1);

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\PasswordResetOtpController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\Auth\SupplierAuthController;
use App\Http\Middleware\SetLocaleFromUrl;
use Illuminate\Support\Facades\Route;

$registerGuestAuthGetRoutes = function (bool $named): void {
    $add = function (string $uri, array $action, ?string $routeName = null) use ($named) {
        $route = Route::get($uri, $action);
        if ($named && $routeName) {
            $route->name($routeName);
        }

        return $route;
    };

    $add('register', [RegisteredUserController::class, 'create'], 'register');
    $add('login', [AuthenticatedSessionController::class, 'create'], 'login');
    $add('supplier/register', [SupplierAuthController::class, 'showRegister'], 'supplier.register');
    $add('supplier/login', [SupplierAuthController::class, 'showLogin'], 'supplier.login');
    $add('forgot-password', [PasswordResetOtpController::class, 'create'], 'password.request');
};

Route::middleware('guest')->group(function () use ($registerGuestAuthGetRoutes) {
    // Default English Auth GET pages
    $registerGuestAuthGetRoutes(true);

    // Localized Auth GET pages (/ar/login, /fr/login, /ar/supplier/login, etc.)
    Route::prefix('{locale}')
        ->where(['locale' => 'ar|fr'])
        ->middleware(SetLocaleFromUrl::class)
        ->group(function () use ($registerGuestAuthGetRoutes) {
            $registerGuestAuthGetRoutes(false);
        });

    // Customer Registration & Sign In POST endpoints
    Route::post('register/send-otp', [RegisteredUserController::class, 'sendOtp'])
        ->middleware('throttle:10,1')
        ->name('register.send-otp');

    Route::post('register', [RegisteredUserController::class, 'store']);
    Route::post('login', [AuthenticatedSessionController::class, 'store']);

    // Dedicated Supplier Registration & Sign In POST endpoints
    Route::post('supplier/register/send-otp', [SupplierAuthController::class, 'sendOtp'])
        ->middleware('throttle:10,1')
        ->name('supplier.register.send-otp');

    Route::post('supplier/register', [SupplierAuthController::class, 'register']);
    Route::post('supplier/login', [SupplierAuthController::class, 'login']);

    // Forgot Password OTP POST endpoints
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
