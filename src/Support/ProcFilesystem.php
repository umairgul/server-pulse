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
        $path = rtrim($this->config->string('server-pulse.proc_path', '/proc'), '/\\').'/'.$file;

        $contents = is_file($path) && is_readable($path) ? @file_get_contents($path) : false;

        if ($contents === false || $contents === '') {
            throw MetricUnavailableException::unreadable($path);
        }

        return $contents;
    }
}
