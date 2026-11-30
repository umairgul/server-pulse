<?php

declare(strict_types=1);

use ServerPulse\ServerPulse\Collectors\UptimeCollector;
use ServerPulse\ServerPulse\Contracts\MetricCollector;
use ServerPulse\ServerPulse\Facades\ServerPulse;

it('collects on an interval until its run limit', function () {
    config()->set('server-pulse.collectors', [UptimeCollector::class => ['enabled' => true]]);
    $this->fakeProc(['uptime' => procFixtures()['uptime']]);

    $this->artisan('server-pulse:work', ['--interval' => 1, '--max-runs' => 2])
        ->expectsOutputToContain('Collecting server metrics every 1s.')
        ->assertSuccessful();

    expect(ServerPulse::latest()?->metric('uptime'))->toBe(['seconds' => 93784]);
});

it('keeps running when a collector fails', function () {
    config()->set('server-pulse.collectors', [UptimeCollector::class => ['enabled' => true]]);
    $this->fakeProc([]);

    $this->artisan('server-pulse:work', ['--interval' => 1, '--max-runs' => 1])
        ->expectsOutputToContain('[uptime] Unable to read')
        ->assertSuccessful();
});

it('exits once it exceeds its memory limit', function () {
    config()->set('server-pulse.collectors', []);

    $this->artisan('server-pulse:work', ['--memory' => 16])
        ->expectsOutputToContain('Memory limit exceeded')
        ->assertSuccessful();
});

it('does nothing when disabled', function () {
    config()->set('server-pulse.enabled', false);

    $this->artisan('server-pulse:work')->expectsOutputToContain('Server Pulse is disabled.')->assertSuccessful();
});

it('survives an exception thrown by a collector', function () {
    app()->instance('exploding-collector', new class implements MetricCollector
    {
        public function name(): string
        {
            return 'exploding';
        }

        public function collect(): array
        {
            throw new RuntimeException('Collector exploded');
        }
    });
    config()->set('server-pulse.collectors', ['exploding-collector' => ['enabled' => true]]);

    $this->artisan('server-pulse:work', ['--interval' => 1, '--max-runs' => 1])
        ->expectsOutputToContain('[exploding] Collector exploded')
        ->assertSuccessful();
});
