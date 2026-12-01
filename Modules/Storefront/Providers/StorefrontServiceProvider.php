<?php

namespace Modules\Storefront\Providers;

use Illuminate\Support\ServiceProvider;

class StorefrontServiceProvider extends ServiceProvider
{
    public function register()
    {
        $this->mergeConfigFrom(__DIR__.'/../Config/config.php', 'storefront');
        $this->mergeConfigFrom(__DIR__.'/../Config/public_presets.php', 'storefront_presets');
        $this->commands([\Modules\Storefront\Console\InstallStorefront::class]);
    }

    public function boot()
    {
        $this->app->make(\Illuminate\Contracts\Http\Kernel::class)->pushMiddleware(\Modules\Storefront\Http\Middleware\HostIntegration::class);
        \App\Transaction::creating(function ($sale) { app(\Modules\Storefront\Services\OrderWorkflow::class)->creating($sale); });
        \App\Transaction::updating(function ($sale) { app(\Modules\Storefront\Services\OrderWorkflow::class)->updating($sale); });
        \App\Transaction::deleting(function ($sale) { app(\Modules\Storefront\Services\OrderWorkflow::class)->deleting($sale); });
        \App\Transaction::updated(function ($sale) {
            app(\Modules\Storefront\Services\SaleSync::class)->fromSale($sale);
        });
        \App\Transaction::deleted(function ($sale) {
            app(\Modules\Storefront\Services\SaleSync::class)->saleDeleted($sale);
        });
        \Modules\Storefront\Entities\StoreOrder::updated(function ($order) {
            app(\Modules\Storefront\Services\SaleSync::class)->fromOrder($order);
        });
        \Modules\Storefront\Entities\StoreOrder::updating(function ($order) { app(\Modules\Storefront\Services\OrderWorkflow::class)->updatingOrder($order); });
        $this->loadViewsFrom(__DIR__.'/../Resources/views', 'storefront');
        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');
        $this->loadRoutesFrom(__DIR__.'/../Routes/web.php');
        view()->composer('storefront::*', function ($view) {
            $store = $view->getData()['store'] ?? null;
            if ($store instanceof \Modules\Storefront\Entities\StoreSetting) {
                $view->with(app(\Modules\Storefront\Services\PublicAppearance::class)->data($store));
            }
        });
    }
}
