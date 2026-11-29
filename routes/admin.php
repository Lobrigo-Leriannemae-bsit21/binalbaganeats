<?php

use App\Http\Controllers\Admin\AccountController;
use App\Http\Controllers\Admin\Auth\LoginController as AdminLoginController;
use App\Http\Controllers\Admin\DashboardController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Administrator portal routes (loaded from bootstrap/app.php, inside the "web" group)
|
| There is deliberately NO register or apply route: administrator accounts are created
| only from the command line (AdminSeeder / admin:set-password).
|--------------------------------------------------------------------------
*/

Route::prefix('admin')->name('admin.')->middleware('nostore')->group(function () {

    // Guests only
    Route::middleware('guest')->group(function () {
        Route::get('login', [AdminLoginController::class, 'create'])->name('login');
        Route::post('login', [AdminLoginController::class, 'store'])->name('login.store');
    });

    Route::post('logout', [AdminLoginController::class, 'destroy'])->middleware('auth')->name('logout');

    // Signed in + approved account + administrator role (all checked server-side).
    Route::middleware(['auth', 'approved', 'role:admin'])->group(function () {
        Route::redirect('/', '/admin/dashboard');

        Route::get('dashboard', DashboardController::class)->name('dashboard');

        // Account
        Route::get('profile', [AccountController::class, 'profile'])->name('profile');
        Route::put('profile', [AccountController::class, 'updateProfile'])->name('profile.update');
        Route::get('password', [AccountController::class, 'password'])->name('password');
        Route::put('password', [AccountController::class, 'updatePassword'])->middleware('throttle:6,1')->name('password.update');
        Route::get('settings', [AccountController::class, 'settings'])->name('settings');
    });
});