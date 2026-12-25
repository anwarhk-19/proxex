<?php

use App\Ads\AdPicker;
use App\Http\Controllers\AccountController;
use App\Http\Controllers\AdController;
use App\Http\Controllers\Admin;
use App\Http\Controllers\Auth\InvitationController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Customer\FileController;
use App\Http\Controllers\Customer\LiveController;
use App\Http\Controllers\Customer\PrintController;
use App\Http\Controllers\Customer\ScanController;
use App\Http\Controllers\DashboardController;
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

// Without sessions, which need Redis.
Route::get('up/deletions', DeletionHealthController::class)->withoutMiddleware('web')->middleware('throttle:30,1')->name('health.deletions');

// Printed on posters: this address must never change.
Route::get('p/{token}', ScanController::class)
    ->where('token', '[A-Za-z0-9_-]{22}')->middleware('throttle:scans')->name('customer.scan');

Route::get('print/finished', fn (AdPicker $ads) => Inertia::render('Customer/Left', ['ad' => $ads->pick(null)]))
    ->middleware('google-ads')->name('customer.left');

// {printSession} is checked against the browser's cookie. See EnterPrintSession.
Route::middleware('print-session')->prefix('print/{printSession}')->name('customer.')->scopeBindings()->group(function () {
    Route::get('/', [PrintController::class, 'show'])->name('show');
    Route::post('order', [PrintController::class, 'submit'])->middleware('throttle:20,1')->name('submit');
    Route::delete('/', [PrintController::class, 'leave'])->name('leave');
    Route::post('live', LiveController::class)->middleware('throttle:60,1')->name('live');

    Route::controller(FileController::class)->prefix('files')->name('files.')->group(function () {
        Route::post('/', 'store')->middleware('throttle:uploads')->name('store');
        Route::put('{file}', 'update')->name('update');
        Route::delete('{file}', 'destroy')->name('destroy');
        Route::get('{file}/preview', 'preview')->middleware('throttle:120,1')->name('preview');
        Route::get('{file}/content', 'content')->middleware('signed:relative')->name('content');
    });
});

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
        Route::get('audit-log', Admin\AuditLogController::class)->name('audit-log');
        Route::get('settings', [Admin\SettingsController::class, 'edit'])->name('settings.edit');
        Route::put('settings', [Admin\SettingsController::class, 'update'])->name('settings.update');
        Route::get('ads', [Admin\AdController::class, 'index'])->name('ads.index');
        Route::post('ads', [Admin\AdController::class, 'store'])->name('ads.store');
        Route::put('ads/networks', [Admin\AdController::class, 'updateNetworks'])->name('ads.networks');
        Route::put('ads/{ad}', [Admin\AdController::class, 'update'])->name('ads.update');
        Route::get('subscriptions', [Admin\SubscriptionController::class, 'index'])->name('subscriptions.index');
        Route::post('plans', [Admin\SubscriptionController::class, 'storePlan'])->name('plans.store');
        Route::put('plans/{plan}', [Admin\SubscriptionController::class, 'updatePlan'])->name('plans.update');
        Route::get('privacy', [Admin\PrivacyController::class, 'edit'])->name('privacy.edit');
        Route::put('privacy', [Admin\PrivacyController::class, 'update'])->name('privacy.update');
        Route::get('deletions', [Admin\DeletionController::class, 'index'])->name('deletions.index');
        Route::post('deletions/{file}/retry', [Admin\DeletionController::class, 'retry'])->middleware('throttle:60,1')->name('deletions.retry');

        Route::controller(Admin\ShopController::class)->prefix('shops')->name('shops.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('create', 'create')->name('create');
            Route::post('/', 'store')->name('store');

            Route::middleware('admin-shop')->prefix('{shop}')->group(function () {
                Route::get('/', 'show')->name('show');
                Route::put('/', 'update')->name('update');
                Route::post('activate', 'activate')->name('activate');
                Route::post('suspend', 'suspend')->name('suspend');
                Route::post('invitation', 'resendInvitation')->middleware('throttle:invitations')->name('invitation');

                Route::controller(Admin\SubscriptionController::class)->prefix('subscription')->name('subscription.')->group(function () {
                    Route::post('/', 'start')->name('start');
                    Route::put('/', 'changePlan')->name('change');
                    Route::post('renew', 'renew')->name('renew');
                    Route::delete('/', 'cancel')->name('cancel');
                });

                Route::controller(Admin\BranchController::class)->prefix('branches')->name('branches.')->group(function () {
                    Route::post('/', 'store')->name('store');
                    Route::put('{branch}', 'update')->name('update');
                    Route::put('{branch}/active', 'setActive')->name('active');
                    Route::put('{branch}/primary', 'makePrimary')->name('primary');
                });
            });
        });
    });

    // Everything under this prefix runs inside the shop's context. See EnterShop.
    Route::middleware('shop')->prefix('shops/{shop}')->name('shop.')->group(function () {
        Route::get('/', Shop\HomeController::class)->name('home');

        Route::controller(Shop\OrderController::class)->prefix('orders')->name('orders.')->scopeBindings()->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('{order}', 'show')->name('show');
            Route::post('{order}/accept', 'accept')->name('accept');
            Route::post('{order}/cancel', 'cancel')->name('cancel');
            Route::post('{order}/print', 'startPrinting')->name('print');
            Route::post('{order}/print/result', 'recordResult')->name('result');
            Route::get('{order}/files/{file}/open', 'open')->middleware('throttle:300,1')->name('files.open');
            Route::get('{order}/files/{file}/content', 'content')->middleware('signed:relative')->name('files.content');
        });

        Route::controller(Shop\PaymentController::class)->prefix('orders/{order}/payments')->name('payments.')->scopeBindings()->group(function () {
            Route::post('/', 'store')->name('store');
            Route::post('{payment}/refund', 'refund')->name('refund');
        });

        Route::controller(Shop\ProfileController::class)->prefix('profile')->name('profile.')->group(function () {
            Route::get('/', 'edit')->name('edit');
            Route::put('/', 'update')->name('update');
            Route::post('logo', 'storeLogo')->middleware('throttle:20,1')->name('logo.store');
            Route::delete('logo', 'destroyLogo')->name('logo.destroy');
        });

        Route::controller(Shop\PrinterController::class)->prefix('printers')->name('printers.')->scopeBindings()->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::put('{printer}', 'update')->name('update');
            Route::delete('{printer}', 'destroy')->name('destroy');
        });

        Route::get('pricing', [Shop\PricingController::class, 'edit'])->name('pricing.edit');
        Route::put('pricing', [Shop\PricingController::class, 'update'])->name('pricing.update');

        Route::controller(Shop\QrCodeController::class)->prefix('qr-codes')->name('qr-codes.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::delete('{code}', 'destroy')->name('destroy');
            Route::get('{code}/poster', 'poster')->name('poster');
            Route::get('{code}/download/{format}', 'download')->whereIn('format', ['png', 'svg'])->name('download');
        });

        Route::controller(Shop\EmployeeController::class)->prefix('employees')->name('employees.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->middleware('throttle:invitations')->name('store');
            Route::put('{employee}', 'update')->name('update');
            Route::put('{employee}/active', 'setActive')->name('active');
            Route::post('{employee}/invitation', 'resendInvitation')->middleware('throttle:invitations')->name('invitation');
        });
    });
});
