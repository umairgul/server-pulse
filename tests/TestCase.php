<?php

declare(strict_types=1);

namespace ServerPulse\ServerPulse\Tests;

use Orchestra\Testbench\TestCase as Orchestra;
use ServerPulse\ServerPulse\ServerPulseServiceProvider;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [
            ServerPulseServiceProvider::class,
        ];
    }
}
