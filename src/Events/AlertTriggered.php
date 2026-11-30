<?php

declare(strict_types=1);

namespace ServerPulse\ServerPulse\Events;

use Illuminate\Foundation\Events\Dispatchable;
use ServerPulse\ServerPulse\Models\Alert;

/**
 * Dispatched when a metric first crosses a threshold, and when it escalates from warning to critical.
 */
class AlertTriggered
{
    use Dispatchable;

    public function __construct(
        public readonly Alert $alert,
        public readonly bool $escalated = false,
    ) {}
}
