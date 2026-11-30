<?php

declare(strict_types=1);

namespace ServerPulse\ServerPulse\Exceptions;

use RuntimeException;

class MetricUnavailableException extends RuntimeException
{
    public static function unreadable(string $source): self
    {
        return new self("Unable to read [{$source}]. Server Pulse requires a Linux procfs.");
    }

    public static function malformed(string $source): self
    {
        return new self("Unable to parse [{$source}].");
    }
}
