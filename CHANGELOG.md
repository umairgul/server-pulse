# Release Notes

## [Unreleased](https://github.com/umairgul/server-pulse/compare/v0.1.0-beta...main)

## [v0.1.0-beta](https://github.com/umairgul/server-pulse/releases/tag/v0.1.0-beta) - 2026-11-30

First beta. Linux server metrics, dashboard, database history, alerts, and Laravel application monitoring. Not yet validated on production servers; please report any metric that differs from `free`, `df`, `top`, or `ip -s link`.

### Added

- Linux collectors for CPU, memory, disk, network, load average, and uptime, read from procfs.
- `server-pulse:collect` command with `--json` output.
- `ServerPulse` facade (`collect()`, `latest()`) and per-server cached snapshots.
- `GET /server-pulse/api/metrics` JSON endpoint protected by `auth` and the `viewServerPulse` gate.
- `MetricCollector` contract for custom collectors.
- Dashboard at `/server-pulse` with overview cards, CPU, memory, disk, and network charts, service status, partitions, and interfaces. Built with Blade, Alpine.js 3.17.5, and Chart.js 4.6.1, inlined with no CDN or asset publishing.
- `services` collector for Nginx, PHP-FPM, MySQL/MariaDB, Redis, Supervisor, and queue worker processes.
- Rolling chart history in the cache and `GET /server-pulse/api/history?since=` endpoint.
- `server-pulse-views` publish tag, plus `refresh_interval` and `history_points` options.
- Per-minute database history in `server_pulse_snapshots` with automatic retention pruning, plus `6h` / `24h` / `7d` dashboard ranges.
- Threshold alerts stored in `server_pulse_alerts`, with escalation, auto-resolve, reminder cooldown, and flap protection.
- Queued `AlertNotification` mail notifications, plus `AlertTriggered` and `AlertResolved` events.
- `GET /server-pulse/api/alerts` and a dashboard alerts panel.
- `server-pulse-migrations` publish tag.
- Application monitoring: request throughput, 5xx errors, response time, slow requests by route pattern, query counts and slow queries (without bindings), queue job results and durations, and reported exceptions. Buffered per request and written after the response.
- `server_pulse_events` table and `GET /server-pulse/api/application` with per-minute series and the most frequent slow requests, slow queries, exceptions, and failed jobs.
- `QueueCollector` for queue backlog, and an `error_rate` alert threshold.
- Dashboard Application section with request and response time charts.
- `server-pulse:work` long-running collector for Supervisor or systemd, with signal handling, error recovery, and a memory limit.
- Security headers (`no-store`, `nosniff`, `DENY` framing, `same-origin` referrer) on the dashboard and API.

### Changed

- Require `laravel/framework` instead of `illuminate/support`, since the package uses `Illuminate\Foundation` (request events, the exception handler, event dispatching), which is only distributed with the framework.
- Suggest `ext-pcntl` for graceful `server-pulse:work` shutdown.

### Removed

- Skeleton placeholder command, migration, view, translation, and asset publish tags.

