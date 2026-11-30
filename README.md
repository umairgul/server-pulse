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

Publish the configuration file:

```bash
php artisan vendor:publish --tag="server-pulse-config"
```

## Requirements

- PHP 8.3+ and Laravel 12 or 13
- Linux, for CPU, memory, network, load, and uptime metrics (read from `/proc`). Disk metrics work on any OS. On other systems the unavailable collectors report an error in the snapshot instead of failing the whole collection.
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

### JSON API

The latest snapshot is available at `GET /server-pulse/api/metrics` (route name `server-pulse.metrics`):

```json
{ "data": { "server_id": "web-1", "collected_at": "2026-11-30T10:00:00+00:00", "metrics": { ... }, "errors": {} } }
```

The route uses the `web` and `auth` middleware and the `viewServerPulse` gate. By default the gate only allows access in the `local` environment. Define it in your `AppServiceProvider` to allow others:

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

Collectors are listed under `collectors` in `config/server-pulse.php`. Each one can be disabled there, and some take options: disk `paths` (default `['/']`) and network `interfaces` / `ignore` (default ignores `lo`).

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
