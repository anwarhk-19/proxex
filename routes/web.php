<?php

use App\Ads\AdPicker;
use App\Http\Controllers\AdController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Customer\FileController;
use App\Http\Controllers\Customer\PrintController;
use App\Http\Controllers\Customer\ScanController;
use App\Http\Controllers\DeletionHealthController;
use App\Http\Controllers\PrivacyPageController;
use App\Http\Controllers\Shop;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', fn () => Inertia::render('Home'))->middleware('google-ads')->name('home');
Route::get('privacy', PrivacyPageController::class)->name('privacy');

Route::controller(AdController::class)->group(function () {
    Route::post('ads/{ad}/view', 'view')->middleware('throttle:60,1')->name('ads.view');
    Route::get('ads/{ad}/open', 'open')->middleware('throttle:30,1')->name('ads.open');
    // No cookies or session here: an ad network's code runs in this one.
    Route::get('ads/{ad}/frame', 'frame')->withoutMiddleware('web')->name('ads.frame');
    Route::get('ads.txt', 'sellers')->withoutMiddleware('web')->name('ads.sellers');
});

// Without sessions, so it still answers when they fail.
Route::get('up/deletions', DeletionHealthController::class)->withoutMiddleware('web')->middleware('throttle:30,1')->name('health.deletions');

/*
| Customers
*/

// Printed on posters: this address must never change.
Route::get('p/{token}', ScanController::class)
    ->where('token', '[A-Za-z0-9_-]{22}')->middleware('throttle:scans')->name('customer.scan');
Route::get('print/finished', fn (AdPicker $ads) => Inertia::render('Customer/Left', ['ad' => $ads->pick()]))
    ->middleware('google-ads')->name('customer.left');

// {printSession} is checked against the browser's cookie. See EnterPrintSession.
Route::middleware('print-session')->prefix('print/{printSession}')->name('customer.')->scopeBindings()->group(function () {
    Route::get('/', [PrintController::class, 'show'])->name('show');
    Route::post('order', [PrintController::class, 'submit'])->middleware('throttle:20,1')->name('submit');
    Route::delete('/', [PrintController::class, 'leave'])->name('leave');

    Route::controller(FileController::class)->prefix('files')->name('files.')->group(function () {
        Route::post('/', 'store')->middleware('throttle:uploads')->name('store');
        Route::put('{file}', 'update')->name('update');
        Route::delete('{file}', 'destroy')->name('destroy');
        Route::get('{file}/preview', 'preview')->middleware('throttle:120,1')->name('preview');
        Route::get('{file}/content', 'content')->middleware('signed:relative')->name('content');
    });
});

/*
| The shop
*/

Route::middleware('guest')->group(function () {
    Route::get('login', [LoginController::class, 'create'])->name('login');
    Route::post('login', [LoginController::class, 'store'])->name('login.store');
    Route::get('forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
    Route::get('reset-password/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
    Route::middleware('throttle:password-links')->group(function () {
        Route::post('forgot-password', [PasswordResetController::class, 'send'])->name('password.email');
        Route::post('reset-password', [PasswordResetController::class, 'update'])->name('password.update');
    });
});

Route::middleware('signed-in')->group(function () {
    Route::post('logout', [LoginController::class, 'destroy'])->name('logout');

    // Everything here runs inside the person's own shop. See EnterShop.
    Route::middleware('shop')->name('shop.')->group(function () {
        Route::controller(Shop\OrderController::class)->prefix('orders')->name('orders.')->scopeBindings()->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('{order}', 'show')->name('show');
            Route::post('{order}/print', 'startPrinting')->name('print');
            Route::post('{order}/printed', 'finish')->name('finish');
            Route::post('{order}/cancel', 'cancel')->name('cancel');
            Route::get('{order}/files/{file}/open', 'open')->middleware('throttle:300,1')->name('files.open');
            Route::get('{order}/files/{file}/content', 'content')->middleware('signed:relative')->name('files.content');
        });

        Route::controller(Shop\QrCodeController::class)->prefix('qr-code')->name('qr-code.')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::post('/', 'replace')->name('replace');
            Route::get('poster', 'poster')->name('poster');
            Route::get('download', 'download')->name('download');
        });

        Route::controller(Shop\AdController::class)->prefix('settings/ads')->name('ads.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::put('networks', 'updateNetworks')->name('networks');
            Route::put('{ad}', 'update')->name('update');
        });

        Route::controller(Shop\SettingsController::class)->prefix('settings')->name('settings.')->group(function () {
            Route::get('/', 'edit')->name('edit');
            Route::put('/', 'update')->name('update');
            Route::put('deletion', 'updateDeletion')->name('deletion');
            Route::put('password', 'updatePassword')->middleware('throttle:6,1')->name('password');
        });
    });
});
