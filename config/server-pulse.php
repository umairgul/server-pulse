<?php

declare(strict_types=1);

use ServerPulse\ServerPulse\Collectors;

return [

    /*
    |--------------------------------------------------------------------------
    | Server Pulse Master Switch
    |--------------------------------------------------------------------------
    |
    | When disabled, the collect command does nothing and the metrics routes
    | are not registered.
    |
    */

    'enabled' => env('SERVER_PULSE_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | Server Identifier
    |--------------------------------------------------------------------------
    |
    | Every server keeps its own metrics namespace, so set a unique identifier
    | when several servers share the same cache store.
    |
    */

    'server_id' => env('SERVER_PULSE_SERVER_ID', gethostname() ?: 'default'),

    /*
    |--------------------------------------------------------------------------
    | Proc Filesystem Path
    |--------------------------------------------------------------------------
    |
    | Linux metrics are read from procfs. Override this when the host's /proc
    | is mounted somewhere else, for example inside a container.
    |
    */

    'proc_path' => env('SERVER_PULSE_PROC_PATH', '/proc'),

    /*
    |--------------------------------------------------------------------------
    | Collection Interval
    |--------------------------------------------------------------------------
    |
    | The number of seconds between collections. This is informational for
    | your scheduler or supervisor setup and is used to size cache lifetimes.
    |
    */

    'collection_interval' => (int) env('SERVER_PULSE_COLLECTION_INTERVAL', 5),

    /*
    |--------------------------------------------------------------------------
    | Collectors
    |--------------------------------------------------------------------------
    |
    | Each collector implements the MetricCollector contract. Disable one by
    | setting "enabled" to false, or register your own collector class.
    |
    */

    'collectors' => [

        Collectors\CpuCollector::class => [
            'enabled' => env('SERVER_PULSE_CPU_ENABLED', true),
        ],

        Collectors\MemoryCollector::class => [
            'enabled' => env('SERVER_PULSE_MEMORY_ENABLED', true),
        ],

        Collectors\DiskCollector::class => [
            'enabled' => env('SERVER_PULSE_DISK_ENABLED', true),
            'paths' => ['/'],
        ],

        Collectors\NetworkCollector::class => [
            'enabled' => env('SERVER_PULSE_NETWORK_ENABLED', true),
            'interfaces' => [],
            'ignore' => ['lo'],
        ],

        Collectors\LoadCollector::class => [
            'enabled' => env('SERVER_PULSE_LOAD_ENABLED', true),
        ],

        Collectors\UptimeCollector::class => [
            'enabled' => env('SERVER_PULSE_UPTIME_ENABLED', true),
        ],

        Collectors\ServicesCollector::class => [
            'enabled' => env('SERVER_PULSE_SERVICES_ENABLED', true),

            // Display name => process names (wildcards allowed, max 15 characters).
            'services' => [
                'Nginx' => ['nginx'],
                'PHP-FPM' => ['php-fpm*'],
                'MySQL' => ['mysqld', 'mariadbd'],
                'Redis' => ['redis-server'],
                'Supervisor' => ['supervisord'],
            ],

            // Processes whose command line contains any of these count as queue workers.
            'queue_workers' => ['artisan queue:work', 'artisan horizon'],
        ],

        Collectors\QueueCollector::class => [
            'enabled' => env('SERVER_PULSE_QUEUE_ENABLED', true),
            'connection' => env('SERVER_PULSE_QUEUE_CONNECTION'),
            'queues' => ['default'],
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Live Metrics Storage
    |--------------------------------------------------------------------------
    |
    | The latest snapshot and the previous CPU and network counters are kept
    | in a Laravel cache store. Redis is recommended in production. The
    | dashboard charts keep the most recent "history_points" collections
    | (720 points is one hour at a five-second interval).
    |
    */

    'storage' => [
        'store' => env('SERVER_PULSE_CACHE_STORE'),
        'prefix' => 'server-pulse',
        'history_points' => (int) env('SERVER_PULSE_HISTORY_POINTS', 720),
    ],

    /*
    |--------------------------------------------------------------------------
    | Database History
    |--------------------------------------------------------------------------
    |
    | Live points are averaged into one row per "aggregate_seconds" and kept
    | for "retention_days" (0 keeps them forever). Alerts are stored here too.
    | Publish and run the migrations before enabling this.
    |
    */

    'database' => [
        'enabled' => env('SERVER_PULSE_DATABASE_ENABLED', true),
        'connection' => env('SERVER_PULSE_DB_CONNECTION'),
        'aggregate_seconds' => (int) env('SERVER_PULSE_AGGREGATE_SECONDS', 60),
        'retention_days' => (int) env('SERVER_PULSE_RETENTION_DAYS', 14),
    ],

    /*
    |--------------------------------------------------------------------------
    | Alerts
    |--------------------------------------------------------------------------
    |
    | Thresholds are compared with each aggregated period, so a short spike
    | does not trigger an alert. CPU, memory and disk are percentages; load
    | is the raw 1-minute load average, so size it to your core count. Set
    | a level to null to disable it.
    |
    | Notifications go to the on-demand routes in "notify" (a comma-separated
    | string becomes a list). While an alert stays open, a reminder is sent
    | every "cooldown" minutes; 0 disables reminders and flap protection.
    | Listen for the AlertTriggered and AlertResolved events for other channels.
    |
    */

    'alerts' => [
        'enabled' => env('SERVER_PULSE_ALERTS_ENABLED', true),

        'thresholds' => [
            'cpu' => ['warning' => 80, 'critical' => 95],
            'memory' => ['warning' => 80, 'critical' => 95],
            'disk' => ['warning' => 80, 'critical' => 95],
            'load' => ['warning' => null, 'critical' => null],
            'error_rate' => ['warning' => 5, 'critical' => 15],
        ],

        // The HTTP error rate (5xx responses) is only checked for minutes with at least this many requests.
        'error_rate_min_requests' => 20,

        'cooldown' => (int) env('SERVER_PULSE_ALERT_COOLDOWN', 60),

        'notify' => [
            'mail' => env('SERVER_PULSE_ALERT_MAIL'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Application Monitoring
    |--------------------------------------------------------------------------
    |
    | Records request throughput, response times and 5xx errors, query counts
    | and slow queries, queue job results, and reported exceptions. Metrics
    | are buffered in memory and written after the response is sent. Routes
    | are recorded by URI pattern and SQL without bindings. Lower the sample
    | rate on busy applications; slow queries, exceptions and failed jobs
    | are always recorded. Requires database history for the dashboard.
    |
    */

    'application' => [
        'enabled' => env('SERVER_PULSE_APM_ENABLED', true),
        'sample_rate' => (float) env('SERVER_PULSE_APM_SAMPLE_RATE', 1.0),

        'requests' => true,
        'queries' => true,
        'jobs' => true,
        'exceptions' => true,

        'slow_request_ms' => (int) env('SERVER_PULSE_SLOW_REQUEST_MS', 1000),
        'slow_query_ms' => (int) env('SERVER_PULSE_SLOW_QUERY_MS', 500),

        // Store exception messages. QueryException messages never include bindings.
        'exception_messages' => true,

        // Request paths that are not recorded. The dashboard path is always ignored.
        'ignore_paths' => ['up', 'telescope*', 'horizon*', '_debugbar*', 'livewire/livewire*'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Dashboard and API Routes
    |--------------------------------------------------------------------------
    |
    | Routes are protected by this middleware and the "viewServerPulse" gate.
    | The refresh interval is how often the dashboard polls, in seconds, and
    | is independent of the collection interval.
    |
    */

    'dashboard' => [
        'enabled' => env('SERVER_PULSE_DASHBOARD_ENABLED', true),
        'path' => env('SERVER_PULSE_PATH', 'server-pulse'),
        'middleware' => ['web', 'auth'],
        'refresh_interval' => (int) env('SERVER_PULSE_REFRESH_INTERVAL', 5),
    ],

];
