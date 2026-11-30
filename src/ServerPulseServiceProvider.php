<?php

declare(strict_types=1);

namespace ServerPulse\ServerPulse;

use Illuminate\Config\Repository;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use ServerPulse\ServerPulse\Console\Commands\CollectMetricsCommand;
use ServerPulse\ServerPulse\Services\MetricsManager;
use ServerPulse\ServerPulse\Services\MetricsStore;
use ServerPulse\ServerPulse\Support\ProcFilesystem;

class ServerPulseServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/server-pulse.php', 'server-pulse');

        $this->app->singleton(ProcFilesystem::class);
        $this->app->singleton(MetricsStore::class);
        $this->app->singleton(MetricsManager::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->registerGate();

        $config = $this->app->make(Repository::class);

        if ($config->boolean('server-pulse.enabled') && $config->boolean('server-pulse.dashboard.enabled')) {
            $this->loadRoutesFrom(__DIR__.'/../routes/server-pulse.php');
        }

        $this->loadViewsFrom(__DIR__.'/../resources/views', 'server-pulse');

        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->publishes([
            __DIR__.'/../config/server-pulse.php' => config_path('server-pulse.php'),
        ], ['server-pulse', 'server-pulse-config']);

        $this->publishes([
            __DIR__.'/../resources/views' => resource_path('views/vendor/server-pulse'),
        ], ['server-pulse', 'server-pulse-views']);

        $this->publishesMigrations([
            __DIR__.'/../database/migrations' => database_path('migrations'),
        ], ['server-pulse', 'server-pulse-migrations']);

        $this->commands([
            CollectMetricsCommand::class,
        ]);
    }

    /**
     * Only local environments may view metrics until the application defines the
     * "viewServerPulse" gate itself. Defined after boot so the app's definition wins.
     */
    private function registerGate(): void
    {
        $this->app->booted(function (): void {
            if (! Gate::has('viewServerPulse')) {
                Gate::define('viewServerPulse', fn (mixed $user = null): bool => $this->app->environment('local'));
            }
        });
    }
}
