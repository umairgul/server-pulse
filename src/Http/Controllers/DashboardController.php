<?php

declare(strict_types=1);

namespace ServerPulse\ServerPulse\Http\Controllers;

use Illuminate\Config\Repository;
use Illuminate\Contracts\View\Factory as ViewFactory;
use Illuminate\Contracts\View\View;
use RuntimeException;

class DashboardController
{
    private const string DIST = __DIR__.'/../../../resources/dist/';

    /**
     * Render the dashboard with its assets inlined, so it works without publishing
     * assets or loading anything from a CDN.
     */
    public function __invoke(Repository $config, ViewFactory $views): View
    {
        return $views->make('server-pulse::dashboard', [
            'options' => [
                'metricsUrl' => route('server-pulse.metrics'),
                'historyUrl' => route('server-pulse.history'),
                'alertsUrl' => route('server-pulse.alerts'),
                'applicationUrl' => $config->boolean('server-pulse.database.enabled') && $config->boolean('server-pulse.application.enabled')
                    ? route('server-pulse.application')
                    : null,
                'ranges' => $config->boolean('server-pulse.database.enabled')
                    ? ['1h', ...array_keys(MetricsController::STORED_RANGES)]
                    : ['1h'],
                'refreshInterval' => max(1, $config->integer('server-pulse.dashboard.refresh_interval', 5)),
                'collectionInterval' => max(1, $config->integer('server-pulse.collection_interval', 5)),
            ],
            'assets' => [
                'css' => $this->asset('server-pulse.css'),
                // The dashboard component registers on "alpine:init", so Alpine must load last.
                'scripts' => [
                    $this->asset('vendor/chart.umd.min.js'),
                    $this->asset('server-pulse.js'),
                    $this->asset('vendor/alpine.min.js'),
                ],
            ],
        ]);
    }

    private function asset(string $file): string
    {
        $contents = @file_get_contents(self::DIST.$file);

        if ($contents === false) {
            throw new RuntimeException("Server Pulse asset [{$file}] is missing.");
        }

        // Inlined into a <script> or <style> element; never let the content close it early.
        return str_ireplace(['</script', '</style'], ['<\/script', '<\/style'], $contents);
    }
}
