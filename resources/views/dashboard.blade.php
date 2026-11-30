<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Server Pulse</title>
    <style>{!! $assets['css'] !!}</style>
</head>
<body>
<div class="sp-shell" x-data="serverPulse(@js($options))" x-cloak>

    <header class="sp-header">
        <div class="sp-title">
            <h1>Server Pulse</h1>
            <span class="sp-server" x-text="snapshot?.server_id ?? ''"></span>
        </div>
        <div class="sp-meta">
            <span>Updated <span x-text="updatedLabel"></span></span>
            <span class="sp-pill" x-bind:class="'is-' + status" x-text="statusLabel"></span>
        </div>
    </header>

    <div class="sp-banner is-error" x-show="error" role="alert">
        <strong>Unable to refresh metrics</strong>
        <span x-text="error"></span>
    </div>

    <div class="sp-banner" x-show="status === 'stale'" role="status">
        <strong>Metrics are out of date</strong>
        The last snapshot is older than three collection intervals. Check that the scheduler or the process running <code>server-pulse:collect</code> is still running.
    </div>

    <div class="sp-banner" x-show="errors.length" role="status">
        <strong>Some metrics could not be collected</strong>
        <ul>
            <template x-for="item in errors" x-bind:key="item.collector">
                <li><span x-text="item.collector"></span>: <span x-text="item.message"></span></li>
            </template>
        </ul>
    </div>

    <section class="sp-empty" x-show="status === 'empty'">
        <h2>No metrics collected yet</h2>
        <p>Schedule the collector, or run it once to take a first snapshot.</p>
        <code>php artisan server-pulse:collect</code>
    </section>

    <main x-show="snapshot">
        <section class="sp-card sp-alerts" x-show="alerts.active.length || alerts.recent.length" aria-label="Alerts">
            <h2>Alerts</h2>
            <template x-for="alert in alerts.active" x-bind:key="'active-' + alert.id">
                <div class="sp-alert">
                    <span class="sp-badge" x-bind:class="'is-' + alert.severity" x-text="alert.severity"></span>
                    <span class="sp-alert-text" x-text="alertLabel(alert)"></span>
                    <span class="sp-alert-time" x-text="'for ' + since(alert.triggered_at)"></span>
                </div>
            </template>
            <template x-for="alert in alerts.recent" x-bind:key="'recent-' + alert.id">
                <div class="sp-alert">
                    <span class="sp-badge is-resolved">Resolved</span>
                    <span class="sp-alert-text sp-muted" x-text="alertLabel(alert)"></span>
                    <span class="sp-alert-time" x-text="since(alert.resolved_at) + ' ago'"></span>
                </div>
            </template>
        </section>

        <section class="sp-grid sp-cards" aria-label="Overview">
            <article class="sp-card">
                <h2>CPU</h2>
                <div class="sp-value" x-text="percent(cpu?.usage_percent)"></div>
                <div class="sp-sub" x-text="cpu ? cpu.cores + (cpu.cores === 1 ? ' core' : ' cores') : '—'"></div>
                <div class="sp-meter"><div x-bind:class="level(cpu?.usage_percent)" x-bind:style="bar(cpu?.usage_percent)"></div></div>
            </article>

            <article class="sp-card">
                <h2>Memory</h2>
                <div class="sp-value" x-text="percent(memory?.usage_percent)"></div>
                <div class="sp-sub" x-text="memory ? bytes(memory.used) + ' of ' + bytes(memory.total) : '—'"></div>
                <div class="sp-sub" x-show="memory?.swap_total > 0" x-text="'Swap ' + bytes(memory?.swap_used) + ' of ' + bytes(memory?.swap_total)"></div>
                <div class="sp-meter"><div x-bind:class="level(memory?.usage_percent)" x-bind:style="bar(memory?.usage_percent)"></div></div>
            </article>

            <article class="sp-card">
                <h2>Disk <span class="sp-muted" x-text="primaryDisk ? primaryDisk.path : ''"></span></h2>
                <div class="sp-value" x-text="percent(primaryDisk?.usage_percent)"></div>
                <div class="sp-sub" x-text="primaryDisk ? bytes(primaryDisk.free) + ' free of ' + bytes(primaryDisk.total) : '—'"></div>
                <div class="sp-meter"><div x-bind:class="level(primaryDisk?.usage_percent)" x-bind:style="bar(primaryDisk?.usage_percent)"></div></div>
            </article>

            <article class="sp-card">
                <h2>Network</h2>
                <div class="sp-pair">
                    <div><span>Download</span><b x-text="rate(network?.rx_bytes_per_second)"></b></div>
                    <div><span>Upload</span><b x-text="rate(network?.tx_bytes_per_second)"></b></div>
                </div>
            </article>

            <article class="sp-card">
                <h2>Load average</h2>
                <div class="sp-value" x-text="load ? load['1m'].toFixed(2) : '—'"></div>
                <div class="sp-sub" x-text="load ? '5m ' + load['5m'].toFixed(2) + ' · 15m ' + load['15m'].toFixed(2) : '—'"></div>
                <div class="sp-sub" x-show="loadPerCore !== null" x-text="(loadPerCore ?? 0).toFixed(2) + ' per core'"></div>
            </article>

            <article class="sp-card">
                <h2>Uptime</h2>
                <div class="sp-value" x-text="duration(uptime)"></div>
                <div class="sp-sub" x-show="queueWorkers !== null" x-text="queueWorkers + (queueWorkers === 1 ? ' queue worker' : ' queue workers')"></div>
            </article>
        </section>

        <div class="sp-toolbar">
            <h2>History</h2>
            <div class="sp-ranges" role="group" aria-label="Chart range" x-show="ranges.length > 1">
                <template x-for="option in ranges" x-bind:key="option">
                    <button type="button" x-text="option" x-bind:aria-pressed="range === option" x-on:click="selectRange(option)"></button>
                </template>
            </div>
        </div>

        <section class="sp-grid sp-charts" x-bind:class="rangeLoading && 'is-loading'" aria-label="Performance charts">
            <article class="sp-card">
                <h2>CPU utilization</h2>
                <div class="sp-chart"><canvas data-chart="cpu" aria-label="CPU utilization over time" role="img"></canvas></div>
            </article>
            <article class="sp-card">
                <h2>Memory usage</h2>
                <div class="sp-chart"><canvas data-chart="memory" aria-label="Memory usage over time" role="img"></canvas></div>
            </article>
            <article class="sp-card">
                <h2>Network traffic</h2>
                <div class="sp-chart"><canvas data-chart="network" aria-label="Network traffic over time" role="img"></canvas></div>
            </article>
            <article class="sp-card">
                <h2>Disk usage</h2>
                <div class="sp-chart"><canvas data-chart="disk" aria-label="Disk usage over time" role="img"></canvas></div>
            </article>
        </section>

        <section class="sp-application" x-show="applicationEnabled" aria-label="Application">
            <div class="sp-toolbar">
                <h2>Application</h2>
                <span class="sp-muted" x-show="!applicationHasData">No requests or jobs recorded yet in this range.</span>
            </div>

            <div class="sp-grid sp-cards">
                <article class="sp-card">
                    <h2>Requests / min</h2>
                    <div class="sp-value" x-text="count(latestApplication?.requests)"></div>
                    <div class="sp-sub" x-text="latestApplication?.slow_requests ? latestApplication.slow_requests + ' slow' : 'Last minute'"></div>
                </article>
                <article class="sp-card">
                    <h2>Avg response</h2>
                    <div class="sp-value" x-text="ms(latestApplication?.response_ms)"></div>
                    <div class="sp-sub">Last minute</div>
                </article>
                <article class="sp-card">
                    <h2>Error rate</h2>
                    <div class="sp-value" x-text="percent(latestApplication?.error_rate)"></div>
                    <div class="sp-sub" x-text="count(latestApplication?.errors) + ' server errors'"></div>
                </article>
                <article class="sp-card">
                    <h2>Queries / min</h2>
                    <div class="sp-value" x-text="count(latestApplication?.queries)"></div>
                    <div class="sp-sub" x-text="count(latestApplication?.slow_queries) + ' slow'"></div>
                </article>
                <article class="sp-card">
                    <h2>Jobs / min</h2>
                    <div class="sp-value" x-text="count(latestApplication?.jobs_processed)"></div>
                    <div class="sp-sub" x-text="count(latestApplication?.jobs_failed) + ' failed · avg ' + ms(latestApplication?.job_ms)"></div>
                </article>
                <article class="sp-card">
                    <h2>Queue backlog</h2>
                    <div class="sp-value" x-text="count(queueBacklog)"></div>
                    <div class="sp-sub" x-text="count(latestApplication?.exceptions) + ' exceptions last minute'"></div>
                </article>
            </div>

            <div class="sp-grid sp-charts" x-bind:class="rangeLoading && 'is-loading'">
                <article class="sp-card">
                    <h2>Requests per minute</h2>
                    <div class="sp-chart"><canvas data-chart="requests" aria-label="Requests and server errors per minute" role="img"></canvas></div>
                </article>
                <article class="sp-card">
                    <h2>Response time</h2>
                    <div class="sp-chart"><canvas data-chart="response" aria-label="Average response time" role="img"></canvas></div>
                </article>
            </div>

            <div class="sp-grid sp-tables">
                <template x-for="table in [
                    { type: 'slow_request', title: 'Slow requests', duration: true },
                    { type: 'slow_query', title: 'Slow queries', duration: true },
                    { type: 'exception', title: 'Exceptions', duration: false },
                    { type: 'failed_job', title: 'Failed jobs', duration: false },
                ]" x-bind:key="table.type">
                    <article class="sp-card sp-wide">
                        <h2 x-text="table.title"></h2>
                        <p class="sp-muted" x-show="topEvents(table.type).length === 0">None in this range.</p>
                        <div class="sp-scroll" x-show="topEvents(table.type).length > 0">
                            <table class="sp-table sp-events">
                                <thead><tr><th></th><th class="num">Count</th><th class="num" x-show="table.duration">Slowest</th><th class="num">Last seen</th></tr></thead>
                                <tbody>
                                    <template x-for="event in topEvents(table.type)" x-bind:key="event.label + event.location">
                                        <tr>
                                            <td>
                                                <div class="sp-event-label" x-text="event.label"></div>
                                                <div class="sp-muted sp-event-location" x-show="event.location" x-text="event.location"></div>
                                            </td>
                                            <td class="num" x-text="count(event.count)"></td>
                                            <td class="num" x-show="table.duration" x-text="ms(event.max_ms)"></td>
                                            <td class="num" x-text="since(event.last_seen) + ' ago'"></td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                        </div>
                    </article>
                </template>
            </div>
        </section>

        <div class="sp-toolbar" x-show="applicationEnabled"><h2>Server details</h2></div>

        <section class="sp-grid sp-tables" aria-label="Details">
            <article class="sp-card" x-show="services.length">
                <h2>Services</h2>
                <table class="sp-table">
                    <thead><tr><th>Service</th><th>Status</th><th class="num">Processes</th></tr></thead>
                    <tbody>
                        <template x-for="service in services" x-bind:key="service.name">
                            <tr>
                                <td x-text="service.name"></td>
                                <td><span class="sp-dot" x-bind:class="service.running && 'is-running'" x-text="service.running ? 'Running' : 'Stopped'"></span></td>
                                <td class="num" x-text="service.processes"></td>
                            </tr>
                        </template>
                        <tr x-show="queueWorkers !== null">
                            <td>Queue workers</td>
                            <td><span class="sp-dot" x-bind:class="queueWorkers > 0 && 'is-running'" x-text="queueWorkers > 0 ? 'Running' : 'Stopped'"></span></td>
                            <td class="num" x-text="queueWorkers"></td>
                        </tr>
                    </tbody>
                </table>
            </article>

            <article class="sp-card" x-show="partitions.length">
                <h2>Disk partitions</h2>
                <div class="sp-scroll">
                    <table class="sp-table">
                        <thead><tr><th>Path</th><th class="num">Used</th><th class="num">Free</th><th class="num">Total</th><th class="num">Usage</th></tr></thead>
                        <tbody>
                            <template x-for="disk in partitions" x-bind:key="disk.path">
                                <tr>
                                    <td x-text="disk.path"></td>
                                    <td class="num" x-text="bytes(disk.used)"></td>
                                    <td class="num" x-text="bytes(disk.free)"></td>
                                    <td class="num" x-text="bytes(disk.total)"></td>
                                    <td class="num" x-bind:class="level(disk.usage_percent)" x-text="percent(disk.usage_percent)"></td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
            </article>

            <article class="sp-card sp-wide" x-show="interfaces.length">
                <h2>Network interfaces</h2>
                <div class="sp-scroll">
                    <table class="sp-table">
                        <thead><tr><th>Interface</th><th class="num">Down</th><th class="num">Up</th><th class="num">Received</th><th class="num">Sent</th><th class="num">Errors</th></tr></thead>
                        <tbody>
                            <template x-for="nic in interfaces" x-bind:key="nic.name">
                                <tr>
                                    <td x-text="nic.name"></td>
                                    <td class="num" x-text="rate(nic.rx_bytes_per_second)"></td>
                                    <td class="num" x-text="rate(nic.tx_bytes_per_second)"></td>
                                    <td class="num" x-text="bytes(nic.rx_bytes)"></td>
                                    <td class="num" x-text="bytes(nic.tx_bytes)"></td>
                                    <td class="num" x-text="nic.rx_errors + nic.tx_errors"></td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
            </article>
        </section>
    </main>
</div>

@foreach ($assets['scripts'] as $script)
<script>{!! $script !!}</script>
@endforeach
</body>
</html>
