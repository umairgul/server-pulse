<?php

declare(strict_types=1);

namespace ServerPulse\ServerPulse\Facades;

use Illuminate\Support\Facades\Facade;
use ServerPulse\ServerPulse\Services\MetricsManager;

/**
 * @method static \ServerPulse\ServerPulse\DTOs\ServerSnapshot collect()
 * @method static \ServerPulse\ServerPulse\DTOs\ServerSnapshot|null latest()
 * @method static list<\ServerPulse\ServerPulse\Contracts\MetricCollector> collectors()
 *
 * @see MetricsManager
 */
class ServerPulse extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return MetricsManager::class;
    }
}
