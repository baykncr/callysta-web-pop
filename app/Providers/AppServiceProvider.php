<?php

namespace App\Providers;

use BladeUI\Icons\Factory;
use Filament\Support\Facades\FilamentIcon;
use Filament\View\PanelsIconAlias;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->callAfterResolving(Factory::class, function (Factory $factory): void {
            $factory->add('callysta', [
                'path' => resource_path('svg/icons'),
                'prefix' => 'callysta',
            ]);
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        FilamentIcon::register([
            PanelsIconAlias::PAGES_DASHBOARD_NAVIGATION_ITEM => 'callysta-dashboard',
            PanelsIconAlias::SIDEBAR_COLLAPSE_BUTTON => 'callysta-sidebar-toggle',
            PanelsIconAlias::SIDEBAR_EXPAND_BUTTON => 'callysta-sidebar-toggle',
        ]);
    }
}
