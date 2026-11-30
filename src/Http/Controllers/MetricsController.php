<?php

declare(strict_types=1);

namespace ServerPulse\ServerPulse\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use ServerPulse\ServerPulse\Services\MetricsManager;

/**
 * Serves stored metrics. Collection happens in the background command, never during a request.
 */
class MetricsController
{
    public function latest(MetricsManager $metrics): JsonResponse
    {
        return new JsonResponse(['data' => $metrics->latest()?->toArray()]);
    }

    /**
     * Chart points, optionally only those collected after the "since" Unix millisecond timestamp.
     */
    public function history(Request $request, MetricsManager $metrics): JsonResponse
    {
        $since = $request->filled('since') ? $request->integer('since') : null;

        return new JsonResponse(['data' => $metrics->history($since)]);
    }
}
