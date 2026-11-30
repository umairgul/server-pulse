<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use ServerPulse\ServerPulse\Collectors\UptimeCollector;
use ServerPulse\ServerPulse\Facades\ServerPulse;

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
