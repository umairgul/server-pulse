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
}
