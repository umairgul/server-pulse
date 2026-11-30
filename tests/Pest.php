<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use ServerPulse\ServerPulse\DTOs\ServerSnapshot;
use ServerPulse\ServerPulse\Services\HistoryRecorder;
use ServerPulse\ServerPulse\Services\MetricsStore;
use ServerPulse\ServerPulse\Tests\TestCase;

uses(TestCase::class)->in(__DIR__);

/**
 * @return array<string, string>
 */
function procFixtures(): array
{
    return require __DIR__.'/Fixtures/proc.php';
}

/**
 * Store a live chart point at the given time and let the history recorder process it,
 * exactly as a collection would.
 */
function recordAt(string $time, ?float $cpu = null, ?float $memory = null, ?float $disk = null): ServerSnapshot
{
    $at = CarbonImmutable::parse($time);
    Date::setTestNow($at);

    $snapshot = new ServerSnapshot('test-server', $at, array_filter([
        'cpu' => $cpu === null ? null : ['usage_percent' => $cpu],
        'memory' => $memory === null ? null : ['usage_percent' => $memory],
        'disk' => $disk === null ? null : ['partitions' => [['usage_percent' => $disk]]],
    ]));

    app(MetricsStore::class)->pushHistory($snapshot->toHistoryPoint());
    app(HistoryRecorder::class)->record($snapshot);

    return $snapshot;
}
