<?php

namespace Webkul\DeliveryManagement\Providers;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Webkul\DeliveryManagement\Commands\SeedE2EIntegrationTestFlow;
use Webkul\DeliveryManagement\Listeners\OrderCancelledListener;
use Webkul\DeliveryManagement\Listeners\OrderCreatedListener;

class DeliveryManagementServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');

        $this->loadTranslationsFrom(__DIR__.'/../Resources/lang', 'delivery');

        $this->loadViewsFrom(__DIR__.'/../Resources/views', 'delivery');

        $this->loadRoutesFrom(__DIR__.'/../Routes/delivery-routes.php');

        Event::listen('checkout.order.save.after', [OrderCreatedListener::class, 'handle']);
        Event::listen('sales.order.save.after', [OrderCreatedListener::class, 'handle']);
        Event::listen('sales.order.cancel.after', [OrderCancelledListener::class, 'handle']);

        if ($this->app->runningInConsole()) {
            $this->commands([
                SeedE2EIntegrationTestFlow::class,
            ]);
        }
    }

    /**
     * Register services.
     */
    public function register(): void
    {
        $this->mergeConfigFrom(
            dirname(__DIR__).'/Config/delivery.php',
            'delivery'
        );

        $this->mergeConfigFrom(
            dirname(__DIR__).'/Config/carriers.php',
            'carriers'
        );

        $this->mergeConfigFrom(
            dirname(__DIR__).'/Config/admin-menu.php',
            'menu.admin'
        );

        $this->mergeConfigFrom(
            dirname(__DIR__).'/Config/acl.php',
            'acl'
        );
    }
}
