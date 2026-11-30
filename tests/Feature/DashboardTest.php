<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use ServerPulse\ServerPulse\ServerPulseServiceProvider;

beforeEach(function () {
    Route::get('login', fn (): string => 'login')->name('login');
});

it('redirects guests to log in', function () {
    $this->get('/server-pulse')->assertRedirect('/login');
});

it('forbids users the gate does not allow', function () {
    $this->actingAs(new GenericUser(['id' => 1]))->get('/server-pulse')->assertForbidden();
});

it('renders the dashboard with inlined assets and polling options', function () {
    Gate::define('viewServerPulse', fn (): bool => true);
    config()->set('server-pulse.dashboard.refresh_interval', 10);

    $this->actingAs(new GenericUser(['id' => 1]))
        ->get('/server-pulse')
        ->assertOk()
        ->assertSee('<title>Server Pulse</title>', false)
        ->assertSee('Chart.js v4.6.1', false)
        ->assertSee('Alpine.js v3.17.5', false)
        ->assertSee("Alpine.data('serverPulse'", false)
        ->assertSee('--sp-surface', false)
        ->assertSee('x-data="serverPulse(JSON.parse(', false)
        ->assertViewHas('options', [
            'metricsUrl' => 'http://localhost/server-pulse/api/metrics',
            'historyUrl' => 'http://localhost/server-pulse/api/history',
            'alertsUrl' => 'http://localhost/server-pulse/api/alerts',
            'applicationUrl' => 'http://localhost/server-pulse/api/application',
            'ranges' => ['1h', '6h', '24h', '7d'],
            'refreshInterval' => 10,
            'collectionInterval' => 5,
        ]);
});

it('publishes the views', function () {
    $paths = ServiceProvider::pathsToPublish(ServerPulseServiceProvider::class, 'server-pulse-views');

    expect($paths)->toHaveCount(1)
        ->and(array_values($paths)[0])->toBe(resource_path('views/vendor/server-pulse'))
        ->and(array_key_first($paths).'/dashboard.blade.php')->toBeFile();
});

it('only offers the live range without database history', function () {
    Gate::define('viewServerPulse', fn (): bool => true);
    config()->set('server-pulse.database.enabled', false);

    $this->actingAs(new GenericUser(['id' => 1]))
        ->get('/server-pulse')
        ->assertViewHas('options', fn (array $options): bool => $options['ranges'] === ['1h']);
});

it('sends security headers on the dashboard and API', function (string $uri) {
    Gate::define('viewServerPulse', fn (): bool => true);

    $this->actingAs(new GenericUser(['id' => 1]))
        ->get($uri)
        ->assertOk()
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Referrer-Policy', 'same-origin')
        ->assertHeader('Cache-Control', 'no-store, private');
})->with(['/server-pulse', '/server-pulse/api/metrics', '/server-pulse/api/history', '/server-pulse/api/alerts', '/server-pulse/api/application']);
