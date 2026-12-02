<?php

use App\Http\Middleware\EnsureAccountIsApproved;
use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\EnsureVendorHasStore;
use App\Http\Middleware\PreventBackHistory;
use App\Support\RoleHome;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            // Each role keeps its routes in its own file.
            Route::middleware('web')->group(base_path('routes/vendor.php'));
            Route::middleware('web')->group(base_path('routes/rider.php'));
            Route::middleware('web')->group(base_path('routes/admin.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: ['127.0.0.1', '::1']);

        $middleware->alias([
            'role' => EnsureUserHasRole::class,
            'approved' => EnsureAccountIsApproved::class,
            'vendor.has-store' => EnsureVendorHasStore::class,
            'nostore' => PreventBackHistory::class,
        ]);

        // Signed-out visitors go to the login page of the portal they were trying to open.
        $middleware->redirectGuestsTo(fn (Request $request) => RoleHome::loginUrl($request));

        // Signed-in users who open a guest page (like /login) go to their own home.
        $middleware->redirectUsersTo(fn (Request $request) => RoleHome::url($request->user()));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();