---
name: server-pulse-development
description: >
  Install and configure Server Pulse in a Laravel application to collect Linux server
  metrics (CPU, memory, disk, network, load, uptime, services), view the dashboard, and read
  them via facade or JSON API.
license: MIT
metadata:
  author: Umair Gul
---

# Server Pulse

Use this skill when a Laravel application needs to collect or read server health metrics with `umairgul/server-pulse`.

## Primary Goal

- collect metrics in the background with `server-pulse:collect` and read the latest snapshot, never collecting during a web request

## Workflow

### 1. Install and publish config

```bash
composer require umairgul/server-pulse
php artisan vendor:publish --tag="server-pulse-config"
```

Metrics are read from Linux procfs. On macOS or Windows only the disk collector works; other collectors report errors in the snapshot.

### 2. Schedule collection

In `routes/console.php`:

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

## Configuration Keys

- `SERVER_PULSE_ENABLED`: master switch for the command and routes
- `SERVER_PULSE_SERVER_ID`: unique per server when several servers share one cache store
- `SERVER_PULSE_CACHE_STORE`: cache store for live metrics; Redis is recommended
- `SERVER_PULSE_PROC_PATH`: procfs root, e.g. a host `/proc` mounted into a container
- `SERVER_PULSE_PATH`, `server-pulse.dashboard.middleware`: route prefix and middleware
- `SERVER_PULSE_REFRESH_INTERVAL`, `SERVER_PULSE_HISTORY_POINTS`: dashboard poll interval and chart history length
- `server-pulse.collectors`: enable or disable collectors, set disk `paths`, network `interfaces` / `ignore`, and `ServicesCollector` `services` / `queue_workers` patterns

## Examples

- Add a custom collector: implement `ServerPulse\ServerPulse\Contracts\MetricCollector` (`name()` and `collect()`), then add `App\Metrics\QueueCollector::class => ['enabled' => true]` to `server-pulse.collectors`.
- Monitor Caddy instead of Nginx: set `'services' => ['Caddy' => ['caddy'], ...]` on `ServicesCollector` in the published config.
- Customize the dashboard markup: `php artisan vendor:publish --tag="server-pulse-views"`.
- Verify readings on a server: `php artisan server-pulse:collect --json` and compare with `free -b`, `df -B1`, and `cat /proc/loadavg`.

## Anti-patterns

- calling `ServerPulse::collect()` from controllers or middleware; it reads procfs and should run in the scheduler or a supervised process
- exposing the dashboard without defining the `viewServerPulse` gate
- treating `services[].running` as a health check; it only means a matching process exists
- sharing one cache store between servers without setting distinct `SERVER_PULSE_SERVER_ID` values
