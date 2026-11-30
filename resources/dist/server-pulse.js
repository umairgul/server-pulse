/* Server Pulse dashboard. Requires Chart.js (window.Chart) and Alpine.js. */
document.addEventListener('alpine:init', () => {
    const percentFormat = (value) => (value === null || value === undefined ? '—' : `${Number(value).toFixed(1)}%`);

    const bytesFormat = (value) => {
        if (value === null || value === undefined) return '—';
        const units = ['B', 'KB', 'MB', 'GB', 'TB', 'PB'];
        let size = Number(value);
        let unit = 0;
        while (Math.abs(size) >= 1024 && unit < units.length - 1) {
            size /= 1024;
            unit++;
        }
        return `${size.toFixed(unit === 0 ? 0 : 1)} ${units[unit]}`;
    };

    const rateFormat = (value) => (value === null || value === undefined ? '—' : `${bytesFormat(value)}/s`);

    const durationFormat = (seconds) => {
        if (seconds === null || seconds === undefined) return '—';
        const days = Math.floor(seconds / 86400);
        const hours = Math.floor((seconds % 86400) / 3600);
        const minutes = Math.floor((seconds % 3600) / 60);
        if (days > 0) return `${days}d ${hours}h`;
        if (hours > 0) return `${hours}h ${minutes}m`;
        return `${minutes}m ${Math.floor(seconds % 60)}s`;
    };

    const timeLabel = (ms, withDate) =>
        withDate
            ? new Date(ms).toLocaleString([], { month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit' })
            : new Date(ms).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });

    const axisPercent = (value) => `${value}%`;

    const msFormat = (value) => {
        if (value === null || value === undefined) return '—';
        return value >= 1000 ? `${(value / 1000).toFixed(2)} s` : `${Math.round(value)} ms`;
    };

    const countFormat = (value) => (value === null || value === undefined ? '—' : Number(value).toLocaleString([], { maximumFractionDigits: 1 }));

    window.Alpine.data('serverPulse', (options) => {
        // Kept outside Alpine's reactive state: Chart.js instances must not be proxied,
        // and the history buffer is only read when redrawing charts.
        let history = [];
        let applicationSeries = [];
        let applicationFetchedAt = 0;
        const charts = {};

        const chartDefinitions = {
            cpu: { series: [['cpu', 'CPU', 1]], format: percentFormat, axis: axisPercent, percent: true },
            memory: { series: [['memory', 'Memory', 2]], format: percentFormat, axis: axisPercent, percent: true },
            disk: { series: [['disk', 'Disk', 3]], format: percentFormat, axis: axisPercent, percent: true },
            network: { series: [['rx', 'Download', 1], ['tx', 'Upload', 4]], format: rateFormat, axis: rateFormat, percent: false },
            requests: { series: [['requests', 'Requests', 1], ['errors', '5xx errors', 4]], format: countFormat, axis: countFormat, percent: false, application: true },
            response: { series: [['response_ms', 'Avg response', 2]], format: msFormat, axis: msFormat, percent: false, application: true },
        };

        return {
            snapshot: null,
            alerts: { active: [], recent: [] },
            application: null,
            applicationEnabled: Boolean(options.applicationUrl),
            range: options.ranges[0],
            ranges: options.ranges,
            rangeLoading: false,
            rangeFetchedAt: 0,
            loading: true,
            error: null,
            now: Date.now(),

            async init() {
                await this.refresh();
                this.buildCharts();

                setInterval(() => this.refresh(), options.refreshInterval * 1000);
                setInterval(() => (this.now = Date.now()), 1000);

                window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', () => this.buildCharts());
            },

            async refresh() {
                try {
                    const latest = await this.request(options.metricsUrl);
                    this.snapshot = latest.data;
                    this.error = null;
                    await this.refreshHistory();
                } catch (error) {
                    this.error = error.message;
                } finally {
                    this.loading = false;
                }

                this.refreshAlerts();
                this.refreshApplication();
            },

            async refreshApplication(force = false) {
                // Application metrics are stored once per minute; there is no point polling faster.
                if (!options.applicationUrl || (!force && Date.now() - applicationFetchedAt < 60000)) return;
                applicationFetchedAt = Date.now();

                try {
                    const url = new URL(options.applicationUrl, window.location.href);
                    url.searchParams.set('range', this.range);
                    this.application = (await this.request(url)).data;
                    applicationSeries = this.application?.series ?? [];
                    this.updateCharts();
                } catch {
                    // Shown as an empty section; the metrics error banner covers auth failures.
                }
            },

            get latestApplication() {
                // Read reactive state only, so Alpine re-evaluates this once data arrives.
                const series = this.application?.series ?? [];
                return series.length > 0 ? series[series.length - 1] : null;
            },

            get applicationHasData() {
                return (this.application?.series?.length ?? 0) > 0;
            },

            topEvents(type) {
                return this.application?.top?.[type] ?? [];
            },

            get queueBacklog() {
                return this.metric('queue')?.total ?? null;
            },

            ms: msFormat,
            count: countFormat,

            async refreshHistory(force = false) {
                const url = new URL(options.historyUrl, window.location.href);
                url.searchParams.set('range', this.range);

                if (this.range === '1h') {
                    if (history.length > 0 && !force) url.searchParams.set('since', history[history.length - 1].t);
                    const points = await this.request(url);
                    history = (force ? [] : history).concat(points.data).slice(-2000);
                } else {
                    // Stored ranges change once per aggregation period; refetch at most every minute.
                    if (!force && Date.now() - this.rangeFetchedAt < 60000) return;
                    const points = await this.request(url);
                    history = points.data;
                    this.rangeFetchedAt = Date.now();
                }

                this.updateCharts();
            },

            async selectRange(range) {
                if (range === this.range) return;
                this.range = range;
                this.rangeLoading = true;
                try {
                    await Promise.all([this.refreshHistory(true), this.refreshApplication(true)]);
                    this.error = null;
                } catch (error) {
                    this.error = error.message;
                } finally {
                    this.rangeLoading = false;
                }
            },

            async refreshAlerts() {
                try {
                    this.alerts = (await this.request(options.alertsUrl)).data;
                } catch {
                    // Alerts are optional; the metrics error banner already covers auth failures.
                }
            },

            alertLabel(alert) {
                const names = { cpu: 'CPU usage', memory: 'Memory usage', disk: 'Disk usage', load: 'Load average', error_rate: 'HTTP error rate' };
                const format = (value) => (alert.metric === 'load' ? Number(value).toFixed(2) : percentFormat(value));
                return `${names[alert.metric] ?? alert.metric} ${format(alert.actual_value)} (threshold ${format(alert.threshold)})`;
            },

            since(iso) {
                const seconds = Math.max(0, Math.round((this.now - Date.parse(iso)) / 1000));
                if (seconds < 60) return `${seconds}s`;
                if (seconds < 3600) return `${Math.floor(seconds / 60)}m`;
                return durationFormat(seconds);
            },

            async request(url) {
                const response = await fetch(url, {
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                });

                if (response.status === 401 || response.status === 419) {
                    throw new Error('Your session has expired. Reload the page to sign in again.');
                }
                if (response.status === 403) {
                    throw new Error('You are not authorized to view server metrics.');
                }
                if (!response.ok) {
                    throw new Error(`Metrics request failed with status ${response.status}.`);
                }

                return response.json();
            },

            // Status

            get status() {
                if (this.loading) return 'loading';
                if (!this.snapshot) return this.error ? 'error' : 'empty';
                if (this.error) return 'error';
                return this.age > options.collectionInterval * 3 * 1000 ? 'stale' : 'live';
            },

            get statusLabel() {
                return { loading: 'Loading', empty: 'No data', error: 'Error', stale: 'Stale', live: 'Live' }[this.status];
            },

            get age() {
                return this.snapshot ? Math.max(0, this.now - Date.parse(this.snapshot.collected_at)) : null;
            },

            get updatedLabel() {
                if (this.age === null) return 'Never';
                const seconds = Math.round(this.age / 1000);
                if (seconds < 60) return `${seconds}s ago`;
                return `${durationFormat(seconds)} ago`;
            },

            // Metrics

            metric(name) {
                return this.snapshot?.metrics?.[name] ?? null;
            },

            get errors() {
                return Object.entries(this.snapshot?.errors ?? {}).map(([collector, message]) => ({ collector, message }));
            },

            get cpu() {
                return this.metric('cpu');
            },

            get memory() {
                return this.metric('memory');
            },

            get partitions() {
                return this.metric('disk')?.partitions ?? [];
            },

            get primaryDisk() {
                return this.partitions[0] ?? null;
            },

            get network() {
                return this.metric('network');
            },

            get interfaces() {
                return Object.entries(this.network?.interfaces ?? {}).map(([name, counters]) => ({ name, ...counters }));
            },

            get load() {
                return this.metric('load');
            },

            get loadPerCore() {
                const cores = this.cpu?.cores;
                return this.load && cores ? this.load['1m'] / cores : null;
            },

            get uptime() {
                return this.metric('uptime')?.seconds ?? null;
            },

            get services() {
                return this.metric('services')?.services ?? [];
            },

            get queueWorkers() {
                return this.metric('services')?.queue_workers ?? null;
            },

            level(percent) {
                if (percent === null || percent === undefined) return 'is-unknown';
                if (percent >= 95) return 'is-critical';
                if (percent >= 80) return 'is-warning';
                return 'is-ok';
            },

            bar(percent) {
                return `width: ${Math.max(0, Math.min(100, percent ?? 0))}%`;
            },

            percent: percentFormat,
            bytes: bytesFormat,
            rate: rateFormat,
            duration: durationFormat,

            // Charts

            buildCharts() {
                const css = getComputedStyle(this.$root);
                const token = (name) => css.getPropertyValue(name).trim();

                for (const [name, definition] of Object.entries(chartDefinitions)) {
                    const canvas = this.$root.querySelector(`[data-chart="${name}"]`);
                    if (!canvas) continue;

                    charts[name]?.destroy();
                    charts[name] = new window.Chart(canvas, {
                        type: 'line',
                        data: {
                            labels: [],
                            datasets: definition.series.map(([key, label, color]) => ({
                                key,
                                label,
                                data: [],
                                borderColor: token(`--sp-series-${color}`),
                                backgroundColor: token(`--sp-series-${color}-fill`),
                                fill: definition.series.length === 1,
                                borderWidth: 2,
                                pointRadius: 0,
                                pointHoverRadius: 3,
                                tension: 0.3,
                            })),
                        },
                        options: {
                            animation: false,
                            responsive: true,
                            maintainAspectRatio: false,
                            interaction: { mode: 'index', intersect: false },
                            scales: {
                                x: {
                                    ticks: { color: token('--sp-text-muted'), maxTicksLimit: 6, maxRotation: 0 },
                                    grid: { display: false },
                                    border: { color: token('--sp-border') },
                                },
                                y: {
                                    min: 0,
                                    max: definition.percent ? 100 : undefined,
                                    ticks: { color: token('--sp-text-muted'), maxTicksLimit: 5, callback: (value) => definition.axis(value) },
                                    grid: { color: token('--sp-grid') },
                                    border: { display: false },
                                },
                            },
                            plugins: {
                                legend: {
                                    display: definition.series.length > 1,
                                    align: 'end',
                                    labels: { color: token('--sp-text-muted'), boxWidth: 10, boxHeight: 10 },
                                },
                                tooltip: {
                                    callbacks: { label: (context) => `${context.dataset.label}: ${definition.format(context.parsed.y)}` },
                                },
                            },
                        },
                    });
                }

                this.updateCharts();
            },

            updateCharts() {
                const withDate = this.range === '7d';
                const labels = history.map((point) => timeLabel(point.t, withDate));

                const applicationLabels = applicationSeries.map((point) => timeLabel(point.t, withDate));

                for (const [name, chart] of Object.entries(charts)) {
                    const source = chartDefinitions[name].application ? applicationSeries : history;
                    chart.data.labels = chartDefinitions[name].application ? applicationLabels : labels;
                    for (const dataset of chart.data.datasets) {
                        dataset.data = source.map((point) => point[dataset.key] ?? null);
                    }
                    chart.update('none');
                }
            },
        };
    });
});
