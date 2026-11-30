<?php

declare(strict_types=1);

namespace ServerPulse\ServerPulse\Console\Commands;

use Illuminate\Config\Repository;
use Illuminate\Console\Command;
use ServerPulse\ServerPulse\Services\ApplicationRecorder;
use ServerPulse\ServerPulse\Services\MetricsManager;

class CollectMetricsCommand extends Command
{
    /**
     * The command signature.
     */
    protected $signature = 'server-pulse:collect
                            {--json : Print the collected snapshot as JSON}';

    /**
     * The command description.
     */
    protected $description = 'Collect a server metrics snapshot and store it as the latest reading';

    /**
     * Execute the console command.
     */
    public function handle(MetricsManager $metrics, Repository $config, ApplicationRecorder $recorder): int
    {
        // The collector's own cache and database work is not application traffic.
        $recorder->pause();

        if (! $config->boolean('server-pulse.enabled')) {
            $this->components->warn('Server Pulse is disabled.');

            return self::SUCCESS;
        }

        $snapshot = $metrics->collect();

        if ($this->option('json')) {
            $this->line((string) json_encode($snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return $snapshot->metrics === [] && $snapshot->errors !== [] ? self::FAILURE : self::SUCCESS;
        }

        foreach ($snapshot->errors as $collector => $message) {
            $this->components->warn("[{$collector}] {$message}");
        }

        if ($snapshot->metrics === [] && $snapshot->errors !== []) {
            $this->components->error('No metrics could be collected.');

            return self::FAILURE;
        }

        $this->components->info(sprintf(
            'Collected %s for server [%s].',
            implode(', ', array_keys($snapshot->metrics)) ?: 'no metrics',
            $snapshot->serverId,
        ));

        return self::SUCCESS;
    }
}
