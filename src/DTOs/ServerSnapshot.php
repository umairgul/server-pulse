<?php

declare(strict_types=1);

namespace ServerPulse\ServerPulse\DTOs;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * @implements Arrayable<string, mixed>
 */
final readonly class ServerSnapshot implements Arrayable, JsonSerializable
{
    /**
     * @param  array<string, array<string, mixed>>  $metrics
     * @param  array<string, string>  $errors
     */
    public function __construct(
        public string $serverId,
        public CarbonImmutable $collectedAt,
        public array $metrics,
        public array $errors = [],
    ) {}

    /**
     * @param  array{server_id: string, collected_at: string, metrics: array<string, array<string, mixed>>, errors?: array<string, string>}  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            $data['server_id'],
            CarbonImmutable::parse($data['collected_at']),
            $data['metrics'],
            $data['errors'] ?? [],
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function metric(string $name): ?array
    {
        return $this->metrics[$name] ?? null;
    }

    /**
     * The compact values charted over time. "t" is the collection time in Unix milliseconds,
     * "disk" is the fullest partition, "rx" / "tx" are bytes per second, and "queue" is the backlog.
     *
     * @return array{t: int, cpu: float|null, memory: float|null, disk: float|null, rx: float|null, tx: float|null, load: float|null, queue: float|null}
     */
    public function toHistoryPoint(): array
    {
        $partitions = $this->metrics['disk']['partitions'] ?? [];
        $disk = is_array($partitions)
            ? array_filter(array_map(fn (mixed $partition): ?float => self::number(is_array($partition) ? ($partition['usage_percent'] ?? null) : null), $partitions), is_float(...))
            : [];

        return [
            't' => $this->collectedAt->getTimestampMs(),
            'cpu' => self::number($this->metrics['cpu']['usage_percent'] ?? null),
            'memory' => self::number($this->metrics['memory']['usage_percent'] ?? null),
            'disk' => $disk === [] ? null : max($disk),
            'rx' => self::number($this->metrics['network']['rx_bytes_per_second'] ?? null),
            'tx' => self::number($this->metrics['network']['tx_bytes_per_second'] ?? null),
            'load' => self::number($this->metrics['load']['1m'] ?? null),
            'queue' => self::number($this->metrics['queue']['total'] ?? null),
        ];
    }

    /**
     * @return array{server_id: string, collected_at: string, metrics: array<string, array<string, mixed>>, errors: array<string, string>}
     */
    public function toArray(): array
    {
        return [
            'server_id' => $this->serverId,
            'collected_at' => $this->collectedAt->toIso8601String(),
            'metrics' => $this->metrics,
            'errors' => $this->errors,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    private static function number(mixed $value): ?float
    {
        return is_int($value) || is_float($value) ? (float) $value : null;
    }
}
