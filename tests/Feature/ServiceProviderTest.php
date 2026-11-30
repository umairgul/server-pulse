<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use ServerPulse\ServerPulse\Collectors\CpuCollector;
use ServerPulse\ServerPulse\Services\MetricsManager;

it('merges the package config', function () {
    expect(config('server-pulse.dashboard.path'))->toBe('server-pulse')
        ->and(config('server-pulse.collectors.'.CpuCollector::class.'.enabled'))->toBeTrue()
        ->and(config('server-pulse.proc_path'))->toBe('/proc');
});

it('binds the metrics manager as a singleton', function () {
    expect(app(MetricsManager::class))->toBe(app(MetricsManager::class));
});

it('registers the collect command', function () {
    expect(Artisan::all())->toHaveKey('server-pulse:collect');
});

it('publishes the config file', function () {
    $target = config_path('server-pulse.php');
    @unlink($target);

    $this->artisan('vendor:publish', ['--tag' => 'server-pulse-config'])->assertSuccessful();

    expect($target)->toBeFile();

    unlink($target);
});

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
