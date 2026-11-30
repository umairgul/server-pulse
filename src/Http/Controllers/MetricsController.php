<?php

declare(strict_types=1);

namespace ServerPulse\ServerPulse\Http\Controllers;

use Illuminate\Config\Repository;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use ServerPulse\ServerPulse\Models\Alert;
use ServerPulse\ServerPulse\Services\MetricsManager;

/**
 * Serves stored metrics. Collection happens in the background command, never during a request.
 */
class MetricsController
{
    /**
     * Chart ranges served from the database, in seconds. "1h" is served from the live cache.
     */
    public const array STORED_RANGES = ['6h' => 21_600, '24h' => 86_400, '7d' => 604_800];

    public function latest(MetricsManager $metrics): JsonResponse
    {
        return new JsonResponse(['data' => $metrics->latest()?->toArray()]);
    }

    /**
     * Chart points. The live range accepts "since" (Unix milliseconds) to return only newer
     * points; stored ranges are read from the database and downsampled.
     */
    public function history(Request $request, MetricsManager $metrics, Repository $config): JsonResponse
    {
        $range = $request->string('range', '1h')->toString();

        if ($range === '1h') {
            $since = $request->filled('since') ? $request->integer('since') : null;

            return new JsonResponse(['data' => $metrics->history($since)]);
        }

        if (! isset(self::STORED_RANGES[$range])) {
            return new JsonResponse(['message' => 'The range must be one of: 1h, '.implode(', ', array_keys(self::STORED_RANGES)).'.'], 422);
        }

        if (! $config->boolean('server-pulse.database.enabled')) {
            return new JsonResponse(['message' => 'Database history is disabled.'], 404);
        }

        try {
            return new JsonResponse(['data' => $metrics->storedHistory(self::STORED_RANGES[$range])]);
        } catch (QueryException) {
            return new JsonResponse(['message' => 'Metric history is unavailable. Have the Server Pulse migrations been run?'], 503);
        }
    }

    /**
     * Per-minute application metrics and the most frequent slow requests, slow queries,
     * exceptions, and failed jobs for the range.
     */
    public function application(Request $request, MetricsManager $metrics, Repository $config): JsonResponse
    {
        $ranges = ['1h' => 3600, ...self::STORED_RANGES];
        $range = $request->string('range', '1h')->toString();

        if (! isset($ranges[$range])) {
            return new JsonResponse(['message' => 'The range must be one of: '.implode(', ', array_keys($ranges)).'.'], 422);
        }

        if (! $config->boolean('server-pulse.database.enabled') || ! $config->boolean('server-pulse.application.enabled')) {
            return new JsonResponse(['data' => null]);
        }

        try {
            return new JsonResponse(['data' => [
                'series' => $metrics->applicationHistory($ranges[$range]),
                'top' => $metrics->topEvents($ranges[$range]),
            ]]);
        } catch (QueryException) {
            return new JsonResponse(['message' => 'Application metrics are unavailable. Have the Server Pulse migrations been run?'], 503);
        }
    }

    /**
     * Open alerts and the most recently resolved ones for this server.
     */
    public function alerts(Repository $config): JsonResponse
    {
        if (! $config->boolean('server-pulse.database.enabled') || ! $config->boolean('server-pulse.alerts.enabled')) {
            return new JsonResponse(['data' => ['active' => [], 'recent' => []]]);
        }

        $serverId = $config->string('server-pulse.server_id', 'default');

        try {
            $active = Alert::query()->active()->where('server_id', $serverId)->latest('triggered_at')->get();
            $recent = Alert::query()
                ->where('server_id', $serverId)
                ->whereNotNull('resolved_at')
                ->where('resolved_at', '>=', Date::now()->subDay())
                ->latest('resolved_at')
                ->limit(10)
                ->get();
        } catch (QueryException) {
            return new JsonResponse(['message' => 'Alerts are unavailable. Have the Server Pulse migrations been run?'], 503);
        }

        return new JsonResponse(['data' => [
            'active' => $active->map(fn (Alert $alert): array => $alert->toDashboardArray())->all(),
            'recent' => $recent->map(fn (Alert $alert): array => $alert->toDashboardArray())->all(),
        ]]);
    }
}
