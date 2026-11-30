<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Lottery;
use ServerPulse\ServerPulse\Models\Event;
use ServerPulse\ServerPulse\Services\ApplicationRecorder;
use ServerPulse\ServerPulse\Services\MetricsStore;
use ServerPulse\ServerPulse\Tests\Fixtures\Jobs\FailingJob;
use ServerPulse\ServerPulse\Tests\Fixtures\Jobs\SucceedingJob;

beforeEach(function () {
    $this->freezeTime();

    Route::get('ok', fn (): string => 'ok');
    Route::get('users/{user}', fn (string $user): string => $user);
    Route::get('broken', fn () => throw new RuntimeException('Something broke'));
    Route::get('query', fn (): array => DB::select('select ? as value', ['top-secret']));
    Route::get('missing-table', fn (): array => DB::select('select * from missing_table where token = ?', ['top-secret']));
    Route::get('server-pulse-health', fn (): string => 'ok');
});

/**
 * @return array<string, int>
 */
function appCounters(): array
{
    $window = intdiv(Date::now()->getTimestamp(), 60) * 60;

    return array_filter(app(MetricsStore::class)->counters($window, ApplicationRecorder::COUNTERS));
}

it('counts requests, server errors, and response time after the response', function () {
    $this->get('ok')->assertOk();
    $this->get('ok')->assertOk();
    $this->get('broken')->assertServerError();

    expect(appCounters())
        ->requests->toBe(3)
        ->request_errors->toBe(1)
        ->exceptions->toBe(1);
});

it('records slow requests by route pattern, not by URL', function () {
    config()->set('server-pulse.application.slow_request_ms', 1000);

    $this->withServerVariables(['REQUEST_TIME_FLOAT' => microtime(true) - 2])->get('users/42')->assertOk();

    $event = Event::query()->where('type', Event::SLOW_REQUEST)->sole();

    expect(appCounters())->slow_requests->toBe(1)
        ->and($event)
        ->label->toBe('GET /users/{user}')
        ->server_id->toBe('test-server')
        ->and($event->duration_ms)->toBeGreaterThanOrEqual(2000);
});

it('ignores the dashboard and configured paths', function () {
    config()->set('server-pulse.application.ignore_paths', ['server-pulse-health']);
    Gate::define('viewServerPulse', fn (): bool => true);

    $this->get('server-pulse-health')->assertOk();
    $this->actingAs(new GenericUser(['id' => 1]))->getJson('server-pulse/api/metrics')->assertOk();

    expect(appCounters())->not->toHaveKey('requests');
});

it('records slow queries without their bindings', function () {
    config()->set('server-pulse.application.slow_query_ms', 0);

    $this->get('query')->assertOk();

    $event = Event::query()->where('type', Event::SLOW_QUERY)->where('label', 'select ? as value')->sole();

    expect(appCounters())->queries->toBeGreaterThanOrEqual(1)->slow_queries->toBeGreaterThanOrEqual(1)
        ->and(Event::query()->where('label', 'like', '%top-secret%')->exists())->toBeFalse()
        ->and($event->location)->toContain('ApplicationRecorderTest.php');
});

it('records exceptions with their message and location', function () {
    $this->get('broken')->assertServerError();

    expect(Event::query()->where('type', Event::EXCEPTION)->sole())
        ->label->toBe('RuntimeException: Something broke')
        ->location->toContain('ApplicationRecorderTest.php:');
});

it('never stores the bindings embedded in a QueryException message', function () {
    $this->get('missing-table')->assertServerError();

    $label = Event::query()->where('type', Event::EXCEPTION)->sole()->label;

    expect($label)->toStartWith('Illuminate\Database\QueryException: SQLSTATE[')
        ->toContain('select * from missing_table where token = ?')
        ->not->toContain('top-secret');
});

it('can leave exception messages out', function () {
    config()->set('server-pulse.application.exception_messages', false);

    $this->get('broken')->assertServerError();

    expect(Event::query()->where('type', Event::EXCEPTION)->sole()->label)->toBe('RuntimeException');
});

it('counts processed and failed jobs', function () {
    config()->set('queue.default', 'sync');

    dispatch(new SucceedingJob);

    try {
        dispatch(new FailingJob);
    } catch (RuntimeException) {
        // The sync driver rethrows the job's exception.
    }

    expect(appCounters())->jobs_processed->toBe(1)->jobs_failed->toBe(1)
        ->and(Event::query()->where('type', Event::FAILED_JOB)->sole())
        ->label->toBe(FailingJob::class)
        ->location->toBe(RuntimeException::class);
});

it('scales sampled counters but always keeps events', function () {
    config()->set('server-pulse.application.sample_rate', 0.5);

    Lottery::alwaysWin();
    $this->get('ok');

    expect(appCounters())->requests->toBe(2);

    Lottery::alwaysLose();
    $this->get('broken');

    expect(appCounters())->requests->toBe(2)
        ->and(Event::query()->where('type', Event::EXCEPTION)->count())->toBe(1);

    Lottery::determineResultNormally();
});

it('records nothing when application monitoring is disabled', function () {
    config()->set('server-pulse.application.enabled', false);

    $this->get('ok');
    $this->get('broken');

    expect(appCounters())->toBe([])
        ->and(Event::query()->count())->toBe(0);
});

it('can turn off individual signals', function () {
    config()->set('server-pulse.application.queries', false);
    config()->set('server-pulse.application.slow_query_ms', 0);

    $this->get('query');

    expect(appCounters())->requests->toBe(1)->not->toHaveKey('queries');
});

it('never breaks the application when recording fails', function () {
    config()->set('server-pulse.storage.store', 'missing-store');

    $this->get('ok')->assertOk();
    $this->get('broken')->assertServerError();
});

it('does not record its own collect command', function () {
    config()->set('server-pulse.collectors', []);

    $this->artisan('server-pulse:collect')->assertSuccessful();
    app(ApplicationRecorder::class)->flush();

    expect(appCounters())->toBe([]);
});
