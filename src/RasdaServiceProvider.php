<?php
namespace Velox\Rasda;

use Illuminate\Support\ServiceProvider;

class RasdaServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/rasda.php', 'rasda');
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        if ($this->app->runningInConsole()) {
            $this->commands([Console\CreateSite::class, Console\Grant::class]);
        }
        if (config('rasda.enabled')) {
            $this->loadRoutesFrom(__DIR__.'/../routes/api.php');
        }
        $this->publishes([__DIR__.'/../config/rasda.php' => config_path('rasda.php')], 'rasda-config');
    }
}
