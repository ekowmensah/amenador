<?php
namespace Modules\Pharmacy\Providers;

use Illuminate\Support\ServiceProvider;

class PharmacyServiceProvider extends ServiceProvider
{
    public function register()
    {
        $this->mergeConfigFrom(__DIR__.'/../Config/config.php', 'pharmacy');
        config(['filesystems.disks.pharmacy_private' => ['driver' => 'local', 'root' => storage_path('app/pharmacy-private'), 'throw' => true]]);
    }
    public function boot()
    {
        $this->loadViewsFrom(__DIR__.'/../Resources/views', 'pharmacy');
        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');
        $this->loadRoutesFrom(__DIR__.'/../Routes/web.php');
    }
}
