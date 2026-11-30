# Release Notes

## [Unreleased](https://github.com/umairgul/server-pulse/compare/v0.1.0...1.x)

### Added

- Linux collectors for CPU, memory, disk, network, load average, and uptime, read from procfs.
- `server-pulse:collect` command with `--json` output.
- `ServerPulse` facade (`collect()`, `latest()`) and per-server cached snapshots.
- `GET /server-pulse/api/metrics` JSON endpoint protected by `auth` and the `viewServerPulse` gate.
- `MetricCollector` contract for custom collectors.

### Removed

- Skeleton placeholder command, migration, view, translation, and asset publish tags.


## [v0.1.0](https://github.com/umairgul/server-pulse/compare/...v0.1.0) - 202x-xx-xx

Initial pre-release.
