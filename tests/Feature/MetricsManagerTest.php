<?php

declare(strict_types=1);

use ServerPulse\ServerPulse\Collectors\DiskCollector;
use ServerPulse\ServerPulse\Collectors\UptimeCollector;
use ServerPulse\ServerPulse\Contracts\MetricCollector;
use ServerPulse\ServerPulse\DTOs\ServerSnapshot;
use ServerPulse\ServerPulse\Facades\ServerPulse;
use ServerPulse\ServerPulse\Services\MetricsManager;

it('collects every enabled collector into a stored snapshot', function () {
    $this->freezeTime();
    $this->fakeProc(procFixtures());
    config()->set('server-pulse.collectors.'.DiskCollector::class.'.paths', [sys_get_temp_dir()]);

    $snapshot = ServerPulse::collect();

    expect($snapshot)
        ->toBeInstanceOf(ServerSnapshot::class)
        ->serverId->toBe('test-server')
        ->errors->toBe([])
        ->and(array_keys($snapshot->metrics))->toBe(['cpu', 'memory', 'disk', 'network', 'load', 'uptime', 'services', 'queue'])
        ->and(ServerPulse::latest()?->toArray())->toBe($snapshot->toArray());
});

it('isolates a failing collector from the others', function () {
    $this->fakeProc(['uptime' => procFixtures()['uptime']]);
    config()->set('server-pulse.collectors.'.DiskCollector::class.'.paths', [sys_get_temp_dir()]);

    $snapshot = ServerPulse::collect();

    expect($snapshot->metric('uptime'))->toBe(['seconds' => 93784])
        ->and($snapshot->metric('disk'))->not->toBeNull()
        ->and($snapshot->errors)->toHaveKeys(['cpu', 'memory', 'network', 'load', 'services']);
});

it('skips disabled collectors', function () {
    config()->set('server-pulse.collectors', [
        UptimeCollector::class => ['enabled' => true],
        DiskCollector::class => ['enabled' => false],
    ]);

    expect(app(MetricsManager::class)->collectors())
        ->toHaveCount(1)
        ->{0}->toBeInstanceOf(UptimeCollector::class);
});

it('accepts custom collectors from config', function () {
    $collector = new class implements MetricCollector
    {
        public function name(): string
        {
            return 'custom';
        }

        public function collect(): array
        {
            return ['ok' => true];
        }
    };

    app()->instance('custom-collector', $collector);
    config()->set('server-pulse.collectors', ['custom-collector' => ['enabled' => true]]);

    expect(ServerPulse::collect()->metrics)->toBe(['custom' => ['ok' => true]]);
});

it('rejects configured classes that are not collectors', function () {
    config()->set('server-pulse.collectors', [stdClass::class => ['enabled' => true]]);

    app(MetricsManager::class)->collectors();
})->throws(InvalidArgumentException::class, 'must implement');

it('returns null when nothing has been collected yet', function () {
    expect(ServerPulse::latest())->toBeNull();
});
