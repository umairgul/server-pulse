---
name: server-pulse-development
description: >
  Install and configure Server Pulse in a Laravel application to collect Linux server
  metrics (CPU, memory, disk, network, load, uptime, services, queue backlog) and Laravel
  application performance (requests, queries, jobs, exceptions), with a dashboard and alerts.
license: MIT
metadata:
  author: Umair Gul
---

# Server Pulse

Use this skill when a Laravel application needs to collect or read server health metrics with `umairgul/server-pulse`.

## Primary Goal

- collect metrics in the background with `server-pulse:collect` and read the latest snapshot, never collecting during a web request

## Workflow

### 1. Install, publish, and migrate

```bash
composer require umairgul/server-pulse
php artisan vendor:publish --tag="server-pulse-config"
php artisan vendor:publish --tag="server-pulse-migrations"
php artisan migrate
```

Skip the migrations only if you set `SERVER_PULSE_DATABASE_ENABLED=false`, which also disables history ranges and alerts.

Metrics are read from Linux procfs. On macOS or Windows only the disk collector works; other collectors report errors in the snapshot.

### 2. Run the collector

In production, run `php artisan server-pulse:work` as a Supervisor or systemd daemon (like a queue worker) and restart it on deploy. Alternatively, schedule it in `routes/console.php`:

```php
use Illuminate\Support\Facades\Schedule;

Schedule::command('server-pulse:collect')->everyFiveSeconds()->withoutOverlapping();
```

CPU and network rates need two readings, so the first collection reports `null` for `cpu.usage_percent` and the `*_bytes_per_second` values.

### 3. Authorize the dashboard and API

The dashboard at `/server-pulse` (`server-pulse.dashboard`) and the JSON endpoints `api/metrics` and `api/history` all use the `web` and `auth` middleware plus the `viewServerPulse` gate, which only allows the `local` environment by default. Define the gate in `AppServiceProvider::boot()`:

```php
Gate::define('viewServerPulse', fn (User $user): bool => $user->is_admin);
```

### 4. Read metrics in code

```php
use ServerPulse\ServerPulse\Facades\ServerPulse;

$snapshot = ServerPulse::latest();          // ?ServerSnapshot from the cache
$snapshot?->metric('memory')['usage_percent'];
$snapshot?->errors;                          // ['cpu' => 'Unable to read ...']
```

### 5. Alerts

Thresholds live in `server-pulse.alerts.thresholds` (`cpu`, `memory`, `disk` in percent, `load` as raw load average; `null` disables a level). They are checked against per-minute averages. Set `SERVER_PULSE_ALERT_MAIL` for queued email notifications, and listen for `ServerPulse\ServerPulse\Events\AlertTriggered` / `AlertResolved` for other channels.

```php
Event::listen(fn (AlertTriggered $event) => Http::post($webhook, [
    'text' => "{$event->alert->severity}: {$event->alert->metric} at {$event->alert->actual_value} on {$event->alert->server_id}",
]));
```

### 6. Application monitoring

Requests, queries, queue jobs, and reported exceptions are recorded automatically through Laravel events; there is no middleware to add. Results appear in the dashboard's Application section and in `server_pulse_snapshots` and `server_pulse_events`. Tune with `SERVER_PULSE_SLOW_REQUEST_MS`, `SERVER_PULSE_SLOW_QUERY_MS`, `SERVER_PULSE_APM_SAMPLE_RATE`, and `server-pulse.application.ignore_paths`, or turn it off with `SERVER_PULSE_APM_ENABLED=false`.

## Configuration Keys

- `SERVER_PULSE_ENABLED`: master switch for the command and routes
- `SERVER_PULSE_SERVER_ID`: unique per server when several servers share one cache store
- `SERVER_PULSE_CACHE_STORE`: cache store for live metrics; Redis is recommended
- `SERVER_PULSE_PROC_PATH`: procfs root, e.g. a host `/proc` mounted into a container
- `SERVER_PULSE_PATH`, `server-pulse.dashboard.middleware`: route prefix and middleware
- `SERVER_PULSE_REFRESH_INTERVAL`, `SERVER_PULSE_HISTORY_POINTS`: dashboard poll interval and chart history length
- `SERVER_PULSE_DATABASE_ENABLED`, `SERVER_PULSE_DB_CONNECTION`, `SERVER_PULSE_RETENTION_DAYS`: per-minute history in `server_pulse_snapshots`
- `SERVER_PULSE_ALERTS_ENABLED`, `SERVER_PULSE_ALERT_MAIL`, `SERVER_PULSE_ALERT_COOLDOWN`: alerting (thresholds include `error_rate`)
- `SERVER_PULSE_APM_ENABLED`, `SERVER_PULSE_APM_SAMPLE_RATE`, `SERVER_PULSE_SLOW_REQUEST_MS`, `SERVER_PULSE_SLOW_QUERY_MS`: application monitoring
- `QueueCollector` `connection` / `queues`: which queues report backlog
- `server-pulse.collectors`: enable or disable collectors, set disk `paths`, network `interfaces` / `ignore`, and `ServicesCollector` `services` / `queue_workers` patterns

## Examples

- Add a custom collector: implement `ServerPulse\ServerPulse\Contracts\MetricCollector` (`name()` and `collect()`), then add `App\Metrics\QueueCollector::class => ['enabled' => true]` to `server-pulse.collectors`.
- Monitor Caddy instead of Nginx: set `'services' => ['Caddy' => ['caddy'], ...]` on `ServicesCollector` in the published config.
- Customize the dashboard markup: `php artisan vendor:publish --tag="server-pulse-views"`.
- Verify readings on a server: `php artisan server-pulse:collect --json` and compare with `free -b`, `df -B1`, and `cat /proc/loadavg`.

## Anti-patterns

- running both `server-pulse:work` and the scheduled `server-pulse:collect` on the same server, or more than one worker per server
- calling `ServerPulse::collect()` from controllers or middleware; it reads procfs and should run in the scheduler or a supervised process
- exposing the dashboard without defining the `viewServerPulse` gate
- treating `services[].running` as a health check; it only means a matching process exists
- setting alert thresholds expecting instant alerts; they evaluate one-minute averages
- expecting alert emails without a queue worker when the queue driver is not `sync`
- registering a middleware for request timing; Server Pulse already listens for `RequestHandled`
- using the file or database cache store for live metrics on busy apps; every request increments counters, so use Redis
- sharing one cache store between servers without setting distinct `SERVER_PULSE_SERVER_ID` values
