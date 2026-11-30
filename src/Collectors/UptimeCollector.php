<?php

declare(strict_types=1);

namespace ServerPulse\ServerPulse\Collectors;

use ServerPulse\ServerPulse\Contracts\MetricCollector;
use ServerPulse\ServerPulse\Exceptions\MetricUnavailableException;
use ServerPulse\ServerPulse\Support\ProcFilesystem;

/**
 * Seconds since boot from /proc/uptime.
 */
class UptimeCollector implements MetricCollector
{
    public function __construct(private readonly ProcFilesystem $proc) {}

    public function name(): string
    {
        return 'uptime';
    }

    public function collect(): array
    {
        $seconds = strtok(trim($this->proc->read('uptime')), ' ');

        if (! is_numeric($seconds)) {
            throw MetricUnavailableException::malformed('uptime');
        }

        return ['seconds' => (int) $seconds];
    }
}
