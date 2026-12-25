<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Admin;
use App\Http\Controllers\Auth\InvitationController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Shop;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', fn () => Inertia::render('Home'))->name('home');

Route::middleware('guest')->group(function () {
    Route::get('login', [LoginController::class, 'create'])->name('login');
    Route::post('login', [LoginController::class, 'store'])->name('login.store');

    Route::get('forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
    Route::get('reset-password/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
    Route::get('invitation/{token}', [InvitationController::class, 'show'])->name('invitation.show');

    Route::middleware('throttle:password-links')->group(function () {
        Route::post('forgot-password', [PasswordResetController::class, 'send'])->name('password.email');
        Route::post('reset-password', [PasswordResetController::class, 'update'])->name('password.update');
        Route::post('invitation', [InvitationController::class, 'accept'])->name('invitation.accept');
    });
});

Route::middleware('signed-in')->group(function () {
    Route::post('logout', [LoginController::class, 'destroy'])->name('logout');
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    Route::get('account', [AccountController::class, 'edit'])->name('account.edit');
    Route::put('account', [AccountController::class, 'update'])->name('account.update');
    Route::put('account/password', [AccountController::class, 'updatePassword'])
        ->middleware('throttle:6,1')->name('account.password');

    Route::middleware('master-admin')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/', Admin\HomeController::class)->name('home');
    });

    // Everything under this prefix runs inside the shop's context. See EnterShop.
    Route::middleware('shop')->prefix('shops/{shop}')->name('shop.')->group(function () {
        Route::get('/', Shop\HomeController::class)->name('home');

        Route::controller(Shop\EmployeeController::class)->prefix('employees')->name('employees.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->middleware('throttle:invitations')->name('store');
            Route::put('{employee}', 'update')->name('update');
            Route::put('{employee}/active', 'setActive')->name('active');
            Route::post('{employee}/invitation', 'resendInvitation')->middleware('throttle:invitations')->name('invitation');
        });
    });
});
