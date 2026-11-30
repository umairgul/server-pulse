<?php

declare(strict_types=1);

// debug_backtrace() locates the application code behind a slow query, only on that slow path.
arch()->preset()->php()->ignoring('debug_backtrace');

arch()->preset()->security();

arch('it will not use dd(), ddd(), env(), or exit()')
    ->expect(['dd', 'ddd', 'env', 'exit'])
    ->each->not->toBeUsed();

arch('the package source declares strict types')
    ->expect('ServerPulse\ServerPulse')
    ->toUseStrictTypes();
