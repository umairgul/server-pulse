<?php

declare(strict_types=1);

namespace ServerPulse\ServerPulse\Support;

use Illuminate\Config\Repository;
use ServerPulse\ServerPulse\Exceptions\MetricUnavailableException;

class ProcFilesystem
{
    public function __construct(private readonly Repository $config) {}

    /**
     * Read a file relative to the configured procfs root, e.g. "stat" or "net/dev".
     *
     * @throws MetricUnavailableException
     */
    public function read(string $file): string
    {
        $path = $this->root().'/'.$file;

        $contents = is_file($path) && is_readable($path) ? @file_get_contents($path) : false;

        if ($contents === false || $contents === '') {
            throw MetricUnavailableException::unreadable($path);
        }

        return $contents;
    }

    /**
     * List running processes with their command name and full command line.
     *
     * Processes that exit while being read, or that the current user may not inspect,
     * are skipped.
     *
     * @return list<array{pid: int, comm: string, cmdline: string}>
     *
     * @throws MetricUnavailableException
     */
    public function processes(): array
    {
        $root = $this->root();
        $processes = [];

        foreach (@scandir($root) ?: [] as $entry) {
            if (! ctype_digit($entry)) {
                continue;
            }

            $comm = @file_get_contents("{$root}/{$entry}/comm");

            if ($comm === false) {
                continue;
            }

            $cmdline = @file_get_contents("{$root}/{$entry}/cmdline");

            $processes[] = [
                'pid' => (int) $entry,
                'comm' => trim($comm),
                'cmdline' => trim(str_replace("\0", ' ', $cmdline === false ? '' : $cmdline)),
            ];
        }

        if ($processes === []) {
            throw MetricUnavailableException::unreadable($root.'/[pid]');
        }

        return $processes;
    }

    private function root(): string
    {
        return rtrim($this->config->string('server-pulse.proc_path', '/proc'), '/\\');
    }
}
