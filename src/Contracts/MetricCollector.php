<?php

declare(strict_types=1);

namespace ServerPulse\ServerPulse\Contracts;

use ServerPulse\ServerPulse\Exceptions\MetricUnavailableException;

interface MetricCollector
{
    /**
     * The key the collected metrics are stored under in a snapshot.
     */
    public function name(): string;

    /**
     * Collect normalized metrics.
     *
     * @return array<string, mixed>
     *
     * @throws MetricUnavailableException
     */
    public function collect(): array;
}
