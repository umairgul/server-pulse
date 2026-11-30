<?php

declare(strict_types=1);

namespace ServerPulse\ServerPulse\Services;

use Carbon\CarbonImmutable;
use Illuminate\Config\Repository as Config;
use ServerPulse\ServerPulse\DTOs\ServerSnapshot;
use ServerPulse\ServerPulse\Models\Alert;
use ServerPulse\ServerPulse\Models\Event;
use ServerPulse\ServerPulse\Models\Snapshot;

/**
 * Rolls the live chart points up into one database row per aggregation period
 * (one minute by default) and evaluates alerts against those averages, so a single
 * short spike neither fills the database nor pages anyone.
 */
class HistoryRecorder
{
    public function __construct(
        private readonly MetricsStore $store,
        private readonly AlertManager $alerts,
        private readonly Config $config,
    ) {}

    public function record(ServerSnapshot $snapshot): void
    {
        if (! $this->config->boolean('server-pulse.database.enabled')) {
            return;
        }

        $period = max(1, $this->config->integer('server-pulse.database.aggregate_seconds', 60));
        $window = intdiv($snapshot->collectedAt->getTimestamp(), $period) * $period;
        $open = $this->store->previous('window')['start'] ?? null;

        if (is_int($open) && $window <= $open) {
            return;
        }

        $this->store->putPrevious('window', ['start' => $window], $period * 10);

        // The very first collection only starts a window; there is nothing complete to store.
        if (! is_int($open)) {
            return;
        }

        $points = array_filter(
            $this->store->history(),
            fn (array $point): bool => ($point['t'] ?? 0) >= $open * 1000 && ($point['t'] ?? 0) < ($open + $period) * 1000,
        );

        if ($points === []) {
            $this->store->forgetCounters($open, ApplicationRecorder::COUNTERS);

            return;
        }

        $periodStart = CarbonImmutable::createFromTimestamp($open);
        $aggregate = $this->aggregate($points);
        $application = $this->application($open);

        Snapshot::query()->updateOrCreate(
            ['server_id' => $snapshot->serverId, 'collected_at' => $periodStart],
            [
                'period_seconds' => $period,
                'samples' => count($points),
                'cpu' => $aggregate['cpu'],
                'cpu_max' => $aggregate['cpu_max'],
                'memory' => $aggregate['memory'],
                'disk' => $aggregate['disk'],
                'network_rx' => $aggregate['rx'],
                'network_tx' => $aggregate['tx'],
                'load' => $aggregate['load'],
                'queue' => $aggregate['queue'],
                ...$application,
            ],
        );

        if ($this->config->boolean('server-pulse.alerts.enabled')) {
            $this->alerts->evaluate($snapshot->serverId, [...$aggregate, 'error_rate' => $this->errorRate($application)], $snapshot->collectedAt);
        }

        $this->prune($snapshot->collectedAt);
    }

    /**
     * @param  array<array-key, array<string, int|float|null>>  $points
     * @return array{cpu: float|null, cpu_max: float|null, memory: float|null, disk: float|null, rx: float|null, tx: float|null, load: float|null, queue: int|null}
     */
    private function aggregate(array $points): array
    {
        $values = fn (string $key): array => array_values(array_filter(
            array_map(fn (array $point): int|float|null => $point[$key] ?? null, $points),
            fn (int|float|null $value): bool => $value !== null,
        ));

        $average = function (string $key) use ($values): ?float {
            $series = $values($key);

            return $series === [] ? null : round(array_sum($series) / count($series), 2);
        };

        $cpu = $values('cpu');
        $disk = $values('disk');

        return [
            'cpu' => $average('cpu'),
            'cpu_max' => $cpu === [] ? null : (float) max($cpu),
            'memory' => $average('memory'),
            'disk' => $disk === [] ? null : (float) max($disk),
            'rx' => $average('rx'),
            'tx' => $average('tx'),
            'load' => $average('load'),
            'queue' => ($queue = $values('queue')) === [] ? null : (int) max($queue),
        ];
    }

    /**
     * The application counters recorded during the window, or nulls when application
     * monitoring is off.
     *
     * @return array{requests: int|null, request_errors: int|null, slow_requests: int|null, response_ms: float|null, queries: int|null, slow_queries: int|null, jobs_processed: int|null, jobs_failed: int|null, job_ms: float|null, exceptions: int|null}
     */
    private function application(int $window): array
    {
        $counters = $this->store->counters($window, ApplicationRecorder::COUNTERS);
        $this->store->forgetCounters($window, ApplicationRecorder::COUNTERS);

        $enabled = $this->config->boolean('server-pulse.application.enabled');
        $count = fn (string $name): ?int => $enabled ? $counters[$name] : null;
        $jobs = $counters['jobs_processed'] + $counters['jobs_failed'];

        return [
            'requests' => $count('requests'),
            'request_errors' => $count('request_errors'),
            'slow_requests' => $count('slow_requests'),
            'response_ms' => $enabled && $counters['requests'] > 0 ? round($counters['request_ms'] / $counters['requests'], 2) : null,
            'queries' => $count('queries'),
            'slow_queries' => $count('slow_queries'),
            'jobs_processed' => $count('jobs_processed'),
            'jobs_failed' => $count('jobs_failed'),
            'job_ms' => $enabled && $jobs > 0 ? round($counters['job_ms'] / $jobs, 2) : null,
            'exceptions' => $count('exceptions'),
        ];
    }

    /**
     * The 5xx share of requests, only once there are enough requests for it to mean anything.
     *
     * @param  array{requests: int|null, request_errors: int|null}  $application
     */
    private function errorRate(array $application): ?float
    {
        $requests = $application['requests'] ?? 0;
        $minimum = max(1, $this->config->integer('server-pulse.alerts.error_rate_min_requests', 20));

        return $requests >= $minimum ? round(($application['request_errors'] ?? 0) / $requests * 100, 2) : null;
    }

    private function prune(CarbonImmutable $now): void
    {
        $days = $this->config->integer('server-pulse.database.retention_days', 14);

        if ($days <= 0) {
            return;
        }

        $cutoff = $now->subDays($days);

        Snapshot::query()->where('collected_at', '<', $cutoff)->delete();
        Alert::query()->whereNotNull('resolved_at')->where('resolved_at', '<', $cutoff)->delete();
        Event::query()->where('occurred_at', '<', $cutoff)->delete();
    }
}
