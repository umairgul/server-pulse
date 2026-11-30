<?php

declare(strict_types=1);

namespace ServerPulse\ServerPulse\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @see \ServerPulse\ServerPulse\ServerPulse
 */
class ServerPulse extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \ServerPulse\ServerPulse\ServerPulse::class;
    }
}
