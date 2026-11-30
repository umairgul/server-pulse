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

    const timeLabel = (ms) => new Date(ms).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });

    const axisPercent = (value) => `${value}%`;

    window.Alpine.data('serverPulse', (options) => {
        // Kept outside Alpine's reactive state: Chart.js instances must not be proxied,
        // and the history buffer is only read when redrawing charts.
        let history = [];
        const charts = {};

        const chartDefinitions = {
            cpu: { series: [['cpu', 'CPU', 1]], format: percentFormat, axis: axisPercent, percent: true },
            memory: { series: [['memory', 'Memory', 2]], format: percentFormat, axis: axisPercent, percent: true },
            disk: { series: [['disk', 'Disk', 3]], format: percentFormat, axis: axisPercent, percent: true },
            network: { series: [['rx', 'Download', 1], ['tx', 'Upload', 4]], format: rateFormat, axis: rateFormat, percent: false },
        };

        return {
            snapshot: null,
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
                    const url = new URL(options.historyUrl, window.location.href);
                    if (history.length > 0) url.searchParams.set('since', history[history.length - 1].t);
                    const points = await this.request(url);

                    this.snapshot = latest.data;
                    this.error = null;
                    history = history.concat(points.data).slice(-2000);
                    this.updateCharts();
                } catch (error) {
                    this.error = error.message;
                } finally {
                    this.loading = false;
                }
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
                const labels = history.map((point) => timeLabel(point.t));

                for (const chart of Object.values(charts)) {
                    chart.data.labels = labels;
                    for (const dataset of chart.data.datasets) {
                        dataset.data = history.map((point) => point[dataset.key] ?? null);
                    }
                    chart.update('none');
                }
            },
        };
    });
});
