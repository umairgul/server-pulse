<?php

declare(strict_types=1);

use ServerPulse\ServerPulse\Collectors\MemoryCollector;
use ServerPulse\ServerPulse\Exceptions\MetricUnavailableException;

it('reports memory in bytes using MemAvailable for usage', function () {
    $this->fakeProc(['meminfo' => procFixtures()['meminfo']]);

    expect(app(MemoryCollector::class)->collect())->toBe([
        'total' => 8_192_000_000,
        'available' => 6_144_000_000,
        'used' => 2_048_000_000,
        'free' => 1_024_000_000,
        'buffers' => 204_800_000,
        'cached' => 3_072_000_000,
        'usage_percent' => 25.0,
        'swap_total' => 2_048_000_000,
        'swap_free' => 1_536_000_000,
        'swap_used' => 512_000_000,
        'swap_usage_percent' => 25.0,
    ]);
});

it('reports null swap usage when there is no swap', function () {
    $this->fakeProc(['meminfo' => "MemTotal: 1000 kB\nMemAvailable: 500 kB\nSwapTotal: 0 kB\nSwapFree: 0 kB\n"]);

    expect(app(MemoryCollector::class)->collect())
        ->usage_percent->toBe(50.0)
        ->swap_usage_percent->toBeNull();
});

it('throws when MemAvailable is missing', function () {
    $this->fakeProc(['meminfo' => "MemTotal: 1000 kB\n"]);

    app(MemoryCollector::class)->collect();
})->throws(MetricUnavailableException::class, 'Unable to parse [meminfo]');
