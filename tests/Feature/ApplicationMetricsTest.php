<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Auth\GenericUser;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use ServerPulse\ServerPulse\Collectors\QueueCollector;
use ServerPulse\ServerPulse\DTOs\ServerSnapshot;
use ServerPulse\ServerPulse\Models\Alert;
use ServerPulse\ServerPulse\Models\Event;
use ServerPulse\ServerPulse\Models\Snapshot;
use ServerPulse\ServerPulse\Services\ApplicationRecorder;
use ServerPulse\ServerPulse\Services\HistoryRecorder;
use ServerPulse\ServerPulse\Services\MetricsStore;

/**
 * @param  array<string, int>  $counters
 */
function countersFor(string $time, array $counters): void
{
    $window = intdiv(Date::parse($time)->getTimestamp(), 60) * 60;

    foreach ($counters as $name => $value) {
        app(MetricsStore::class)->increment($window, $name, $value);
    }
}

it('rolls application counters into the minute row and clears them', function () {
    recordAt('2026-11-30 10:00:00', cpu: 10);
    countersFor('2026-11-30 10:00:00', [
        'requests' => 40, 'request_errors' => 2, 'request_ms' => 4000, 'slow_requests' => 1,
        'queries' => 120, 'slow_queries' => 3, 'jobs_processed' => 9, 'jobs_failed' => 1, 'job_ms' => 2500, 'exceptions' => 2,
    ]);
    recordAt('2026-11-30 10:01:00', cpu: 10);

    expect(Snapshot::query()->sole()->toApplicationPoint())->toMatchArray([
        'requests' => 40,
        'errors' => 2,
        'error_rate' => 5.0,
        'response_ms' => 100.0,
        'slow_requests' => 1,
        'queries' => 120,
        'slow_queries' => 3,
        'jobs_processed' => 9,
        'jobs_failed' => 1,
        'job_ms' => 250.0,
        'exceptions' => 2,
    ])->and(app(MetricsStore::class)->counters(Date::parse('2026-11-30 10:00:00')->getTimestamp(), ApplicationRecorder::COUNTERS))
        ->each->toBe(0);
});

it('stores the peak queue backlog for the minute', function () {
    foreach (['10:00:00' => 3, '10:00:20' => 12, '10:00:40' => 5] as $time => $size) {
        $snapshot = new ServerSnapshot('test-server', CarbonImmutable::parse("2026-11-30 {$time}"), ['queue' => ['total' => $size]]);
        Date::setTestNow($snapshot->collectedAt);
        app(MetricsStore::class)->pushHistory($snapshot->toHistoryPoint());
        app(HistoryRecorder::class)->record($snapshot);
    }

    recordAt('2026-11-30 10:01:00');

    expect(Snapshot::query()->sole()->queue)->toBe(12);
});

it('leaves application columns empty when application monitoring is off', function () {
    config()->set('server-pulse.application.enabled', false);

    recordAt('2026-11-30 10:00:00', cpu: 10);
    recordAt('2026-11-30 10:01:00', cpu: 10);

    expect(Snapshot::query()->sole())->requests->toBeNull()->response_ms->toBeNull();
});

it('alerts on the HTTP error rate once a minute has enough requests', function () {
    Notification::fake();

    recordAt('2026-11-30 10:00:00', cpu: 10);
    countersFor('2026-11-30 10:00:00', ['requests' => 10, 'request_errors' => 9]);
    recordAt('2026-11-30 10:01:00', cpu: 10);

    expect(Alert::query()->count())->toBe(0);

    countersFor('2026-11-30 10:01:00', ['requests' => 50, 'request_errors' => 10]);
    recordAt('2026-11-30 10:02:00', cpu: 10);

    expect(Alert::query()->sole())->metric->toBe('error_rate')->severity->toBe('critical')->actual_value->toBe(20.0);
});

it('reports the queue backlog', function () {
    config()->set('queue.default', 'sync');

    expect(app(QueueCollector::class)->collect())->toBe([
        'connection' => 'sync',
        'queues' => [['name' => 'default', 'size' => 0]],
        'total' => 0,
    ]);
});

it('serves application series and the most frequent events', function () {
    Gate::define('viewServerPulse', fn (): bool => true);
    $this->travelTo('2026-11-30 12:00:00');

    Snapshot::query()->create(['server_id' => 'test-server', 'collected_at' => '2026-11-30 11:58:00', 'period_seconds' => 60, 'samples' => 12, 'requests' => 100, 'request_errors' => 4, 'response_ms' => 87.5]);

    foreach (['11:10', '11:20', '11:30'] as $minute) {
        Event::query()->create(['server_id' => 'test-server', 'type' => Event::SLOW_QUERY, 'fingerprint' => 'q1', 'label' => 'select * from users', 'location' => 'app/Foo.php:12', 'duration_ms' => 600, 'occurred_at' => "2026-11-30 {$minute}:00"]);
    }
    Event::query()->create(['server_id' => 'test-server', 'type' => Event::SLOW_QUERY, 'fingerprint' => 'q2', 'label' => 'select * from orders', 'duration_ms' => 1500, 'occurred_at' => '2026-11-30 11:40:00']);
    Event::query()->create(['server_id' => 'test-server', 'type' => Event::SLOW_QUERY, 'fingerprint' => 'q3', 'label' => 'too old', 'duration_ms' => 900, 'occurred_at' => '2026-11-30 09:00:00']);
    Event::query()->create(['server_id' => 'other-server', 'type' => Event::EXCEPTION, 'fingerprint' => 'e1', 'label' => 'Other', 'occurred_at' => '2026-11-30 11:40:00']);

    $this->actingAs(new GenericUser(['id' => 1]))
        ->getJson('/server-pulse/api/application?range=1h')
        ->assertOk()
        ->assertJsonPath('data.series.0.requests', 100)
        ->assertJsonPath('data.series.0.error_rate', 4)
        ->assertJsonPath('data.series.0.response_ms', 87.5)
        ->assertJsonPath('data.top.slow_query.0.label', 'select * from users')
        ->assertJsonPath('data.top.slow_query.0.count', 3)
        ->assertJsonPath('data.top.slow_query.0.max_ms', 600)
        ->assertJsonPath('data.top.slow_query.0.location', 'app/Foo.php:12')
        ->assertJsonPath('data.top.slow_query.1.label', 'select * from orders')
        ->assertJsonCount(2, 'data.top.slow_query')
        ->assertJsonCount(0, 'data.top.exception');
});

it('returns no application data when it is disabled and rejects unknown ranges', function () {
    Gate::define('viewServerPulse', fn (): bool => true);
    $user = new GenericUser(['id' => 1]);

    $this->actingAs($user)->getJson('/server-pulse/api/application?range=1y')->assertUnprocessable();

    config()->set('server-pulse.application.enabled', false);

    $this->actingAs($user)->getJson('/server-pulse/api/application')->assertExactJson(['data' => null]);
});

it('prunes old events', function () {
    config()->set('server-pulse.database.retention_days', 1);
    Event::query()->create(['server_id' => 'test-server', 'type' => Event::EXCEPTION, 'fingerprint' => 'old', 'label' => 'Old', 'occurred_at' => '2026-11-27 10:00:00']);

    recordAt('2026-11-30 10:00:00', cpu: 10);
    recordAt('2026-11-30 10:01:00', cpu: 10);

    expect(Event::query()->count())->toBe(0);
});
