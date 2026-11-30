<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Auth\GenericUser;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use ServerPulse\ServerPulse\Collectors\UptimeCollector;
use ServerPulse\ServerPulse\Facades\ServerPulse;
use ServerPulse\ServerPulse\Models\Alert;
use ServerPulse\ServerPulse\Models\Snapshot;
use ServerPulse\ServerPulse\Services\MetricsManager;

function apiUser(): GenericUser
{
    return new GenericUser(['id' => 1]);
}

beforeEach(function () {
    Route::get('login', fn (): string => 'login')->name('login');
});

it('registers the metrics route under the configured path', function () {
    expect(route('server-pulse.metrics', absolute: false))->toBe('/server-pulse/api/metrics');
});

it('redirects guests to log in', function () {
    $this->get('/server-pulse/api/metrics')->assertRedirect('/login');
});

it('forbids authenticated users outside the local environment by default', function () {
    $this->actingAs(apiUser())->get('/server-pulse/api/metrics')->assertForbidden();
});

it('lets the application authorize users through the gate', function () {
    Gate::define('viewServerPulse', fn (GenericUser $user): bool => $user->getAuthIdentifier() === 1);

    $this->actingAs(apiUser())
        ->getJson('/server-pulse/api/metrics')
        ->assertOk()
        ->assertExactJson(['data' => null]);
});

it('returns the latest stored snapshot', function () {
    Gate::define('viewServerPulse', fn (): bool => true);
    config()->set('server-pulse.collectors', [UptimeCollector::class => ['enabled' => true]]);
    $this->fakeProc(['uptime' => procFixtures()['uptime']]);

    $snapshot = ServerPulse::collect();

    $this->actingAs(apiUser())
        ->getJson('/server-pulse/api/metrics')
        ->assertOk()
        ->assertJsonPath('data.server_id', 'test-server')
        ->assertJsonPath('data.collected_at', $snapshot->collectedAt->toIso8601String())
        ->assertJsonPath('data.metrics.uptime.seconds', 93784);
});

it('returns chart history, optionally only points after a timestamp', function () {
    Gate::define('viewServerPulse', fn (): bool => true);
    config()->set('server-pulse.collectors', []);
    $this->freezeTime();

    $first = ServerPulse::collect()->toHistoryPoint();
    $this->travel(5)->seconds();
    $second = ServerPulse::collect()->toHistoryPoint();

    $this->actingAs(apiUser())
        ->getJson('/server-pulse/api/history')
        ->assertOk()
        ->assertExactJson(['data' => [$first, $second]]);

    $this->actingAs(apiUser())
        ->getJson('/server-pulse/api/history?since='.$first['t'])
        ->assertOk()
        ->assertExactJson(['data' => [$second]]);
});

it('protects the history endpoint with the gate', function () {
    $this->actingAs(apiUser())->getJson('/server-pulse/api/history')->assertForbidden();
});

it('serves stored ranges from the database', function () {
    Gate::define('viewServerPulse', fn (): bool => true);
    $this->travelTo('2026-11-30 12:00:00');

    Snapshot::query()->create(['server_id' => 'test-server', 'collected_at' => '2026-11-30 11:00:00', 'period_seconds' => 60, 'samples' => 12, 'cpu' => 12.5, 'memory' => 40, 'disk' => 70]);
    Snapshot::query()->create(['server_id' => 'test-server', 'collected_at' => '2026-11-29 11:00:00', 'period_seconds' => 60, 'samples' => 12, 'cpu' => 99]);
    Snapshot::query()->create(['server_id' => 'other-server', 'collected_at' => '2026-11-30 11:30:00', 'period_seconds' => 60, 'samples' => 12, 'cpu' => 99]);

    $this->actingAs(apiUser())
        ->getJson('/server-pulse/api/history?range=6h')
        ->assertOk()
        ->assertExactJson(['data' => [[
            't' => CarbonImmutable::parse('2026-11-30 11:00:00')->getTimestampMs(),
            'cpu' => 12.5, 'memory' => 40, 'disk' => 70, 'rx' => null, 'tx' => null, 'load' => null,
        ]]]);
});

it('downsamples long stored ranges', function () {
    $this->travelTo('2026-11-30 12:00:00');

    foreach (range(1, 10) as $minute) {
        Snapshot::query()->create(['server_id' => 'test-server', 'collected_at' => now()->subMinutes(11 - $minute), 'period_seconds' => 60, 'samples' => 1, 'cpu' => (float) $minute, 'disk' => (float) $minute]);
    }

    $points = app(MetricsManager::class)->storedHistory(3600, maxPoints: 5);

    expect($points)->toHaveCount(5)
        ->and($points[0])->cpu->toBe(1.5)->disk->toBe(2.0);
});

it('rejects unknown ranges and disabled database history', function () {
    Gate::define('viewServerPulse', fn (): bool => true);

    $this->actingAs(apiUser())->getJson('/server-pulse/api/history?range=1y')->assertUnprocessable();

    config()->set('server-pulse.database.enabled', false);

    $this->actingAs(apiUser())->getJson('/server-pulse/api/history?range=24h')->assertNotFound();
});

it('lists active and recently resolved alerts for this server', function () {
    Gate::define('viewServerPulse', fn (): bool => true);
    $this->travelTo('2026-11-30 12:00:00');

    $active = Alert::query()->create(['server_id' => 'test-server', 'metric' => 'disk', 'severity' => 'critical', 'threshold' => 95, 'actual_value' => 96.5, 'triggered_at' => '2026-11-30 11:00:00']);
    Alert::query()->create(['server_id' => 'test-server', 'metric' => 'cpu', 'severity' => 'warning', 'threshold' => 80, 'actual_value' => 85, 'triggered_at' => '2026-11-30 10:00:00', 'resolved_at' => '2026-11-30 10:30:00']);
    Alert::query()->create(['server_id' => 'test-server', 'metric' => 'cpu', 'severity' => 'warning', 'threshold' => 80, 'actual_value' => 85, 'triggered_at' => '2026-11-20 10:00:00', 'resolved_at' => '2026-11-20 10:30:00']);
    Alert::query()->create(['server_id' => 'other-server', 'metric' => 'cpu', 'severity' => 'critical', 'threshold' => 95, 'actual_value' => 99, 'triggered_at' => '2026-11-30 11:00:00']);

    $this->actingAs(apiUser())
        ->getJson('/server-pulse/api/alerts')
        ->assertOk()
        ->assertJsonCount(1, 'data.active')
        ->assertJsonPath('data.active.0.id', $active->id)
        ->assertJsonPath('data.active.0.actual_value', 96.5)
        ->assertJsonCount(1, 'data.recent')
        ->assertJsonPath('data.recent.0.metric', 'cpu');
});

it('returns no alerts when alerts are disabled', function () {
    Gate::define('viewServerPulse', fn (): bool => true);
    config()->set('server-pulse.alerts.enabled', false);

    $this->actingAs(apiUser())->getJson('/server-pulse/api/alerts')->assertExactJson(['data' => ['active' => [], 'recent' => []]]);
});
