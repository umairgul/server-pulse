<?php

declare(strict_types=1);

namespace ServerPulse\ServerPulse\Services;

use Illuminate\Config\Repository as Config;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\Date;
use InvalidArgumentException;
use ServerPulse\ServerPulse\Contracts\MetricCollector;
use ServerPulse\ServerPulse\DTOs\ServerSnapshot;
use ServerPulse\ServerPulse\Models\Event;
use ServerPulse\ServerPulse\Models\Snapshot;
use Throwable;

class MetricsManager
{
    public function __construct(
        private readonly Container $container,
        private readonly MetricsStore $store,
        private readonly HistoryRecorder $recorder,
        private readonly Config $config,
    ) {}

    /**
     * Run every enabled collector, store the snapshot as the latest one, and return it.
     *
     * A failing collector is recorded in the snapshot's errors and never stops the others.
     * Completed aggregation periods are written to the database and checked for alerts.
     */
    public function collect(): ServerSnapshot
    {
        $metrics = [];
        $errors = [];

        foreach ($this->collectors() as $collector) {
            try {
                $metrics[$collector->name()] = $collector->collect();
            } catch (Throwable $e) {
                $errors[$collector->name()] = $e->getMessage();
            }
        }

        $snapshot = new ServerSnapshot(
            $this->config->string('server-pulse.server_id', 'default'),
            Date::now()->toImmutable(),
            $metrics,
            $errors,
        );

        $this->store->putLatest($snapshot);
        $this->store->pushHistory($snapshot->toHistoryPoint());

        // Database history and alerts must never cost the live snapshot, e.g. before the
        // migrations have run. Failures are reported to the application's exception handler.
        try {
            $this->recorder->record($snapshot);
        } catch (Throwable $e) {
            report($e);
        }

        return $snapshot;
    }

    public function latest(): ?ServerSnapshot
    {
        return $this->store->latest();
    }

    /**
     * Chart points in collection order, optionally only those collected after the given
     * Unix millisecond timestamp.
     *
     * @return list<array<string, int|float|null>>
     */
    public function history(?int $sinceMs = null): array
    {
        $history = $this->store->history();

        if ($sinceMs === null) {
            return $history;
        }

        return array_values(array_filter($history, fn (array $point): bool => ($point['t'] ?? 0) > $sinceMs));
    }

    /**
     * Aggregated chart points from the database for the last given number of seconds,
     * averaged into at most $maxPoints buckets (disk keeps the bucket's maximum).
     *
     * @return list<array{t: int, cpu: float|null, memory: float|null, disk: float|null, rx: float|null, tx: float|null, load: float|null}>
     */
    public function storedHistory(int $seconds, int $maxPoints = 720): array
    {
        $points = array_values(Snapshot::query()
            ->where('server_id', $this->config->string('server-pulse.server_id', 'default'))
            ->where('collected_at', '>=', Date::now()->subSeconds($seconds))
            ->orderBy('collected_at')
            ->get()
            ->map(fn (Snapshot $snapshot): array => $snapshot->toHistoryPoint())
            ->all());

        $size = (int) ceil(count($points) / max(1, $maxPoints));

        if ($size <= 1) {
            return $points;
        }

        return array_map(function (array $bucket): array {
            $series = fn (string $key): array => array_values(array_filter(array_column($bucket, $key), is_float(...)));
            $average = fn (string $key): ?float => ($values = $series($key)) === [] ? null : round(array_sum($values) / count($values), 2);

            return [
                't' => $bucket[0]['t'],
                'cpu' => $average('cpu'),
                'memory' => $average('memory'),
                'disk' => ($disk = $series('disk')) === [] ? null : max($disk),
                'rx' => $average('rx'),
                'tx' => $average('tx'),
                'load' => $average('load'),
            ];
        }, array_chunk($points, $size));
    }

    /**
     * Per-minute application metrics from the database for the last given number of seconds.
     * Longer ranges are averaged into at most $maxPoints buckets, so counts read "per minute".
     *
     * @return list<array<string, int|float|null>>
     */
    public function applicationHistory(int $seconds, int $maxPoints = 720): array
    {
        $points = array_values(Snapshot::query()
            ->where('server_id', $this->config->string('server-pulse.server_id', 'default'))
            ->where('collected_at', '>=', Date::now()->subSeconds($seconds))
            ->orderBy('collected_at')
            ->get()
            ->map(fn (Snapshot $snapshot): array => $snapshot->toApplicationPoint())
            ->all());

        $size = (int) ceil(count($points) / max(1, $maxPoints));

        if ($size <= 1) {
            return $points;
        }

        return array_map(function (array $bucket): array {
            $point = ['t' => $bucket[0]['t']];

            foreach (array_keys($bucket[0]) as $key) {
                if ($key === 't') {
                    continue;
                }

                $values = array_filter(array_column($bucket, $key), fn (mixed $value): bool => is_int($value) || is_float($value));
                $point[$key] = $values === [] ? null : round(array_sum($values) / count($values), 2);
            }

            return $point;
        }, array_chunk($points, $size));
    }

    /**
     * The most frequent slow requests, slow queries, exceptions and failed jobs in the last
     * given number of seconds, grouped by route, query, exception site, or job class.
     *
     * @return array<string, list<array{label: string, location: string|null, count: int, max_ms: float|null, last_seen: string}>>
     */
    public function topEvents(int $seconds, int $limit = 10): array
    {
        $top = [];

        foreach (Event::TYPES as $type) {
            $top[$type] = array_values(Event::query()
                ->where('server_id', $this->config->string('server-pulse.server_id', 'default'))
                ->where('type', $type)
                ->where('occurred_at', '>=', Date::now()->subSeconds($seconds))
                ->groupBy('fingerprint')
                ->selectRaw('max(label) as label, max(location) as location, count(*) as aggregate_count, max(duration_ms) as max_ms, max(occurred_at) as last_seen')
                ->orderByDesc('aggregate_count')
                ->orderByDesc('last_seen')
                ->limit($limit)
                ->toBase()
                ->get()
                ->map(fn (object $row): array => [
                    'label' => (string) ($row->label ?? ''),
                    'location' => isset($row->location) ? (string) $row->location : null,
                    'count' => (int) ($row->aggregate_count ?? 0),
                    'max_ms' => isset($row->max_ms) ? round((float) $row->max_ms, 2) : null,
                    'last_seen' => Date::parse((string) ($row->last_seen ?? 'now'))->toIso8601String(),
                ])
                ->all());
        }

        return $top;
    }

    /**
     * Resolve the enabled collectors. They are resolved fresh on every call so no
     * reading state leaks between collections in long-running processes.
     *
     * @return list<MetricCollector>
     */
    public function collectors(): array
    {
        /** @var array<class-string, array{enabled?: bool}> $configured */
        $configured = $this->config->get('server-pulse.collectors', []);

        $collectors = [];

        foreach ($configured as $class => $options) {
            if (! ($options['enabled'] ?? true)) {
                continue;
            }

            $collector = $this->container->make($class);

            if (! $collector instanceof MetricCollector) {
                throw new InvalidArgumentException("[{$class}] must implement ".MetricCollector::class.'.');
            }

            $collectors[] = $collector;
        }

        return $collectors;
    }
}
