<?php

declare(strict_types=1);

use ServerPulse\ServerPulse\Collectors\CpuCollector;
use ServerPulse\ServerPulse\Exceptions\MetricUnavailableException;

it('reports the core count and no usage on the first reading', function () {
    $this->fakeProc(['stat' => procFixtures()['stat']]);

    expect(app(CpuCollector::class)->collect())->toBe([
        'usage_percent' => null,
        'cores' => 2,
    ]);
});

it('calculates usage from the delta between two readings', function () {
    $this->fakeProc(['stat' => procFixtures()['stat']]);
    app(CpuCollector::class)->collect();

    // total 10000 -> 11500 (+1500), idle+iowait 8500 -> 9200 (+700): 800 / 1500 busy.
    $this->fakeProc(['stat' => "cpu  1600 0 700 8600 600 0 0 0 0 0\ncpu0 1 1 1 1\ncpu1 1 1 1 1\n"]);

    expect(app(CpuCollector::class)->collect()['usage_percent'])->toBe(53.33);
});

it('returns null usage when the counters reset after a reboot', function () {
    $this->fakeProc(['stat' => procFixtures()['stat']]);
    app(CpuCollector::class)->collect();

    $this->fakeProc(['stat' => "cpu  10 0 5 80 5 0 0 0 0 0\n"]);

    expect(app(CpuCollector::class)->collect()['usage_percent'])->toBeNull();
});

it('keeps previous readings separate per server', function () {
    $this->fakeProc(['stat' => procFixtures()['stat']]);
    app(CpuCollector::class)->collect();

    config()->set('server-pulse.server_id', 'another-server');
    $this->fakeProc(['stat' => "cpu  1600 0 700 8600 600 0 0 0 0 0\n"]);

    expect(app(CpuCollector::class)->collect()['usage_percent'])->toBeNull();
});

it('throws when /proc/stat is missing', function () {
    $this->fakeProc([]);

    app(CpuCollector::class)->collect();
})->throws(MetricUnavailableException::class, 'Unable to read');

it('throws when /proc/stat has no aggregate cpu line', function () {
    $this->fakeProc(['stat' => "intr 1\n"]);

    app(CpuCollector::class)->collect();
})->throws(MetricUnavailableException::class, 'Unable to parse [stat]');
