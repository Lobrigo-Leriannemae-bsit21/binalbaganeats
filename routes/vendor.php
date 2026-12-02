<?php

use App\Http\Controllers\Vendor\AccountController;
use App\Http\Controllers\Vendor\ApplicationController;
use App\Http\Controllers\Vendor\Auth\LoginController as VendorLoginController;
use App\Http\Controllers\Vendor\CategoryController;
use App\Http\Controllers\Vendor\DashboardController;
use App\Http\Controllers\Vendor\MenuController;
use App\Http\Controllers\Vendor\NotificationController;
use App\Http\Controllers\Vendor\OrderController;
use App\Http\Controllers\Vendor\StoreController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Vendor portal routes (loaded from bootstrap/app.php, inside the "web" group)
|--------------------------------------------------------------------------
*/

Route::prefix('vendor')->name('vendor.')->middleware('nostore')->group(function () {

    // Guests only
    Route::middleware('guest')->group(function () {
        Route::get('login', [VendorLoginController::class, 'create'])->name('login');
        Route::post('login', [VendorLoginController::class, 'store'])->name('login.store');

        Route::get('apply', [ApplicationController::class, 'create'])->name('apply');
        Route::post('apply', [ApplicationController::class, 'store'])->middleware('throttle:5,1')->name('apply.store');
    });

    Route::post('logout', [VendorLoginController::class, 'destroy'])->middleware('auth')->name('logout');

    // Signed in + approved account + vendor role + a store profile (all checked server-side).
    // Nothing below takes a vendor id from the browser: every query uses the signed-in vendor.
    Route::middleware(['auth', 'approved', 'role:vendor', 'vendor.has-store'])->group(function () {
        Route::redirect('/', '/vendor/dashboard');

        Route::get('dashboard', DashboardController::class)->name('dashboard');

        // Orders (an order id that is not yours is always a 404)
        Route::get('orders', [OrderController::class, 'index'])->name('orders.index');
        Route::get('orders/{order}', [OrderController::class, 'show'])->whereNumber('order')->name('orders.show');
        Route::get('orders/{order}/payment-proof', [OrderController::class, 'paymentProof'])
            ->whereNumber('order')->name('orders.payment.proof');
        Route::post('orders/{order}/payment/verify', [OrderController::class, 'verifyPayment'])
            ->whereNumber('order')->middleware('throttle:60,1')->name('orders.payment.verify');
        Route::post('orders/{order}/payment/reject', [OrderController::class, 'rejectPayment'])
            ->whereNumber('order')->middleware('throttle:60,1')->name('orders.payment.reject');
        Route::post('orders/{order}/{action}', [OrderController::class, 'advance'])
            ->whereNumber('order')
            ->whereIn('action', ['accept', 'decline', 'prepare', 'ready'])
            ->middleware('throttle:60,1')
            ->name('orders.advance');

        // My Store
        Route::get('store', [StoreController::class, 'edit'])->name('store.edit');
        Route::put('store', [StoreController::class, 'update'])->name('store.update');
        Route::post('store/image', [StoreController::class, 'updateImage'])->middleware('throttle:20,1')->name('store.image');
        Route::delete('store/image', [StoreController::class, 'destroyImage'])->name('store.image.destroy');
        Route::put('store/payment', [StoreController::class, 'updatePayment'])->name('store.payment');
        Route::patch('store/availability', [StoreController::class, 'updateAvailability'])->name('store.availability');

        // Menu (an item id that is not yours is always a 404)
        Route::get('menu', [MenuController::class, 'index'])->name('menu.index');
        Route::get('menu/create', [MenuController::class, 'create'])->name('menu.create');
        Route::post('menu', [MenuController::class, 'store'])->middleware('throttle:30,1')->name('menu.store');
        Route::get('menu/{menuItem}/edit', [MenuController::class, 'edit'])->whereNumber('menuItem')->name('menu.edit');
        Route::put('menu/{menuItem}', [MenuController::class, 'update'])->whereNumber('menuItem')->middleware('throttle:30,1')->name('menu.update');
        Route::patch('menu/{menuItem}/availability', [MenuController::class, 'availability'])->whereNumber('menuItem')->name('menu.availability');
        Route::delete('menu/{menuItem}', [MenuController::class, 'destroy'])->whereNumber('menuItem')->name('menu.destroy');

        // Menu categories
        Route::get('categories', [CategoryController::class, 'index'])->name('categories.index');
        Route::put('categories', [CategoryController::class, 'rename'])->name('categories.rename');

        // Notifications (only the vendor's own)
        Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
        Route::post('notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
        Route::post('notifications/{notification}/read', [NotificationController::class, 'read'])
            ->whereUuid('notification')->name('notifications.read');
        Route::delete('notifications/{notification}', [NotificationController::class, 'destroy'])
            ->whereUuid('notification')->name('notifications.destroy');
        Route::delete('notifications', [NotificationController::class, 'destroyAll'])->name('notifications.destroy-all');

        // Account
        Route::get('account/profile', [AccountController::class, 'profile'])->name('account.profile');
        Route::put('account/profile', [AccountController::class, 'updateProfile'])->name('account.profile.update');
        Route::get('account/password', [AccountController::class, 'password'])->name('account.password');
        Route::put('account/password', [AccountController::class, 'updatePassword'])->middleware('throttle:6,1')->name('account.password.update');
        Route::get('account/settings', [AccountController::class, 'settings'])->name('account.settings');
    });
});