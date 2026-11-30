<?php

declare(strict_types=1);

use ServerPulse\ServerPulse\Collectors\ServicesCollector;
use ServerPulse\ServerPulse\Exceptions\MetricUnavailableException;

it('reports which configured services have running processes', function () {
    $this->fakeProc(procFixtures());

    expect(app(ServicesCollector::class)->collect())->toBe([
        'services' => [
            ['name' => 'Nginx', 'running' => true, 'processes' => 2],
            ['name' => 'PHP-FPM', 'running' => true, 'processes' => 1],
            ['name' => 'MySQL', 'running' => false, 'processes' => 0],
            ['name' => 'Redis', 'running' => false, 'processes' => 0],
            ['name' => 'Supervisor', 'running' => false, 'processes' => 0],
        ],
        'queue_workers' => 2,
        'processes' => 6,
    ]);
});

it('uses the configured services and worker patterns', function () {
    config()->set('server-pulse.collectors.'.ServicesCollector::class.'.services', ['Init' => ['systemd']]);
    config()->set('server-pulse.collectors.'.ServicesCollector::class.'.queue_workers', []);
    $this->fakeProc(procFixtures());

    expect(app(ServicesCollector::class)->collect())
        ->services->toBe([['name' => 'Init', 'running' => true, 'processes' => 1]])
        ->queue_workers->toBeNull();
});

it('skips processes that exit while being read', function () {
    $this->fakeProc(['1/comm' => "systemd\n", '99/cmdline' => "gone\0"]);

    expect(app(ServicesCollector::class)->collect()['processes'])->toBe(1);
});

it('throws when no processes can be listed', function () {
    $this->fakeProc(['stat' => procFixtures()['stat']]);

    app(ServicesCollector::class)->collect();
})->throws(MetricUnavailableException::class, 'Unable to read');
