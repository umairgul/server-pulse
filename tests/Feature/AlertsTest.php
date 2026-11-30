<?php

declare(strict_types=1);

use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use ServerPulse\ServerPulse\Events\AlertResolved;
use ServerPulse\ServerPulse\Events\AlertTriggered;
use ServerPulse\ServerPulse\Models\Alert;
use ServerPulse\ServerPulse\Notifications\AlertNotification;

beforeEach(function () {
    Notification::fake();
    config()->set('server-pulse.alerts.notify.mail', 'ops@example.com, oncall@example.com');
});

/**
 * Record one full minute at the given CPU value and close it, so it is evaluated.
 */
function cpuMinute(string $minute, float $cpu): void
{
    recordAt("2026-11-30 {$minute}:00", cpu: $cpu);
    recordAt("2026-11-30 {$minute}:30", cpu: $cpu);
}

/**
 * @return list<string>
 */
function sentStates(): array
{
    $states = [];

    Notification::assertSentOnDemand(AlertNotification::class, function (AlertNotification $notification) use (&$states): bool {
        $states[] = $notification->state;

        return true;
    });

    return $states;
}

it('triggers a warning alert and notifies the configured recipients', function () {
    Event::fake([AlertTriggered::class]);

    cpuMinute('10:00', 85);
    recordAt('2026-11-30 10:01:00', cpu: 85);

    $alert = Alert::query()->sole();

    expect($alert)
        ->metric->toBe('cpu')
        ->severity->toBe('warning')
        ->threshold->toBe(80.0)
        ->actual_value->toBe(85.0)
        ->isActive()->toBeTrue()
        ->notified_at->not->toBeNull();

    Notification::assertSentOnDemand(
        AlertNotification::class,
        fn (AlertNotification $notification, array $channels, AnonymousNotifiable $notifiable): bool => $notification->state === 'triggered'
            && $channels === ['mail']
            && $notifiable->routes['mail'] === ['ops@example.com', 'oncall@example.com'],
    );
    Event::assertDispatched(AlertTriggered::class, fn (AlertTriggered $event): bool => ! $event->escalated);
});

it('evaluates the period average, not a single spike', function () {
    recordAt('2026-11-30 10:00:00', cpu: 100);
    recordAt('2026-11-30 10:00:20', cpu: 20);
    recordAt('2026-11-30 10:00:40', cpu: 20);
    recordAt('2026-11-30 10:01:00', cpu: 20);

    expect(Alert::query()->count())->toBe(0);
    Notification::assertNothingSent();
});

it('escalates an open warning to critical in place', function () {
    Event::fake([AlertTriggered::class]);

    cpuMinute('10:00', 85);
    cpuMinute('10:01', 97);
    recordAt('2026-11-30 10:02:00', cpu: 97);

    expect(Alert::query()->sole())->severity->toBe('critical')->threshold->toBe(95.0)->actual_value->toBe(97.0)
        ->and(sentStates())->toBe(['triggered', 'escalated']);
    Event::assertDispatched(AlertTriggered::class, fn (AlertTriggered $event): bool => $event->escalated);
});

it('resolves the alert once the metric recovers', function () {
    Event::fake([AlertResolved::class]);

    cpuMinute('10:00', 85);
    cpuMinute('10:01', 40);
    recordAt('2026-11-30 10:02:00', cpu: 40);

    expect(Alert::query()->sole())->isActive()->toBeFalse()
        ->and(Alert::query()->sole()->resolved_at?->toDateTimeString())->toBe('2026-11-30 10:02:00')
        ->and(sentStates())->toBe(['triggered', 'resolved']);
    Event::assertDispatched(AlertResolved::class);
});

it('sends reminders only after the cooldown', function () {
    config()->set('server-pulse.alerts.cooldown', 2);

    cpuMinute('10:00', 85);
    cpuMinute('10:01', 85);
    cpuMinute('10:02', 85);
    cpuMinute('10:03', 85);
    recordAt('2026-11-30 10:04:00', cpu: 85);

    // Triggered when 10:00 closed (10:01:00); reminded at the first close two minutes later.
    expect(sentStates())->toBe(['triggered', 'reminder']);
});

it('does not notify again while a metric flaps around its threshold', function () {
    cpuMinute('10:00', 85);
    cpuMinute('10:01', 40);
    cpuMinute('10:02', 85);
    cpuMinute('10:03', 40);
    recordAt('2026-11-30 10:04:00', cpu: 40);

    expect(Alert::query()->count())->toBe(2)
        ->and(sentStates())->toBe(['triggered', 'resolved']);
});

it('records alerts without notifying when no recipients are configured', function () {
    config()->set('server-pulse.alerts.notify', ['mail' => null]);

    cpuMinute('10:00', 85);
    recordAt('2026-11-30 10:01:00', cpu: 85);

    expect(Alert::query()->sole()->notified_at)->toBeNull();
    Notification::assertNothingSent();
});

it('ignores thresholds set to null and disabled alerts', function () {
    config()->set('server-pulse.alerts.thresholds.cpu', ['warning' => null, 'critical' => null]);

    cpuMinute('10:00', 99);
    recordAt('2026-11-30 10:01:00', cpu: 99);

    config()->set('server-pulse.alerts.thresholds.cpu', ['warning' => 80, 'critical' => 95]);
    config()->set('server-pulse.alerts.enabled', false);

    cpuMinute('10:01', 99);
    recordAt('2026-11-30 10:02:00', cpu: 99);

    expect(Alert::query()->count())->toBe(0);
});

it('describes the alert in the notification mail', function () {
    cpuMinute('10:00', 97);
    recordAt('2026-11-30 10:01:00', cpu: 97);

    $notification = new AlertNotification(Alert::query()->sole(), AlertNotification::TRIGGERED);
    $mail = $notification->toMail(new AnonymousNotifiable);

    expect($notification->subject())->toBe('[Critical] CPU usage on test-server at 97.0%')
        ->and($mail->level)->toBe('error')
        ->and($mail->introLines[0])->toBe('CPU usage on test-server is 97.0%, above the critical threshold of 95.0%.')
        ->and((new AlertNotification(Alert::query()->sole(), AlertNotification::RESOLVED))->subject())->toBe('[Resolved] CPU usage on test-server');
});
