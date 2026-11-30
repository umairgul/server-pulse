<?php

declare(strict_types=1);

namespace ServerPulse\ServerPulse\Services;

use Illuminate\Config\Repository as Config;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Cache\Repository as Cache;
use ServerPulse\ServerPulse\DTOs\ServerSnapshot;

/**
 * Keeps live metrics in a Laravel cache store, namespaced per server.
 */
class MetricsStore
{
    public function __construct(
        private readonly CacheFactory $cache,
        private readonly Config $config,
    ) {}

    public function putLatest(ServerSnapshot $snapshot): void
    {
        $this->store()->put($this->key('latest'), $snapshot->toArray(), $this->ttl());
    }

    public function latest(): ?ServerSnapshot
    {
        $data = $this->store()->get($this->key('latest'));

        /** @var array{server_id: string, collected_at: string, metrics: array<string, array<string, mixed>>, errors?: array<string, string>}|null $data */
        return is_array($data) ? ServerSnapshot::fromArray($data) : null;
    }

    /**
     * Append a chart point, keeping only the most recent configured number of points.
     *
     * @param  array<string, int|float|null>  $point
     */
    public function pushHistory(array $point): void
    {
        $max = max(1, $this->config->integer('server-pulse.storage.history_points', 720));

        $history = [...$this->history(), $point];

        $this->store()->put(
            $this->key('history'),
            array_slice($history, -$max),
            max(3600, $max * $this->config->integer('server-pulse.collection_interval', 5) * 2),
        );
    }

    /**
     * @return list<array<string, int|float|null>>
     */
    public function history(): array
    {
        /** @var list<array<string, int|float|null>>|null $history */
        $history = $this->store()->get($this->key('history'));

        return $history ?? [];
    }

    /**
     * Atomically add to an application counter for the aggregation window starting at $window.
     */
    public function increment(int $window, string $counter, int $by = 1): void
    {
        $key = $this->key("counter:{$window}:{$counter}");
        $store = $this->store();

        // "add" only sets the key (with an expiry) when it is missing, so the increment
        // that follows never creates a counter without a TTL.
        $store->add($key, 0, max(600, $this->config->integer('server-pulse.database.aggregate_seconds', 60) * 10));
        $store->increment($key, $by);
    }

    /**
     * @param  list<string>  $names
     * @return array<string, int>
     */
    public function counters(int $window, array $names): array
    {
        $counters = [];

        foreach ($names as $name) {
            $value = $this->store()->get($this->key("counter:{$window}:{$name}"));
            $counters[$name] = is_numeric($value) ? (int) $value : 0;
        }

        return $counters;
    }

    /**
     * @param  list<string>  $names
     */
    public function forgetCounters(int $window, array $names): void
    {
        foreach ($names as $name) {
            $this->store()->forget($this->key("counter:{$window}:{$name}"));
        }
    }

    /**
     * Read the counters a collector stored during the previous collection.
     *
     * @return array<string, mixed>|null
     */
    public function previous(string $collector): ?array
    {
        $data = $this->store()->get($this->key("previous:{$collector}"));

        /** @var array<string, mixed>|null $data */
        return is_array($data) ? $data : null;
    }

    /**
     * @param  array<string, mixed>  $counters
     * @param  int|null  $ttl  Seconds; defaults to a few collection intervals.
     */
    public function putPrevious(string $collector, array $counters, ?int $ttl = null): void
    {
        $this->store()->put($this->key("previous:{$collector}"), $counters, max($ttl ?? 0, $this->ttl()));
    }

    private function store(): Cache
    {
        /** @var string|null $store */
        $store = $this->config->get('server-pulse.storage.store');

        return $this->cache->store($store);
    }

    private function key(string $suffix): string
    {
        return implode(':', [
            $this->config->string('server-pulse.storage.prefix', 'server-pulse'),
            $this->config->string('server-pulse.server_id', 'default'),
            $suffix,
        ]);
    }

    /**
     * Keep live data long enough to survive a few missed collections, but no longer.
     */
    private function ttl(): int
    {
        return max(60, $this->config->integer('server-pulse.collection_interval', 5) * 12);
    }
}
