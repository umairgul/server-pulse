# Release Notes

## [Unreleased](https://github.com/umairgul/server-pulse/compare/v0.1.0...1.x)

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

### Removed

- Skeleton placeholder command, migration, view, translation, and asset publish tags.


## [v0.1.0](https://github.com/umairgul/server-pulse/compare/...v0.1.0) - 202x-xx-xx

Initial pre-release.
