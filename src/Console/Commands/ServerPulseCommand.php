<?php

declare(strict_types=1);

namespace ServerPulse\ServerPulse\Console\Commands;

use Illuminate\Console\Command;

class ServerPulseCommand extends Command
{
    /**
     * The command signature.
     */
    protected $signature = 'server-pulse:placeholder';

    /**
     * The command description.
     */
    protected $description = 'Placeholder Artisan command shipped by the package server-pulse.';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $this->line('ServerPulse placeholder command executed.');

        return self::SUCCESS;
    }
}
