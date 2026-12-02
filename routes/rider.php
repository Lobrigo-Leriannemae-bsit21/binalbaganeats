<?php

use App\Enums\RiderDocumentType;
use App\Http\Controllers\Rider\AccountController;
use App\Http\Controllers\Rider\ApplicationController;
use App\Http\Controllers\Rider\Auth\LoginController as RiderLoginController;
use App\Http\Controllers\Rider\BuyForMeController;
use App\Http\Controllers\Rider\DashboardController;
use App\Http\Controllers\Rider\DeliveryController;
use App\Http\Controllers\Rider\HistoryController;
use App\Http\Controllers\Rider\NotificationController;
use App\Http\Controllers\Rider\ProfileController;
use App\Http\Controllers\Rider\VerificationController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Rider portal routes (loaded from bootstrap/app.php, inside the "web" group)
|--------------------------------------------------------------------------
*/

$documentTypes = array_column(RiderDocumentType::cases(), 'value');

Route::prefix('rider')->name('rider.')->group(function () use ($documentTypes) {

    // Guests only
    Route::middleware('guest')->group(function () {
        Route::get('login', [RiderLoginController::class, 'create'])->name('login');
        Route::post('login', [RiderLoginController::class, 'store'])->name('login.store');

        Route::get('apply', [ApplicationController::class, 'create'])->name('apply');
        Route::post('apply', [ApplicationController::class, 'store'])->middleware('throttle:5,1')->name('apply.store');
    });

    Route::post('logout', [RiderLoginController::class, 'destroy'])->middleware('auth')->name('logout');

    // Signed in + approved account + rider role (all checked server-side).
    // Nothing below takes a rider id from the browser: every query uses the signed-in rider.
    Route::middleware(['auth', 'approved', 'role:rider'])->group(function () use ($documentTypes) {
        Route::redirect('/', '/rider/dashboard');

        Route::get('dashboard', DashboardController::class)->name('dashboard');

        // Deliveries (a delivery that is not yours is always a 404 to look at)
        Route::get('deliveries', [DeliveryController::class, 'index'])->name('deliveries.index');
        Route::get('deliveries/{delivery}', [DeliveryController::class, 'show'])->whereNumber('delivery')->name('deliveries.show');
        Route::get('deliveries/{delivery}/completed', [DeliveryController::class, 'completed'])->whereNumber('delivery')->name('deliveries.completed');
        Route::post('deliveries/{delivery}/{action}', [DeliveryController::class, 'act'])
            ->whereNumber('delivery')
            ->whereIn('action', ['accept', 'release', 'pickup', 'start', 'complete'])
            ->middleware('throttle:60,1')
            ->name('deliveries.act');

        // Buy-for-Me (a request that is not yours is always a 404 to look at)
        Route::get('buy-for-me', [BuyForMeController::class, 'index'])->name('buyforme.index');
        Route::get('buy-for-me/{buyForMe}', [BuyForMeController::class, 'show'])->whereNumber('buyForMe')->name('buyforme.show');
        Route::get('buy-for-me/{buyForMe}/advance-proof', [BuyForMeController::class, 'advanceProof'])
            ->whereNumber('buyForMe')->name('buyforme.advance.proof');
        Route::get('buy-for-me/{buyForMe}/receipt', [BuyForMeController::class, 'receipt'])
            ->whereNumber('buyForMe')->name('buyforme.receipt');
        Route::post('buy-for-me/{buyForMe}/{action}', [BuyForMeController::class, 'act'])
            ->whereNumber('buyForMe')
            ->whereIn('action', ['accept', 'estimate', 'confirm-advance', 'reject-advance', 'purchase', 'deliver'])
            ->middleware('throttle:60,1')
            ->name('buyforme.act');

        Route::get('history', [HistoryController::class, 'index'])->name('history');

        // Notifications (only the rider's own)
        Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
        Route::post('notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
        Route::post('notifications/{notification}/read', [NotificationController::class, 'read'])
            ->whereUuid('notification')->name('notifications.read');
        Route::delete('notifications/{notification}', [NotificationController::class, 'destroy'])
            ->whereUuid('notification')->name('notifications.destroy');
        Route::delete('notifications', [NotificationController::class, 'destroyAll'])->name('notifications.destroy-all');

        // Verification (details and documents; files are private and only the rider can open their own)
        Route::get('verification', [VerificationController::class, 'show'])->name('verification.show');
        Route::put('verification/vehicle', [VerificationController::class, 'updateVehicle'])
            ->middleware('throttle:20,1')->name('verification.vehicle');
        Route::post('verification/documents/{type}', [VerificationController::class, 'replaceDocument'])
            ->whereIn('type', $documentTypes)->middleware('throttle:20,1')->name('verification.document');
        Route::get('files/{file}', [VerificationController::class, 'file'])
            ->whereIn('file', array_merge(['photo'], $documentTypes))->name('files.show');

        // Profile
        Route::get('profile', [ProfileController::class, 'edit'])->name('profile');
        Route::put('profile', [ProfileController::class, 'update'])->name('profile.update');
        Route::post('profile/photo', [ProfileController::class, 'updatePhoto'])->middleware('throttle:20,1')->name('profile.photo');
        Route::put('profile/barangays', [ProfileController::class, 'updateZones'])->name('profile.zones');
        Route::put('profile/gcash', [ProfileController::class, 'updateGcash'])->name('profile.gcash');

        // Account
        Route::get('password', [AccountController::class, 'password'])->name('password');
        Route::put('password', [AccountController::class, 'updatePassword'])->middleware('throttle:6,1')->name('password.update');
        Route::get('settings', [AccountController::class, 'settings'])->name('settings');
    });
});