<?php

namespace App\Providers;

use App\Models\Brand;
use App\Models\ContentPlan;
use App\Observers\ActivityObserver;
use App\Support\Settings;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Settings::apply();

        Brand::observe(ActivityObserver::class);
        ContentPlan::observe(ActivityObserver::class);
    }
}
