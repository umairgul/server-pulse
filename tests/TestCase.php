<?php

declare(strict_types=1);

namespace ServerPulse\ServerPulse\Tests;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Orchestra\Testbench\TestCase as Orchestra;
use ServerPulse\ServerPulse\ServerPulseServiceProvider;

abstract class TestCase extends Orchestra
{
    use LazilyRefreshDatabase;

    protected ?string $procPath = null;

    protected function getPackageProviders($app): array
    {
        return [
            ServerPulseServiceProvider::class,
        ];
    }

    /**
     * Config overrides applied before the providers boot, for behavior decided at boot time.
     *
     * @var array<string, mixed>
     */
    protected array $bootConfig = [];

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('a', 32)));
        $app['config']->set('cache.default', 'array');
        $app['config']->set('server-pulse.server_id', 'test-server');
        $app['config']->set($this->bootConfig);
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
    }

    /**
     * Rebuild the application with config applied before the package boots.
     *
     * @param  array<string, mixed>  $config
     */
    public function rebootWithConfig(array $config): void
    {
        $this->bootConfig = $config;

        $this->refreshApplication();
    }

    /**
     * Point the package at a temporary procfs containing the given files.
     *
     * @param  array<string, string>  $files  Paths relative to the proc root, e.g. "net/dev".
     */
    public function fakeProc(array $files): string
    {
        $this->procPath ??= sys_get_temp_dir().'/server-pulse-proc-'.bin2hex(random_bytes(6));

        foreach ($files as $file => $contents) {
            $path = $this->procPath.'/'.$file;

            @mkdir(dirname($path), 0777, true);
            file_put_contents($path, $contents);
        }

        config()->set('server-pulse.proc_path', $this->procPath);

        return $this->procPath;
    }

    protected function tearDown(): void
    {
        if ($this->procPath !== null) {
            (new Filesystem)->deleteDirectory($this->procPath);
        }

        parent::tearDown();
    }
}
