<?php

namespace App\Providers;

use App\Models\BuyForMeRequest;
use App\Support\PlatformSettings;
use App\Support\SystemSettings;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Render pagination links with Bootstrap 5 styling.
        Paginator::useBootstrapFive();

        // Rules and settings an administrator edited replace the values in the config files.
        PlatformSettings::apply();
        SystemSettings::apply();

        // The three feature switches, available to every page as $features.
        View::share('features', [
            'buyforme' => SystemSettings::buyForMeEnabled(),
            'suki' => SystemSettings::sukiEnabled(),
            'notifications' => SystemSettings::notificationsEnabled(),
        ]);

        // An older Buy-for-Me request keeps showing the advance percentage it was created with,
        // even after the administrator changes the rule.
        View::composer(['customer.buyforme.show', 'rider.buyforme.show'], function ($view) {
            $request = $view->getData()['buyForMe'] ?? null;

            if (! $request instanceof BuyForMeRequest) {
                return;
            }

            $total = $request->estimatedTotalCents();

            if ($request->advance_amount !== null && $total) {
                $view->with('advancePercent', (int) round($request->advanceCents() / $total * 100));
            }
        });
    }
}