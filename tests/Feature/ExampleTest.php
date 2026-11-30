<?php

declare(strict_types=1);

use ServerPulse\ServerPulse\ServerPulse;

it('resolves the singleton', function () {
    expect(app(ServerPulse::class))->toBeInstanceOf(ServerPulse::class);
});

it('returns the same instance from the container', function () {
    expect(app(ServerPulse::class))->toBe(app(ServerPulse::class));
});

it('merges the package config', function () {
    expect(config('server-pulse.placeholder'))->toBe('default');
});

it('loads the package translations', function () {
    expect(trans('server-pulse::messages.placeholder'))->toBe('ServerPulse placeholder translation.');
});

it('loads the package views', function () {
    expect(view()->exists('server-pulse::placeholder'))->toBeTrue();
});

it('registers the artisan command', function () {
    $this->artisan('server-pulse:placeholder')
        ->expectsOutputToContain('ServerPulse placeholder command executed.')
        ->assertSuccessful();
});
