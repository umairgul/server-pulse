<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use ServerPulse\ServerPulse\DTOs\ServerSnapshot;
use ServerPulse\ServerPulse\Facades\ServerPulse;
use ServerPulse\ServerPulse\Services\MetricsManager;

it('summarizes a snapshot into a chart point', function () {
    $snapshot = new ServerSnapshot('web-1', CarbonImmutable::createFromTimestampMs(1_700_000_000_000), [
        'cpu' => ['usage_percent' => 12.5, 'cores' => 2],
        'memory' => ['usage_percent' => 40],
        'disk' => ['partitions' => [['usage_percent' => 30.0], ['usage_percent' => 85.5]]],
        'network' => ['rx_bytes_per_second' => 1024.0, 'tx_bytes_per_second' => null],
        'load' => ['1m' => 0.75],
    ]);

    expect($snapshot->toHistoryPoint())->toBe([
        't' => 1_700_000_000_000,
        'cpu' => 12.5,
        'memory' => 40.0,
        'disk' => 85.5,
        'rx' => 1024.0,
        'tx' => null,
        'load' => 0.75,
        'queue' => null,
    ]);
});

it('uses null for metrics that were not collected', function () {
    $point = (new ServerSnapshot('web-1', CarbonImmutable::now(), []))->toHistoryPoint();

    expect($point)->cpu->toBeNull()->disk->toBeNull()->load->toBeNull();
});

it('records a chart point on every collection', function () {
    $this->fakeProc(procFixtures());
    $this->freezeTime();

    ServerPulse::collect();
    $this->travel(5)->seconds();
    ServerPulse::collect();

    $history = app(MetricsManager::class)->history();

    expect($history)->toHaveCount(2)
        ->and($history[0]['cpu'])->toBeNull()
        ->and($history[1]['memory'])->toBe(25.0)
        ->and($history[1]['t'] - $history[0]['t'])->toBe(5000);
});

it('keeps only the configured number of points', function () {
    config()->set('server-pulse.storage.history_points', 3);
    config()->set('server-pulse.collectors', []);
    $this->freezeTime();

    foreach (range(1, 5) as $ignored) {
        ServerPulse::collect();
        $this->travel(1)->seconds();
    }

    $history = app(MetricsManager::class)->history();

    expect($history)->toHaveCount(3)
        ->and(app(MetricsManager::class)->history($history[1]['t']))->toBe([$history[2]]);
});
