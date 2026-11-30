<?php

declare(strict_types=1);

namespace ServerPulse\ServerPulse\Services;

use Carbon\CarbonImmutable;
use Illuminate\Config\Repository as Config;
use ServerPulse\ServerPulse\DTOs\ServerSnapshot;
use ServerPulse\ServerPulse\Models\Alert;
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
            return;
        }

        $periodStart = CarbonImmutable::createFromTimestamp($open);
        $aggregate = $this->aggregate($points);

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
            ],
        );

        if ($this->config->boolean('server-pulse.alerts.enabled')) {
            $this->alerts->evaluate($snapshot->serverId, $aggregate, $snapshot->collectedAt);
        }

        $this->prune($snapshot->collectedAt);
    }

    /**
     * @param  array<array-key, array<string, int|float|null>>  $points
     * @return array{cpu: float|null, cpu_max: float|null, memory: float|null, disk: float|null, rx: float|null, tx: float|null, load: float|null}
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
        ];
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
    }
}
