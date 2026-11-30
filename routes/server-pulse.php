<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Route;
use ServerPulse\ServerPulse\Http\Controllers\DashboardController;
use ServerPulse\ServerPulse\Http\Controllers\MetricsController;
use ServerPulse\ServerPulse\Http\Middleware\SecurityHeaders;

Route::middleware([...Config::array('server-pulse.dashboard.middleware', ['web', 'auth']), 'can:viewServerPulse', SecurityHeaders::class])
    ->prefix(Config::string('server-pulse.dashboard.path', 'server-pulse'))
    ->name('server-pulse.')
    ->group(function (): void {
        Route::get('/', DashboardController::class)->name('dashboard');
        Route::get('api/metrics', [MetricsController::class, 'latest'])->name('metrics');
        Route::get('api/history', [MetricsController::class, 'history'])->name('history');
        Route::get('api/alerts', [MetricsController::class, 'alerts'])->name('alerts');
        Route::get('api/application', [MetricsController::class, 'application'])->name('application');
    });
