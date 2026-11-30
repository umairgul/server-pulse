<?php

declare(strict_types=1);

namespace ServerPulse\ServerPulse\Collectors;

use Illuminate\Config\Repository;
use Illuminate\Support\Str;
use ServerPulse\ServerPulse\Contracts\MetricCollector;
use ServerPulse\ServerPulse\Support\ProcFilesystem;

/**
 * Whether known services have running processes, and how many queue workers run.
 *
 * This checks that a process exists, not that the service answers requests.
 */
class ServicesCollector implements MetricCollector
{
    public function __construct(
        private readonly ProcFilesystem $proc,
        private readonly Repository $config,
    ) {}

    public function name(): string
    {
        return 'services';
    }

    public function collect(): array
    {
        $processes = $this->proc->processes();

        /** @var array<string, list<string>> $configured */
        $configured = $this->config->array('server-pulse.collectors.'.self::class.'.services', []);

        /** @var list<string> $workerPatterns */
        $workerPatterns = $this->config->array('server-pulse.collectors.'.self::class.'.queue_workers', []);

        $services = [];

        foreach ($configured as $name => $patterns) {
            // Kernel process names are truncated to 15 characters.
            $count = count(array_filter($processes, fn (array $process): bool => Str::is($patterns, $process['comm'])));

            $services[] = [
                'name' => $name,
                'running' => $count > 0,
                'processes' => $count,
            ];
        }

        return [
            'services' => $services,
            'queue_workers' => $workerPatterns === [] ? null : count(array_filter(
                $processes,
                fn (array $process): bool => Str::contains($process['cmdline'], $workerPatterns),
            )),
            'processes' => count($processes),
        ];
    }
}
