<?php

declare(strict_types=1);

use ServerPulse\ServerPulse\Collectors\DiskCollector;
use ServerPulse\ServerPulse\Collectors\LoadCollector;
use ServerPulse\ServerPulse\Collectors\UptimeCollector;
use ServerPulse\ServerPulse\Exceptions\MetricUnavailableException;

it('reads load averages', function () {
    $this->fakeProc(['loadavg' => procFixtures()['loadavg']]);

    expect(app(LoadCollector::class)->collect())->toBe(['1m' => 0.52, '5m' => 0.48, '15m' => 0.3]);
});

it('throws on a malformed loadavg', function () {
    $this->fakeProc(['loadavg' => "garbage\n"]);

    app(LoadCollector::class)->collect();
})->throws(MetricUnavailableException::class, 'Unable to parse [loadavg]');

it('reads uptime in whole seconds', function () {
    $this->fakeProc(['uptime' => procFixtures()['uptime']]);

    expect(app(UptimeCollector::class)->collect())->toBe(['seconds' => 93784]);
});

it('reports disk capacity for configured paths and lists a filesystem once', function () {
    config()->set('server-pulse.collectors.'.DiskCollector::class.'.paths', [sys_get_temp_dir(), sys_get_temp_dir()]);

    $partitions = app(DiskCollector::class)->collect()['partitions'];

    expect($partitions)->toHaveCount(1)
        ->and($partitions[0])
        ->path->toBe(sys_get_temp_dir())
        ->total->toBeGreaterThan(0)
        ->and($partitions[0]['used'] + $partitions[0]['free'])->toBe($partitions[0]['total'])
        ->and($partitions[0]['usage_percent'])->toBeGreaterThanOrEqual(0)->toBeLessThanOrEqual(100);
});

it('throws for a path that does not exist', function () {
    config()->set('server-pulse.collectors.'.DiskCollector::class.'.paths', ['/server-pulse/does-not-exist']);

    app(DiskCollector::class)->collect();
})->throws(MetricUnavailableException::class);
