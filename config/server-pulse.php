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

    ],

    /*
    |--------------------------------------------------------------------------
    | Live Metrics Storage
    |--------------------------------------------------------------------------
    |
    | The latest snapshot and the previous CPU and network counters are kept
    | in a Laravel cache store. Redis is recommended in production.
    |
    */

    'storage' => [
        'store' => env('SERVER_PULSE_CACHE_STORE'),
        'prefix' => 'server-pulse',
    ],

    /*
    |--------------------------------------------------------------------------
    | Dashboard and API Routes
    |--------------------------------------------------------------------------
    |
    | Routes are protected by this middleware and the "viewServerPulse" gate.
    |
    */

    'dashboard' => [
        'enabled' => env('SERVER_PULSE_DASHBOARD_ENABLED', true),
        'path' => env('SERVER_PULSE_PATH', 'server-pulse'),
        'middleware' => ['web', 'auth'],
    ],

];
