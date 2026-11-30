<?php

declare(strict_types=1);

namespace ServerPulse\ServerPulse\Collectors;

use Illuminate\Config\Repository;
use Illuminate\Support\Facades\Date;
use ServerPulse\ServerPulse\Contracts\MetricCollector;
use ServerPulse\ServerPulse\Exceptions\MetricUnavailableException;
use ServerPulse\ServerPulse\Services\MetricsStore;
use ServerPulse\ServerPulse\Support\ProcFilesystem;

/**
 * Per-interface traffic from /proc/net/dev.
 *
 * Counters are cumulative, so throughput is the byte delta since the previous collection
 * divided by the elapsed seconds. The first collection reports null rates.
 */
class NetworkCollector implements MetricCollector
{
    private const array FIELDS = [
        0 => 'rx_bytes', 1 => 'rx_packets', 2 => 'rx_errors', 3 => 'rx_dropped',
        8 => 'tx_bytes', 9 => 'tx_packets', 10 => 'tx_errors', 11 => 'tx_dropped',
    ];

    public function __construct(
        private readonly ProcFilesystem $proc,
        private readonly MetricsStore $store,
        private readonly Repository $config,
    ) {}

    public function name(): string
    {
        return 'network';
    }

    public function collect(): array
    {
        $now = Date::now()->getTimestampMs();
        $current = $this->read();
        $previous = $this->store->previous($this->name());

        $this->store->putPrevious($this->name(), ['timestamp_ms' => $now, 'interfaces' => $current]);

        $elapsed = is_array($previous) && is_int($previous['timestamp_ms'] ?? null)
            ? ($now - $previous['timestamp_ms']) / 1000
            : 0;

        /** @var array<string, array<string, int>> $previousInterfaces */
        $previousInterfaces = is_array($previous['interfaces'] ?? null) ? $previous['interfaces'] : [];

        $interfaces = [];

        foreach ($current as $name => $counters) {
            $before = $previousInterfaces[$name] ?? null;

            $interfaces[$name] = $counters + [
                'rx_bytes_per_second' => $this->rate($counters['rx_bytes'], $before['rx_bytes'] ?? null, $elapsed),
                'tx_bytes_per_second' => $this->rate($counters['tx_bytes'], $before['tx_bytes'] ?? null, $elapsed),
            ];
        }

        return [
            'interfaces' => $interfaces,
            'rx_bytes_per_second' => $this->sum($interfaces, 'rx_bytes_per_second'),
            'tx_bytes_per_second' => $this->sum($interfaces, 'tx_bytes_per_second'),
        ];
    }

    /**
     * @return array<string, array<string, int>>
     */
    private function read(): array
    {
        $only = $this->config->array('server-pulse.collectors.'.self::class.'.interfaces', []);
        $ignore = $this->config->array('server-pulse.collectors.'.self::class.'.ignore', ['lo']);

        $interfaces = [];

        foreach (explode("\n", $this->proc->read('net/dev')) as $line) {
            if (! str_contains($line, ':')) {
                continue;
            }

            [$name, $data] = array_map(trim(...), explode(':', $line, 2));
            $values = preg_split('/\s+/', $data) ?: [];

            if (count($values) < 16 || ($only !== [] && ! in_array($name, $only, true)) || in_array($name, $ignore, true)) {
                continue;
            }

            foreach (self::FIELDS as $index => $field) {
                $interfaces[$name][$field] = (int) $values[$index];
            }
        }

        if ($interfaces === [] && $only === []) {
            throw MetricUnavailableException::malformed('net/dev');
        }

        return $interfaces;
    }

    private function rate(int $current, ?int $previous, float $elapsed): ?float
    {
        // No baseline yet, no elapsed time, or the counter wrapped / the interface was reset.
        if ($previous === null || $elapsed <= 0 || $current < $previous) {
            return null;
        }

        return round(($current - $previous) / $elapsed, 2);
    }

    /**
     * @param  array<string, array<string, int|float|null>>  $interfaces
     */
    private function sum(array $interfaces, string $key): ?float
    {
        $rates = array_filter(array_column($interfaces, $key), is_float(...));

        return $rates === [] ? null : round(array_sum($rates), 2);
    }
}
