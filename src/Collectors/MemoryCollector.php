<?php

declare(strict_types=1);

namespace ServerPulse\ServerPulse\Collectors;

use ServerPulse\ServerPulse\Contracts\MetricCollector;
use ServerPulse\ServerPulse\Exceptions\MetricUnavailableException;
use ServerPulse\ServerPulse\Support\ProcFilesystem;

/**
 * RAM and swap from /proc/meminfo, in bytes. "Used" is based on MemAvailable,
 * which accounts for reclaimable cache, rather than MemFree.
 */
class MemoryCollector implements MetricCollector
{
    public function __construct(private readonly ProcFilesystem $proc) {}

    public function name(): string
    {
        return 'memory';
    }

    public function collect(): array
    {
        preg_match_all('/^(\w+(?:\(\w+\))?):\s+(\d+)(?:\s+kB)?$/m', $this->proc->read('meminfo'), $matches, PREG_SET_ORDER);

        $info = [];

        foreach ($matches as $match) {
            $info[$match[1]] = (int) $match[2] * 1024;
        }

        if (! isset($info['MemTotal'], $info['MemAvailable']) || $info['MemTotal'] <= 0) {
            throw MetricUnavailableException::malformed('meminfo');
        }

        $total = $info['MemTotal'];
        $available = min($total, $info['MemAvailable']);
        $swapTotal = $info['SwapTotal'] ?? 0;
        $swapFree = min($swapTotal, $info['SwapFree'] ?? 0);

        return [
            'total' => $total,
            'available' => $available,
            'used' => $total - $available,
            'free' => $info['MemFree'] ?? 0,
            'buffers' => $info['Buffers'] ?? 0,
            'cached' => $info['Cached'] ?? 0,
            'usage_percent' => round(($total - $available) / $total * 100, 2),
            'swap_total' => $swapTotal,
            'swap_free' => $swapFree,
            'swap_used' => $swapTotal - $swapFree,
            'swap_usage_percent' => $swapTotal > 0 ? round(($swapTotal - $swapFree) / $swapTotal * 100, 2) : null,
        ];
    }
}
