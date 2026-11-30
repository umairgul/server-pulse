<?php

declare(strict_types=1);

use ServerPulse\ServerPulse\Collectors\DiskCollector;
use ServerPulse\ServerPulse\Collectors\QueueCollector;
use ServerPulse\ServerPulse\Facades\ServerPulse;

beforeEach(function () {
    config()->set('server-pulse.collectors.'.DiskCollector::class.'.paths', [sys_get_temp_dir()]);
});

it('collects and stores a snapshot', function () {
    $this->fakeProc(procFixtures());

    $this->artisan('server-pulse:collect')
        ->expectsOutputToContain('Collected cpu, memory, disk, network, load, uptime, services, queue for server [test-server].')
        ->assertSuccessful();

    expect(ServerPulse::latest())->not->toBeNull();
});

it('prints the snapshot as json', function () {
    $this->fakeProc(procFixtures());

    $this->artisan('server-pulse:collect --json')
        ->expectsOutputToContain('"server_id": "test-server"')
        ->assertSuccessful();
});

it('warns about collectors that could not be read', function () {
    $this->fakeProc(['uptime' => procFixtures()['uptime']]);

    $this->artisan('server-pulse:collect')
        ->expectsOutputToContain('[cpu] Unable to read')
        ->expectsOutputToContain('Collected disk, uptime, queue')
        ->assertSuccessful();
});

it('fails when no metrics could be collected', function () {
    $this->fakeProc([]);
    config()->set('server-pulse.collectors.'.DiskCollector::class.'.enabled', false);
    config()->set('server-pulse.collectors.'.QueueCollector::class.'.enabled', false);

    $this->artisan('server-pulse:collect')
        ->expectsOutputToContain('No metrics could be collected.')
        ->assertFailed();
});

it('does nothing when disabled', function () {
    config()->set('server-pulse.enabled', false);

    $this->artisan('server-pulse:collect')
        ->expectsOutputToContain('Server Pulse is disabled.')
        ->assertSuccessful();

    expect(ServerPulse::latest())->toBeNull();
});
