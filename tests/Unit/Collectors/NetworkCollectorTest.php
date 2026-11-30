<?php

declare(strict_types=1);

use ServerPulse\ServerPulse\Collectors\NetworkCollector;
use ServerPulse\ServerPulse\Exceptions\MetricUnavailableException;

it('reads interface counters and ignores loopback by default', function () {
    $this->fakeProc(['net/dev' => procFixtures()['net/dev']]);

    expect(app(NetworkCollector::class)->collect())->toBe([
        'interfaces' => [
            'eth0' => [
                'rx_bytes' => 1_000_000,
                'rx_packets' => 1000,
                'rx_errors' => 1,
                'rx_dropped' => 2,
                'tx_bytes' => 500_000,
                'tx_packets' => 800,
                'tx_errors' => 3,
                'tx_dropped' => 4,
                'rx_bytes_per_second' => null,
                'tx_bytes_per_second' => null,
            ],
        ],
        'rx_bytes_per_second' => null,
        'tx_bytes_per_second' => null,
    ]);
});

it('calculates throughput in bytes per second between readings', function () {
    $this->freezeTime();
    $this->fakeProc(['net/dev' => procFixtures()['net/dev']]);
    app(NetworkCollector::class)->collect();

    $this->travel(5)->seconds();
    $this->fakeProc(['net/dev' => str_replace(['1000000', '500000'], ['11000000', '1500000'], procFixtures()['net/dev'])]);

    expect(app(NetworkCollector::class)->collect())
        ->rx_bytes_per_second->toBe(2_000_000.0)
        ->tx_bytes_per_second->toBe(200_000.0);
});

it('returns a null rate when a counter goes backwards', function () {
    $this->freezeTime();
    $this->fakeProc(['net/dev' => procFixtures()['net/dev']]);
    app(NetworkCollector::class)->collect();

    $this->travel(5)->seconds();
    $this->fakeProc(['net/dev' => str_replace('1000000', '10', procFixtures()['net/dev'])]);

    expect(app(NetworkCollector::class)->collect()['interfaces']['eth0']['rx_bytes_per_second'])->toBeNull();
});

it('only includes configured interfaces', function () {
    config()->set('server-pulse.collectors.'.NetworkCollector::class.'.interfaces', ['lo']);
    config()->set('server-pulse.collectors.'.NetworkCollector::class.'.ignore', []);
    $this->fakeProc(['net/dev' => procFixtures()['net/dev']]);

    expect(app(NetworkCollector::class)->collect()['interfaces'])->toHaveKeys(['lo'])->not->toHaveKey('eth0');
});

it('throws when /proc/net/dev is missing', function () {
    $this->fakeProc([]);

    app(NetworkCollector::class)->collect();
})->throws(MetricUnavailableException::class, 'Unable to read');
