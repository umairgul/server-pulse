<?php

declare(strict_types=1);

namespace ServerPulse\ServerPulse\Events;

use Illuminate\Foundation\Events\Dispatchable;
use ServerPulse\ServerPulse\Models\Alert;

/**
 * Dispatched when a metric returns below its warning threshold.
 */
class AlertResolved
{
    use Dispatchable;

    public function __construct(public readonly Alert $alert) {}
}
