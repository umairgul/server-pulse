<div align="center">
    <h1>Server Pulse</h1>
</div>

<p align="center">
    <a href="https://packagist.org/packages/umairgul/server-pulse"><img src="https://img.shields.io/packagist/v/umairgul/server-pulse.svg?style=flat-square" alt="Packagist"></a>
    <a href="https://packagist.org/packages/umairgul/server-pulse"><img src="https://img.shields.io/packagist/php-v/umairgul/server-pulse.svg?style=flat-square" alt="PHP from Packagist"></a>
    <a href="https://packagist.org/packages/umairgul/server-pulse"><img src="https://badge.laravel.cloud/badge/umairgul/server-pulse?style=flat" alt="Laravel versions"></a>
    <a href="https://github.com/umairgul/server-pulse/actions"><img alt="GitHub Workflow Status (main)" src="https://img.shields.io/github/actions/workflow/status/umairgul/server-pulse/tests.yml?branch=main&label=Tests&style=flat-square"></a>
    <a href="https://packagist.org/packages/umairgul/server-pulse"><img src="https://img.shields.io/packagist/dt/umairgul/server-pulse.svg?style=flat-square" alt="Total Downloads"></a>
</p>

Laravel Server Monitoring Package

## Installation

You can install the package via Composer:

```bash
composer require umairgul/server-pulse
```

Publish the configuration file and the migrations, then migrate:

```bash
php artisan vendor:publish --tag="server-pulse-config"
php artisan vendor:publish --tag="server-pulse-migrations"
php artisan migrate
```

The migrations create `server_pulse_snapshots` (per-minute history) and `server_pulse_alerts`. If you don't want database history or alerts, set `SERVER_PULSE_DATABASE_ENABLED=false` and skip the migrations.

## Requirements

- PHP 8.3+ and Laravel 12 or 13
- Linux, for CPU, memory, network, load, uptime, and service metrics (read from `/proc`). Disk metrics work on any OS. On other systems the unavailable collectors report an error in the snapshot instead of failing the whole collection.
- No root privileges and no shell commands are needed.

## Usage

### Collecting metrics

Server Pulse never collects metrics during a web request. Schedule the collect command in `routes/console.php`:

```php
use Illuminate\Support\Facades\Schedule;

Schedule::command('server-pulse:collect')->everyFiveSeconds()->withoutOverlapping();
```

Each run stores the latest snapshot in your cache. CPU usage and network throughput are calculated from cumulative counters, so they are `null` on the very first run and populated from the second run onward.

Run it by hand to compare the readings with `top`, `free -b`, `df -B1`, and `ip -s link`:

```bash
php artisan server-pulse:collect --json
```

### Reading metrics

```php
use ServerPulse\ServerPulse\Facades\ServerPulse;

$snapshot = ServerPulse::latest(); // ?ServerSnapshot

$snapshot?->metric('cpu');    // ['usage_percent' => 12.5, 'cores' => 4]
$snapshot?->metric('memory'); // ['total' => ..., 'available' => ..., 'usage_percent' => 41.2, 'swap_total' => ..., ...]
$snapshot?->errors;           // ['network' => 'Unable to read [/proc/net/dev]...']
```

| Metric    | Values                                                                              |
|-----------|-------------------------------------------------------------------------------------|
| `cpu`     | `usage_percent`, `cores`                                                            |
| `memory`  | `total`, `available`, `used`, `free`, `buffers`, `cached`, `usage_percent`, swap values (bytes) |
| `disk`    | `partitions[]` with `path`, `total`, `used`, `free`, `usage_percent`                |
| `network` | `interfaces[]` counters, plus `rx_bytes_per_second` / `tx_bytes_per_second`          |
| `load`    | `1m`, `5m`, `15m`                                                                   |
| `uptime`  | `seconds`                                                                           |
| `services` | `services[]` with `name`, `running`, `processes`; `queue_workers`; total `processes`  |

### Dashboard

Visit `/server-pulse` (route name `server-pulse.dashboard`) to see:

- overview cards for CPU, memory, disk, network throughput, load average, uptime, and queue workers
- charts of CPU, memory, disk, and network over the stored history
- service status, disk partitions, and network interfaces

The dashboard polls the JSON API every `SERVER_PULSE_REFRESH_INTERVAL` seconds. It warns you when the latest snapshot is older than three collection intervals, which usually means the scheduler stopped. It uses Blade, Alpine.js, and Chart.js inlined from the package, so there are no assets to publish and nothing loads from a CDN. It follows the system light or dark theme.

The charts show the most recent `SERVER_PULSE_HISTORY_POINTS` collections (720 by default, one hour at a five-second interval), kept in the same cache store as the latest snapshot.

To customize the markup, publish the views:

```bash
php artisan vendor:publish --tag="server-pulse-views"
```

### Database history

Live metrics stay in the cache. Every collection that starts a new minute averages the previous minute's points into one `server_pulse_snapshots` row (`cpu`, `cpu_max`, `memory`, `disk`, `network_rx`, `network_tx`, `load`, `samples`). That's 1,440 rows per server per day instead of 17,280, and rows older than `SERVER_PULSE_RETENTION_DAYS` are deleted automatically. The dashboard's **6h**, **24h**, and **7d** ranges read from this table.

A database failure, such as missing migrations, is reported to your exception handler and never stops the live metrics from updating.

```php
use ServerPulse\ServerPulse\Models\Snapshot;

Snapshot::query()->where('server_id', 'web-1')->where('collected_at', '>=', now()->subDay())->avg('cpu');
```

### Alerts

Each aggregated minute is compared with the thresholds in `config/server-pulse.php`:

| Metric   | Warning | Critical | Compared value             |
|----------|---------|----------|----------------------------|
| `cpu`    | 80%     | 95%      | Average CPU for the minute |
| `memory` | 80%     | 95%      | Average memory usage       |
| `disk`   | 80%     | 95%      | Fullest monitored partition |
| `load`   | off     | off      | Average 1-minute load (size it to your core count) |

These defaults are examples, not universal rules. Set a level to `null` to disable it. Because thresholds are checked against minute averages, a five-second spike does not trigger an alert.

An alert stays open while the metric is above its warning threshold. It escalates from warning to critical in place, and resolves when the metric recovers. To receive email, set the recipients (comma-separated):

```dotenv
SERVER_PULSE_ALERT_MAIL=ops@example.com,oncall@example.com
```

Notifications are queued, so they are sent by your queue worker (or immediately with the `sync` driver). They're sent when an alert triggers, escalates, or resolves, and as a reminder every `SERVER_PULSE_ALERT_COOLDOWN` minutes (60 by default) while it stays open. The cooldown also stops a metric hovering around its threshold from sending a new email every minute.

For Slack, Discord, Telegram, or webhooks, listen for the events:

```php
use Illuminate\Support\Facades\Event;
use ServerPulse\ServerPulse\Events\AlertResolved;
use ServerPulse\ServerPulse\Events\AlertTriggered;

Event::listen(function (AlertTriggered $event) {
    // $event->alert->metric, ->severity, ->actual_value, ->threshold, ->server_id
    // $event->escalated is true when a warning became critical
});
```

Open alerts are listed at the top of the dashboard.

### Service status

The `services` collector checks whether processes for Nginx, PHP-FPM, MySQL/MariaDB, Redis, and Supervisor are running, and counts queue worker processes (`artisan queue:work` and Horizon). It reports that a process exists, not that the service is answering requests. Adjust the process names in `config/server-pulse.php`:

```php
Collectors\ServicesCollector::class => [
    'enabled' => true,
    'services' => [
        'Nginx' => ['nginx'],
        'PHP-FPM' => ['php-fpm*'],
        'Caddy' => ['caddy'],
    ],
    'queue_workers' => ['artisan queue:work', 'artisan horizon'],
],
```

Process names are matched against `/proc/<pid>/comm`, which the kernel truncates to 15 characters, and `*` wildcards are allowed.

### JSON API

The latest snapshot is available at `GET /server-pulse/api/metrics` (route name `server-pulse.metrics`):

```json
{ "data": { "server_id": "web-1", "collected_at": "2026-11-30T10:00:00+00:00", "metrics": { ... }, "errors": {} } }
```

Chart history is available at `GET /server-pulse/api/history` (route name `server-pulse.history`). Pass `?since=<unix ms>` to receive only newer points:

```json
{ "data": [ { "t": 1764496800000, "cpu": 12.5, "memory": 41.2, "disk": 71.3, "rx": 1384120.5, "tx": 312400.25, "load": 0.52 } ] }
```

Stored history is available with `?range=6h`, `24h`, or `7d` (downsampled to at most 720 points). Open alerts and those resolved in the last day are available at `GET /server-pulse/api/alerts`.

All routes use the `web` and `auth` middleware and the `viewServerPulse` gate. By default the gate only allows access in the `local` environment. Define it in your `AppServiceProvider` to allow others:

```php
use Illuminate\Support\Facades\Gate;

Gate::define('viewServerPulse', fn (User $user): bool => $user->is_admin);
```

### Configuration

| Env variable                       | Default        | Purpose                                                    |
|------------------------------------|----------------|------------------------------------------------------------|
| `SERVER_PULSE_ENABLED`             | `true`         | Disables the command and routes when `false`               |
| `SERVER_PULSE_SERVER_ID`           | hostname       | Namespaces cache keys; must be unique per server           |
| `SERVER_PULSE_CACHE_STORE`         | default store  | Cache store for live metrics (Redis recommended)           |
| `SERVER_PULSE_PROC_PATH`           | `/proc`        | procfs root, e.g. the host's `/proc` mounted in a container |
| `SERVER_PULSE_COLLECTION_INTERVAL` | `5`            | Seconds between runs; sizes the cache lifetime             |
| `SERVER_PULSE_DASHBOARD_ENABLED`   | `true`         | Registers the HTTP routes                                  |
| `SERVER_PULSE_PATH`                | `server-pulse` | Route prefix                                               |
| `SERVER_PULSE_REFRESH_INTERVAL`    | `5`            | Seconds between dashboard polls                            |
| `SERVER_PULSE_HISTORY_POINTS`      | `720`          | Number of collections kept for the charts                  |
| `SERVER_PULSE_DATABASE_ENABLED`    | `true`         | Per-minute database history (required for alerts)          |
| `SERVER_PULSE_DB_CONNECTION`       | default        | Database connection for history and alerts                 |
| `SERVER_PULSE_AGGREGATE_SECONDS`   | `60`           | Length of each stored period                               |
| `SERVER_PULSE_RETENTION_DAYS`      | `14`           | Days of history to keep; `0` keeps everything              |
| `SERVER_PULSE_ALERTS_ENABLED`      | `true`         | Threshold alerts                                           |
| `SERVER_PULSE_ALERT_MAIL`          | none           | Comma-separated alert email recipients                     |
| `SERVER_PULSE_ALERT_COOLDOWN`      | `60`           | Minutes between reminders; `0` disables reminders          |

Collectors are listed under `collectors` in `config/server-pulse.php`. Each one can be disabled there, and some take options: disk `paths` (default `['/']`), network `interfaces` / `ignore` (default ignores `lo`), and the services and queue worker patterns.

### Custom collectors

Implement `ServerPulse\ServerPulse\Contracts\MetricCollector` and register the class in `server-pulse.collectors`:

```php
use ServerPulse\ServerPulse\Contracts\MetricCollector;

class QueueSizeCollector implements MetricCollector
{
    public function name(): string
    {
        return 'queue';
    }

    public function collect(): array
    {
        return ['default' => Queue::size('default')];
    }
}
```

A collector that throws is recorded in the snapshot's `errors` and does not stop the other collectors.

## Changelog

Please see [CHANGELOG](CHANGELOG.md) for more information on what has changed recently.

## Contributing

Thank you for considering contributing to Server Pulse! Please review our [contributing guide](.github/CONTRIBUTING.md) to get started.

## Security Vulnerabilities

Please review [our security policy](.github/SECURITY.md) on how to report security vulnerabilities.

## Credits

- [Umair Gul](https://github.com/umairgul)
- [All Contributors](../../contributors)

## License

Server Pulse is open-sourced software licensed under the [MIT license](LICENSE.md).
