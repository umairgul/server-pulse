<?php

declare(strict_types=1);

namespace ServerPulse\ServerPulse\Console\Commands;

use Illuminate\Config\Repository;
use Illuminate\Console\Command;
use ServerPulse\ServerPulse\Services\ApplicationRecorder;
use ServerPulse\ServerPulse\Services\MetricsManager;
use Throwable;

/**
 * Collects metrics on a fixed interval in a single long-running process. Run it under
 * Supervisor or systemd; it exits cleanly on SIGTERM / SIGINT and when it exceeds its
 * memory limit, so the process manager can restart it.
 */
class WorkCommand extends Command
{
    /**
     * The command signature.
     */
    protected $signature = 'server-pulse:work
                            {--interval= : Seconds between collections (defaults to server-pulse.collection_interval)}
                            {--memory=128 : Exit once memory usage exceeds this many megabytes}
                            {--max-runs=0 : Exit after this many collections (0 runs until stopped)}';

    /**
     * The command description.
     */
    protected $description = 'Collect server metrics continuously on a fixed interval';

    private bool $shouldStop = false;

    /**
     * Execute the console command.
     */
    public function handle(MetricsManager $metrics, Repository $config, ApplicationRecorder $recorder): int
    {
        if (! $config->boolean('server-pulse.enabled')) {
            $this->components->warn('Server Pulse is disabled.');

            return self::SUCCESS;
        }

        $recorder->pause();

        $interval = max(1, (int) ($this->option('interval') ?? $config->integer('server-pulse.collection_interval', 5)));
        $memoryLimit = max(16, (int) $this->option('memory')) * 1024 * 1024;
        $maxRuns = max(0, (int) $this->option('max-runs'));

        // Signal constants only exist with the pcntl extension, which Windows lacks.
        if (extension_loaded('pcntl')) {
            $this->trap([SIGTERM, SIGINT, SIGQUIT], function (): void {
                $this->shouldStop = true;
            });
        }

        $this->components->info("Collecting server metrics every {$interval}s. Press Ctrl+C to stop.");

        $runs = 0;

        while (! $this->shouldStop) {
            $started = microtime(true);

            try {
                $snapshot = $metrics->collect();

                foreach ($snapshot->errors as $collector => $message) {
                    $this->components->warn("[{$collector}] {$message}");
                }
            } catch (Throwable $e) {
                // One failed collection must not stop the worker; the next one may succeed.
                report($e);
                $this->components->error($e->getMessage());
            }

            $runs++;

            if ($maxRuns > 0 && $runs >= $maxRuns) {
                break;
            }

            if (memory_get_usage(true) >= $memoryLimit) {
                $this->components->warn('Memory limit exceeded; exiting so the process manager can restart the worker.');

                break;
            }

            $this->sleepUntil($started + $interval);
        }

        return self::SUCCESS;
    }

    /**
     * Sleep in short steps, so a stop signal is handled within a quarter of a second.
     */
    private function sleepUntil(float $deadline): void
    {
        while (! $this->shouldStop && ($remaining = $deadline - microtime(true)) > 0) {
            usleep((int) (min($remaining, 0.25) * 1_000_000));
        }
    }
}
