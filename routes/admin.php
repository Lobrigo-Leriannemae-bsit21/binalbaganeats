<?php

use App\Enums\RiderDocumentType;
use App\Http\Controllers\Admin\AccountController;
use App\Http\Controllers\Admin\Auth\LoginController as AdminLoginController;
use App\Http\Controllers\Admin\BuyForMeController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DeliveryController;
use App\Http\Controllers\Admin\NotificationController;
use App\Http\Controllers\Admin\OrderController;
use App\Http\Controllers\Admin\PaymentController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\RiderReviewController;
use App\Http\Controllers\Admin\RulesController;
use App\Http\Controllers\Admin\SystemSettingsController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\ZoneController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Administrator portal routes (loaded from bootstrap/app.php, inside the "web" group)
|
| There is deliberately NO register or apply route: administrator accounts are created
| only from the command line (AdminSeeder / admin:set-password).
|--------------------------------------------------------------------------
*/

$documentTypes = array_column(RiderDocumentType::cases(), 'value');

Route::prefix('admin')->name('admin.')->middleware('nostore')->group(function () use ($documentTypes) {

    // Guests only
    Route::middleware('guest')->group(function () {
        Route::get('login', [AdminLoginController::class, 'create'])->name('login');
        Route::post('login', [AdminLoginController::class, 'store'])->name('login.store');
    });

    Route::post('logout', [AdminLoginController::class, 'destroy'])->middleware('auth')->name('logout');

    // Signed in + approved account + administrator role (all checked server-side).
    Route::middleware(['auth', 'approved', 'role:admin'])->group(function () use ($documentTypes) {
        Route::redirect('/', '/admin/dashboard');

        Route::get('dashboard', DashboardController::class)->name('dashboard');

        // People: lists and details (administrator accounts are never reachable here)
        Route::get('users', [UserController::class, 'index'])->defaults('kind', 'all')->name('users.index');
        Route::get('customers', [UserController::class, 'index'])->defaults('kind', 'customer')->name('customers.index');
        Route::get('vendors', [UserController::class, 'index'])->defaults('kind', 'vendor')->name('vendors.index');
        Route::get('riders', [UserController::class, 'index'])->defaults('kind', 'rider')->name('riders.index');
        Route::get('users/{user}', [UserController::class, 'show'])->whereNumber('user')->name('users.show');
        Route::post('users/{user}/{action}', [UserController::class, 'update'])
            ->whereNumber('user')
            ->whereIn('action', ['approve', 'reactivate', 'reject', 'suspend'])
            ->middleware('throttle:60,1')
            ->name('users.status');

        // Rider verification: private files and document decisions
        Route::get('riders/{user}/files/{file}', [RiderReviewController::class, 'file'])
            ->whereNumber('user')
            ->whereIn('file', array_merge(['photo'], $documentTypes))
            ->name('riders.files');
        Route::post('riders/{user}/documents/{type}/{decision}', [RiderReviewController::class, 'review'])
            ->whereNumber('user')
            ->whereIn('type', $documentTypes)
            ->whereIn('decision', ['approve', 'reject'])
            ->middleware('throttle:60,1')
            ->name('riders.documents.review');

        // Orders
        Route::get('orders', [OrderController::class, 'index'])->name('orders.index');
        Route::get('orders/{order}', [OrderController::class, 'show'])->whereNumber('order')->name('orders.show');
        Route::post('orders/{order}/cancel', [OrderController::class, 'cancel'])
            ->whereNumber('order')->middleware('throttle:30,1')->name('orders.cancel');
        Route::post('orders/{order}/flag', [OrderController::class, 'flag'])
            ->whereNumber('order')->middleware('throttle:30,1')->name('orders.flag');

        // Deliveries
        Route::get('deliveries', [DeliveryController::class, 'index'])->name('deliveries.index');
        Route::get('deliveries/{delivery}', [DeliveryController::class, 'show'])->whereNumber('delivery')->name('deliveries.show');
        Route::post('deliveries/{delivery}/assign', [DeliveryController::class, 'assign'])
            ->whereNumber('delivery')->middleware('throttle:30,1')->name('deliveries.assign');
        Route::post('deliveries/{delivery}/release', [DeliveryController::class, 'release'])
            ->whereNumber('delivery')->middleware('throttle:30,1')->name('deliveries.release');

        // Buy-for-Me
        Route::get('buy-for-me', [BuyForMeController::class, 'index'])->name('buyforme.index');
        Route::get('buy-for-me/{buyForMe}', [BuyForMeController::class, 'show'])->whereNumber('buyForMe')->name('buyforme.show');
        Route::get('buy-for-me/{buyForMe}/advance-proof', [BuyForMeController::class, 'advanceProof'])
            ->whereNumber('buyForMe')->name('buyforme.advance.proof');
        Route::get('buy-for-me/{buyForMe}/receipt', [BuyForMeController::class, 'receipt'])
            ->whereNumber('buyForMe')->name('buyforme.receipt');
        Route::post('buy-for-me/{buyForMe}/cancel', [BuyForMeController::class, 'cancel'])
            ->whereNumber('buyForMe')->middleware('throttle:30,1')->name('buyforme.cancel');
        Route::post('buy-for-me/{buyForMe}/expense', [BuyForMeController::class, 'expense'])
            ->whereNumber('buyForMe')->middleware('throttle:30,1')->name('buyforme.expense');
        Route::post('buy-for-me/{buyForMe}/refund-returned', [BuyForMeController::class, 'refundReturned'])
            ->whereNumber('buyForMe')->middleware('throttle:30,1')->name('buyforme.refund');

        // Payments (keyed by the order they belong to)
        Route::get('payments', [PaymentController::class, 'index'])->name('payments.index');
        Route::get('payments/{order}/proof', [PaymentController::class, 'proof'])->whereNumber('order')->name('payments.proof');
        Route::post('payments/{order}/refund-returned', [PaymentController::class, 'refundReturned'])
            ->whereNumber('order')->middleware('throttle:30,1')->name('payments.refund');
        Route::post('payments/{order}/{decision}', [PaymentController::class, 'review'])
            ->whereNumber('order')
            ->whereIn('decision', ['verify', 'reject'])
            ->middleware('throttle:60,1')
            ->name('payments.review');

        // Reports
        Route::redirect('reports', '/admin/reports/sales');
        Route::get('reports/sales', [ReportController::class, 'sales'])->name('reports.sales');
        Route::get('reports/orders', [ReportController::class, 'orders'])->name('reports.orders');
        Route::get('reports/users', [ReportController::class, 'users'])->name('reports.users');
        Route::get('reports/vendors', [ReportController::class, 'vendors'])->name('reports.vendors');
        Route::get('reports/{report}/export', [ReportController::class, 'export'])
            ->whereIn('report', ['sales', 'orders', 'users', 'vendors'])
            ->middleware('throttle:20,1')
            ->name('reports.export');

        // Delivery zones (never deleted, only switched on or off)
        Route::get('zones', [ZoneController::class, 'index'])->name('zones.index');
        Route::get('zones/create', [ZoneController::class, 'create'])->name('zones.create');
        Route::post('zones', [ZoneController::class, 'store'])->middleware('throttle:30,1')->name('zones.store');
        Route::get('zones/{zone}/edit', [ZoneController::class, 'edit'])->whereNumber('zone')->name('zones.edit');
        Route::put('zones/{zone}', [ZoneController::class, 'update'])->whereNumber('zone')->middleware('throttle:30,1')->name('zones.update');
        Route::post('zones/{zone}/{action}', [ZoneController::class, 'toggle'])
            ->whereNumber('zone')
            ->whereIn('action', ['activate', 'deactivate'])
            ->middleware('throttle:30,1')
            ->name('zones.status');

        // Rules and limits (saving needs the administrator's password)
        Route::get('rules', [RulesController::class, 'edit'])->name('rules.edit');
        Route::put('rules', [RulesController::class, 'update'])->middleware('throttle:10,1')->name('rules.update');
        Route::post('rules/reset', [RulesController::class, 'reset'])->middleware('throttle:10,1')->name('rules.reset');

        // Announcements to users
        Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
        Route::post('notifications', [NotificationController::class, 'store'])->middleware('throttle:6,1')->name('notifications.store');

        // System settings (saving needs the administrator's password)
        Route::get('system', [SystemSettingsController::class, 'edit'])->name('system.edit');
        Route::put('system', [SystemSettingsController::class, 'update'])->middleware('throttle:10,1')->name('system.update');

        // Account
        Route::get('profile', [AccountController::class, 'profile'])->name('profile');
        Route::put('profile', [AccountController::class, 'updateProfile'])->name('profile.update');
        Route::get('password', [AccountController::class, 'password'])->name('password');
        Route::put('password', [AccountController::class, 'updatePassword'])->middleware('throttle:6,1')->name('password.update');
        Route::get('settings', [AccountController::class, 'settings'])->name('settings');
    });
});