<?php

declare(strict_types=1);

namespace ServerPulse\ServerPulse\Services;

use Illuminate\Config\Repository as Config;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\Date;
use InvalidArgumentException;
use ServerPulse\ServerPulse\Contracts\MetricCollector;
use ServerPulse\ServerPulse\DTOs\ServerSnapshot;
use Throwable;

class MetricsManager
{
    public function __construct(
        private readonly Container $container,
        private readonly MetricsStore $store,
        private readonly Config $config,
    ) {}

    /**
     * Run every enabled collector, store the snapshot as the latest one, and return it.
     *
     * A failing collector is recorded in the snapshot's errors and never stops the others.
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
