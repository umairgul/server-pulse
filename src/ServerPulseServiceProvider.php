<?php

declare(strict_types=1);

namespace ServerPulse\ServerPulse;

use Illuminate\Support\ServiceProvider;
use ServerPulse\ServerPulse\Console\Commands\ServerPulseCommand;

class ServerPulseServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/server-pulse.php', 'server-pulse');

        $this->app->singleton(ServerPulse::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/../routes/server-pulse.php');

        $this->loadViewsFrom(__DIR__.'/../resources/views', 'server-pulse');

        $this->loadTranslationsFrom(__DIR__.'/../lang', 'server-pulse');

        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->publishes([
            __DIR__.'/../config/server-pulse.php' => config_path('server-pulse.php'),
        ], ['server-pulse', 'server-pulse-config']);

        $this->publishes([
            __DIR__.'/../resources/views' => resource_path('views/vendor/server-pulse'),
        ], ['server-pulse', 'server-pulse-views']);

        $this->publishes([
            __DIR__.'/../lang' => $this->app->langPath('vendor/server-pulse'),
        ], ['server-pulse', 'server-pulse-lang']);

        $this->publishes([
            __DIR__.'/../public' => public_path('vendor/server-pulse'),
        ], ['server-pulse', 'server-pulse-assets']);

        $this->publishesMigrations([
            __DIR__.'/../database/migrations' => database_path('migrations'),
        ], ['server-pulse', 'server-pulse-migrations']);

        $this->commands([
            ServerPulseCommand::class,
        ]);
    }
}
