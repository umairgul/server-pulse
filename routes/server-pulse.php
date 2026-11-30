<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Route;
use ServerPulse\ServerPulse\Http\Controllers\MetricsController;

Route::middleware(Config::array('server-pulse.dashboard.middleware', ['web', 'auth']))
    ->prefix(Config::string('server-pulse.dashboard.path', 'server-pulse'))
    ->name('server-pulse.')
    ->group(function (): void {
        Route::get('api/metrics', MetricsController::class)
            ->middleware('can:viewServerPulse')
            ->name('metrics');
    });
