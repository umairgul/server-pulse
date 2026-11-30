<?php

declare(strict_types=1);

namespace ServerPulse\ServerPulse\Collectors;

use Illuminate\Config\Repository;
use ServerPulse\ServerPulse\Contracts\MetricCollector;
use ServerPulse\ServerPulse\Exceptions\MetricUnavailableException;

/**
 * Disk capacity for each configured path. Only the configured paths are inspected.
 */
class DiskCollector implements MetricCollector
{
    public function __construct(private readonly Repository $config) {}

    public function name(): string
    {
        return 'disk';
    }

    public function collect(): array
    {
        /** @var list<string> $paths */
        $paths = $this->config->array('server-pulse.collectors.'.self::class.'.paths', ['/']);

        $disks = [];
        $seen = [];

        foreach ($paths as $path) {
            $total = @disk_total_space($path);
            $free = @disk_free_space($path);

            if ($total === false || $free === false || $total <= 0) {
                throw MetricUnavailableException::unreadable($path);
            }

            // Paths on the same filesystem report identical figures; list them once.
            $stat = @stat($path);
            $device = $stat === false ? $path : (string) $stat['dev'];

            if (isset($seen[$device])) {
                continue;
            }

            $seen[$device] = true;
            $used = $total - $free;

            $disks[] = [
                'path' => $path,
                'total' => (int) $total,
                'used' => (int) $used,
                'free' => (int) $free,
                'usage_percent' => round($used / $total * 100, 2),
            ];
        }

        return ['partitions' => $disks];
    }
}
