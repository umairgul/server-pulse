<?php

declare(strict_types=1);

namespace ServerPulse\ServerPulse\Http\Controllers;

use Illuminate\Http\JsonResponse;
use ServerPulse\ServerPulse\Services\MetricsManager;

class MetricsController
{
    /**
     * Return the latest stored snapshot. Collection happens in the background command,
     * never during a request.
     */
    public function __invoke(MetricsManager $metrics): JsonResponse
    {
        return new JsonResponse(['data' => $metrics->latest()?->toArray()]);
    }
}
