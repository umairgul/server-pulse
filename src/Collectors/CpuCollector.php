<?php

declare(strict_types=1);

namespace ServerPulse\ServerPulse\Collectors;

use ServerPulse\ServerPulse\Contracts\MetricCollector;
use ServerPulse\ServerPulse\Exceptions\MetricUnavailableException;
use ServerPulse\ServerPulse\Services\MetricsStore;
use ServerPulse\ServerPulse\Support\ProcFilesystem;

/**
 * CPU utilisation from /proc/stat.
 *
 * The counters are cumulative since boot, so usage is the busy share of the time that
 * elapsed since the previous collection. The first collection reports a null usage.
 */
class CpuCollector implements MetricCollector
{
    public function __construct(
        private readonly ProcFilesystem $proc,
        private readonly MetricsStore $store,
    ) {}

    public function name(): string
    {
        return 'cpu';
    }

    public function collect(): array
    {
        $current = $this->read();
        $previous = $this->store->previous($this->name());

        $this->store->putPrevious($this->name(), ['total' => $current['total'], 'idle' => $current['idle']]);

        return [
            'usage_percent' => is_array($previous) ? $this->usage($previous, $current) : null,
            'cores' => $current['cores'],
        ];
    }

    /**
     * @return array{total: int, idle: int, cores: int}
     */
    private function read(): array
    {
        $stat = $this->proc->read('stat');

        if (preg_match('/^cpu\s+(.+)$/m', $stat, $match) !== 1) {
            throw MetricUnavailableException::malformed('stat');
        }

        $values = array_map(intval(...), preg_split('/\s+/', trim($match[1])) ?: []);

        if (count($values) < 4) {
            throw MetricUnavailableException::malformed('stat');
        }

        // user nice system idle iowait irq softirq steal; guest time is already counted in user.
        $total = array_sum(array_slice($values, 0, 8));
        $idle = $values[3] + ($values[4] ?? 0);

        return [
            'total' => $total,
            'idle' => $idle,
            'cores' => max(1, (int) preg_match_all('/^cpu\d+\s/m', $stat)),
        ];
    }

    /**
     * @param  array<string, mixed>  $previous
     * @param  array{total: int, idle: int, cores: int}  $current
     */
    private function usage(array $previous, array $current): ?float
    {
        if (! is_int($previous['total'] ?? null) || ! is_int($previous['idle'] ?? null)) {
            return null;
        }

        $total = $current['total'] - $previous['total'];
        $idle = $current['idle'] - $previous['idle'];

        // No elapsed ticks, or the counters reset after a reboot.
        if ($total <= 0 || $idle < 0) {
            return null;
        }

        return round(max(0, min(100, ($total - $idle) / $total * 100)), 2);
    }
}
