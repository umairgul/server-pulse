<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use ServerPulse\ServerPulse\Collectors\CpuCollector;
use ServerPulse\ServerPulse\ServerPulseServiceProvider;
use ServerPulse\ServerPulse\Services\MetricsManager;

it('merges the package config', function () {
    expect(config('server-pulse.dashboard.path'))->toBe('server-pulse')
        ->and(config('server-pulse.collectors.'.CpuCollector::class.'.enabled'))->toBeTrue()
        ->and(config('server-pulse.proc_path'))->toBe('/proc');
});

it('binds the metrics manager as a singleton', function () {
    expect(app(MetricsManager::class))->toBe(app(MetricsManager::class));
});

it('registers the console commands', function () {
    expect(Artisan::all())->toHaveKeys(['server-pulse:collect', 'server-pulse:work']);
});

it('publishes the config file under its own tag and the group tag', function (string $tag) {
    $paths = ServiceProvider::pathsToPublish(ServerPulseServiceProvider::class, $tag);

    expect($paths)->toContain(config_path('server-pulse.php'))
        ->and(array_search(config_path('server-pulse.php'), $paths, true))->toBeFile();
})->with(['server-pulse-config', 'server-pulse']);

it('does not register routes when the dashboard is disabled', function () {
    $this->rebootWithConfig(['server-pulse.dashboard.enabled' => false]);

    expect(Route::has('server-pulse.metrics'))->toBeFalse();
});

it('does not register routes when the package is disabled', function () {
    $this->rebootWithConfig(['server-pulse.enabled' => false]);

    expect(Route::has('server-pulse.metrics'))->toBeFalse();
});

it('registers routes under a custom path', function () {
    $this->rebootWithConfig(['server-pulse.dashboard.path' => 'admin/pulse']);

    expect(route('server-pulse.metrics', absolute: false))->toBe('/admin/pulse/api/metrics');
});

it('publishes the migrations', function () {
    $paths = ServiceProvider::pathsToPublish(ServerPulseServiceProvider::class, 'server-pulse-migrations');

    expect(array_values($paths))->toBe([database_path('migrations')])
        ->and(array_key_first($paths))->toBeDirectory();
});
