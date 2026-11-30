<?php

declare(strict_types=1);

namespace ServerPulse\ServerPulse\Collectors;

use Illuminate\Config\Repository;
use Illuminate\Contracts\Queue\Factory as QueueFactory;
use ServerPulse\ServerPulse\Contracts\MetricCollector;

/**
 * Pending job counts (backlog) for the configured queues.
 */
class QueueCollector implements MetricCollector
{
    public function __construct(
        private readonly QueueFactory $queue,
        private readonly Repository $config,
    ) {}

    public function name(): string
    {
        return 'queue';
    }

    public function collect(): array
    {
        /** @var string|null $connection */
        $connection = $this->config->get('server-pulse.collectors.'.self::class.'.connection');

        /** @var list<string> $names */
        $names = $this->config->array('server-pulse.collectors.'.self::class.'.queues', ['default']);

        $queue = $this->queue->connection($connection);
        $queues = [];

        foreach ($names as $name) {
            $queues[] = ['name' => $name, 'size' => $queue->size($name)];
        }

        return [
            'connection' => $connection ?? $this->config->string('queue.default', 'sync'),
            'queues' => $queues,
            'total' => array_sum(array_column($queues, 'size')),
        ];
    }
}
