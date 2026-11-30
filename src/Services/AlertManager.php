<?php

declare(strict_types=1);

namespace ServerPulse\ServerPulse\Services;

use Carbon\CarbonImmutable;
use Illuminate\Config\Repository as Config;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use ServerPulse\ServerPulse\Events\AlertResolved;
use ServerPulse\ServerPulse\Events\AlertTriggered;
use ServerPulse\ServerPulse\Models\Alert;
use ServerPulse\ServerPulse\Notifications\AlertNotification;

/**
 * Compares aggregated metrics with the configured thresholds, keeping one open alert per
 * server and metric, and resolving it once the metric drops below the warning threshold.
 */
class AlertManager
{
    public function __construct(
        private readonly Config $config,
        private readonly Dispatcher $events,
    ) {}

    /**
     * @param  array<string, float|int|null>  $values  Metric name => aggregated value.
     */
    public function evaluate(string $serverId, array $values, CarbonImmutable $at): void
    {
        /** @var array<string, array{warning?: float|int|null, critical?: float|int|null}> $thresholds */
        $thresholds = $this->config->array('server-pulse.alerts.thresholds', []);

        foreach ($thresholds as $metric => $levels) {
            $value = $values[$metric] ?? null;

            if ($value === null) {
                continue;
            }

            $active = Alert::query()->active()
                ->where('server_id', $serverId)
                ->where('metric', $metric)
                ->latest('triggered_at')
                ->first();

            $breach = $this->breach((float) $value, $levels);

            match (true) {
                $breach === null && $active !== null => $this->resolve($active, $at),
                $breach === null => null,
                $active === null => $this->trigger($serverId, $metric, (float) $value, $breach, $at),
                default => $this->update($active, (float) $value, $breach, $at),
            };
        }
    }

    /**
     * @param  array{warning?: float|int|null, critical?: float|int|null}  $levels
     * @return array{severity: string, threshold: float}|null
     */
    private function breach(float $value, array $levels): ?array
    {
        foreach ([Alert::CRITICAL, Alert::WARNING] as $severity) {
            $threshold = $levels[$severity] ?? null;

            if ($threshold !== null && $value >= $threshold) {
                return ['severity' => $severity, 'threshold' => (float) $threshold];
            }
        }

        return null;
    }

    /**
     * @param  array{severity: string, threshold: float}  $breach
     */
    private function trigger(string $serverId, string $metric, float $value, array $breach, CarbonImmutable $at): void
    {
        $alert = Alert::query()->create([
            'server_id' => $serverId,
            'metric' => $metric,
            'severity' => $breach['severity'],
            'threshold' => $breach['threshold'],
            'actual_value' => $value,
            'triggered_at' => $at,
        ]);

        // A metric hovering around its threshold opens and resolves alerts repeatedly;
        // only notify again once the cooldown since the last notification has passed.
        if (! $this->notifiedRecently($serverId, $metric, $at)) {
            $this->notify($alert, AlertNotification::TRIGGERED, $at);
        }

        $this->events->dispatch(new AlertTriggered($alert));
    }

    /**
     * @param  array{severity: string, threshold: float}  $breach
     */
    private function update(Alert $alert, float $value, array $breach, CarbonImmutable $at): void
    {
        $escalated = $alert->severity === Alert::WARNING && $breach['severity'] === Alert::CRITICAL;

        $alert->fill([
            'severity' => $breach['severity'],
            'threshold' => $breach['threshold'],
            'actual_value' => $value,
        ])->save();

        if ($escalated) {
            $this->notify($alert, AlertNotification::ESCALATED, $at);
            $this->events->dispatch(new AlertTriggered($alert, escalated: true));

            return;
        }

        $cooldown = $this->cooldownMinutes();

        if ($cooldown > 0 && $alert->notified_at !== null && $alert->notified_at->addMinutes($cooldown)->lessThanOrEqualTo($at)) {
            $this->notify($alert, AlertNotification::REMINDER, $at);
        }
    }

    private function resolve(Alert $alert, CarbonImmutable $at): void
    {
        $alert->forceFill(['resolved_at' => $at])->save();

        if ($alert->notified_at !== null) {
            $this->notify($alert, AlertNotification::RESOLVED, $at);
        }

        $this->events->dispatch(new AlertResolved($alert));
    }

    private function notifiedRecently(string $serverId, string $metric, CarbonImmutable $at): bool
    {
        $cooldown = $this->cooldownMinutes();

        return $cooldown > 0 && Alert::query()
            ->where('server_id', $serverId)
            ->where('metric', $metric)
            ->where('notified_at', '>', $at->subMinutes($cooldown))
            ->exists();
    }

    private function notify(Alert $alert, string $state, CarbonImmutable $at): void
    {
        $notifiable = $this->notifiable();

        if ($notifiable === null) {
            return;
        }

        Notification::send($notifiable, new AlertNotification($alert, $state));

        if ($state !== AlertNotification::RESOLVED) {
            $alert->forceFill(['notified_at' => $at])->save();
        }
    }

    /**
     * Build an on-demand notifiable from the configured routes. A comma-separated string
     * becomes a list, e.g. several mail recipients.
     */
    private function notifiable(): ?AnonymousNotifiable
    {
        /** @var array<string, mixed> $routes */
        $routes = $this->config->array('server-pulse.alerts.notify', []);

        $notifiable = null;

        foreach ($routes as $channel => $route) {
            if (is_string($route)) {
                $route = array_values(array_filter(array_map(trim(...), explode(',', $route))));
            }

            if ($route === [] || $route === null) {
                continue;
            }

            $notifiable = ($notifiable ?? new AnonymousNotifiable)->route($channel, $route);
        }

        return $notifiable;
    }

    private function cooldownMinutes(): int
    {
        return max(0, $this->config->integer('server-pulse.alerts.cooldown', 60));
    }
}
