<?php

declare(strict_types=1);

namespace ServerPulse\ServerPulse\Collectors;

use ServerPulse\ServerPulse\Contracts\MetricCollector;
use ServerPulse\ServerPulse\Exceptions\MetricUnavailableException;
use ServerPulse\ServerPulse\Support\ProcFilesystem;

/**
 * Load averages from /proc/loadavg. Load is not CPU utilisation; compare it with the core count.
 */
class LoadCollector implements MetricCollector
{
    public function __construct(private readonly ProcFilesystem $proc) {}

    public function name(): string
    {
        return 'load';
    }

    public function collect(): array
    {
        $values = preg_split('/\s+/', trim($this->proc->read('loadavg'))) ?: [];

        if (count($values) < 3 || ! is_numeric($values[0]) || ! is_numeric($values[1]) || ! is_numeric($values[2])) {
            throw MetricUnavailableException::malformed('loadavg');
        }

        return [
            '1m' => (float) $values[0],
            '5m' => (float) $values[1],
            '15m' => (float) $values[2],
        ];
    }
}
