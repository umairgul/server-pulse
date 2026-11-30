<?php

declare(strict_types=1);

namespace ServerPulse\ServerPulse;

use Illuminate\Config\Repository;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Exceptions\Handler;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use ServerPulse\ServerPulse\Console\Commands\CollectMetricsCommand;
use ServerPulse\ServerPulse\Console\Commands\WorkCommand;
use ServerPulse\ServerPulse\Services\ApplicationRecorder;
use ServerPulse\ServerPulse\Services\MetricsManager;
use ServerPulse\ServerPulse\Services\MetricsStore;
use ServerPulse\ServerPulse\Support\ProcFilesystem;
use Throwable;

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
        $this->app->scoped(ApplicationRecorder::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->registerGate();

        $config = $this->app->make(Repository::class);

        if ($config->boolean('server-pulse.enabled')) {
            $this->registerApplicationRecording();
        }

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
            WorkCommand::class,
        ]);
    }

    /**
     * Feed request, query, job, and exception activity to the scoped recorder, and write
     * it once the response has been sent. The recorder checks the "application" config on
     * every call, so the hooks stay cheap when application monitoring is turned off.
     */
    private function registerApplicationRecording(): void
    {
        $recorder = fn (): ApplicationRecorder => $this->app->make(ApplicationRecorder::class);
        $events = $this->app->make(Dispatcher::class);

        $events->listen(RequestHandled::class, fn (RequestHandled $event) => $recorder()->request($event->request, $event->response));
        $events->listen(QueryExecuted::class, fn (QueryExecuted $event) => $recorder()->query($event));
        $events->listen(JobProcessing::class, fn (JobProcessing $event) => $recorder()->jobStarted($event->job));
        $events->listen(JobProcessed::class, fn (JobProcessed $event) => $recorder()->jobFinished($event->job, failed: false));
        $events->listen(JobFailed::class, fn (JobFailed $event) => $recorder()->jobFinished($event->job, failed: true, exception: $event->exception));
        $events->listen(JobExceptionOccurred::class, fn (JobExceptionOccurred $event) => $event->job->hasFailed() ? null : $recorder()->jobReleased($event->job));

        $this->callAfterResolving(ExceptionHandler::class, function (ExceptionHandler $handler) use ($recorder): void {
            if ($handler instanceof Handler) {
                $handler->reportable(function (Throwable $exception) use ($recorder): void {
                    $recorder()->exception($exception);
                });
            }
        });

        $this->app->terminating(fn () => $recorder()->flush());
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
