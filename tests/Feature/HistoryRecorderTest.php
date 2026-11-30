<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Schema;
use ServerPulse\ServerPulse\Facades\ServerPulse;
use ServerPulse\ServerPulse\Models\Alert;
use ServerPulse\ServerPulse\Models\Snapshot;

it('writes one averaged row when an aggregation period completes', function () {
    recordAt('2026-11-30 10:00:00', cpu: 10, memory: 40, disk: 70);
    recordAt('2026-11-30 10:00:20', cpu: 30, memory: 42, disk: 71);
    recordAt('2026-11-30 10:00:40', cpu: 50, memory: 44, disk: 70);

    expect(Snapshot::query()->count())->toBe(0);

    recordAt('2026-11-30 10:01:00', cpu: 99);

    $row = Snapshot::query()->sole();

    expect($row)
        ->server_id->toBe('test-server')
        ->period_seconds->toBe(60)
        ->samples->toBe(3)
        ->cpu->toBe(30.0)
        ->cpu_max->toBe(50.0)
        ->memory->toBe(42.0)
        ->disk->toBe(71.0)
        ->network_rx->toBeNull()
        ->and($row->collected_at->toDateTimeString())->toBe('2026-11-30 10:00:00');
});

it('does not store the partial period the first collection lands in', function () {
    recordAt('2026-11-30 10:00:30', cpu: 10);
    recordAt('2026-11-30 10:00:45', cpu: 10);

    expect(Snapshot::query()->count())->toBe(0);
});

it('uses the configured aggregation period', function () {
    config()->set('server-pulse.database.aggregate_seconds', 300);

    recordAt('2026-11-30 10:00:00', cpu: 10);
    recordAt('2026-11-30 10:04:00', cpu: 20);
    recordAt('2026-11-30 10:05:00', cpu: 30);

    expect(Snapshot::query()->sole())->samples->toBe(2)->period_seconds->toBe(300);
});

it('prunes rows and resolved alerts past the retention period', function () {
    config()->set('server-pulse.database.retention_days', 1);

    Snapshot::query()->create(['server_id' => 'test-server', 'collected_at' => '2026-11-28 09:00:00', 'period_seconds' => 60, 'samples' => 1]);
    Alert::query()->create(['server_id' => 'test-server', 'metric' => 'cpu', 'severity' => 'warning', 'threshold' => 80, 'actual_value' => 85, 'triggered_at' => '2026-11-28 09:00:00', 'resolved_at' => '2026-11-28 09:10:00']);
    Alert::query()->create(['server_id' => 'test-server', 'metric' => 'disk', 'severity' => 'warning', 'threshold' => 80, 'actual_value' => 85, 'triggered_at' => '2026-11-28 09:00:00']);

    recordAt('2026-11-30 10:00:00', cpu: 10);
    recordAt('2026-11-30 10:01:00', cpu: 10);

    expect(Snapshot::query()->pluck('collected_at')->map->toDateTimeString()->all())->toBe(['2026-11-30 10:00:00'])
        ->and(Alert::query()->pluck('metric')->all())->toBe(['disk']);
});

it('stores nothing when database history is disabled', function () {
    config()->set('server-pulse.database.enabled', false);

    recordAt('2026-11-30 10:00:00', cpu: 90);
    recordAt('2026-11-30 10:01:00', cpu: 90);

    expect(Snapshot::query()->count())->toBe(0);
});

it('keeps collecting live metrics when the database is unavailable', function () {
    Exceptions::fake();
    Schema::drop('server_pulse_snapshots');
    $this->fakeProc(procFixtures());
    $this->freezeTime();

    ServerPulse::collect();
    $this->travel(1)->minutes();
    $snapshot = ServerPulse::collect();

    expect(ServerPulse::latest()?->toArray())->toBe($snapshot->toArray());
    Exceptions::assertReported(QueryException::class);
});
