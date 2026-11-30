<?php

declare(strict_types=1);

use ServerPulse\ServerPulse\Tests\TestCase;

uses(TestCase::class)->in(__DIR__);

/**
 * @return array<string, string>
 */
function procFixtures(): array
{
    return require __DIR__.'/Fixtures/proc.php';
}
