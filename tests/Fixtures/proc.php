<?php

declare(strict_types=1);

/**
 * Realistic procfs file contents used across the test suite.
 */
return [
    'stat' => <<<'STAT'
        cpu  1000 0 500 8000 500 0 0 0 0 0
        cpu0 500 0 250 4000 250 0 0 0 0 0
        cpu1 500 0 250 4000 250 0 0 0 0 0
        intr 12345
        ctxt 67890
        STAT,

    'meminfo' => <<<'MEMINFO'
        MemTotal:        8000000 kB
        MemFree:         1000000 kB
        MemAvailable:    6000000 kB
        Buffers:          200000 kB
        Cached:          3000000 kB
        SwapTotal:       2000000 kB
        SwapFree:        1500000 kB
        HugePages_Total:       0
        MEMINFO,

    'loadavg' => "0.52 0.48 0.30 2/345 12345\n",

    'uptime' => "93784.52 180000.10\n",

    'net/dev' => <<<'NETDEV'
        Inter-|   Receive                                                |  Transmit
         face |bytes    packets errs drop fifo frame compressed multicast|bytes    packets errs drop fifo colls carrier compressed
            lo:    5000      50    0    0    0     0          0         0     5000      50    0    0    0     0       0          0
          eth0: 1000000    1000    1    2    0     0          0         0   500000     800    3    4    0     0       0          0
        NETDEV,

    '1/comm' => "systemd\n",
    '1/cmdline' => "/sbin/init\0",
    '210/comm' => "nginx\n",
    '210/cmdline' => "nginx: master process /usr/sbin/nginx\0",
    '211/comm' => "nginx\n",
    '211/cmdline' => "nginx: worker process\0",
    '320/comm' => "php-fpm8.3\n",
    '320/cmdline' => "php-fpm: master process (/etc/php/8.3/fpm/php-fpm.conf)\0",
    '400/comm' => "php8.3\n",
    '400/cmdline' => "php8.3\0/home/forge/app/artisan\0queue:work\0redis\0",
    '401/comm' => "php8.3\n",
    '401/cmdline' => "php8.3\0artisan\0horizon\0",
];
