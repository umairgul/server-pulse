<?php

declare(strict_types=1);

namespace ServerPulse\ServerPulse\Services;

use Carbon\CarbonInterface;
use Composer\Autoload\ClassLoader;
use Illuminate\Config\Repository as Config;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Lottery;
use Illuminate\Support\Str;
use ReflectionClass;
use ServerPulse\ServerPulse\Models\Event;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Buffers application metrics for the current request or job in memory and writes them
 * once, after the response has been sent, as atomic per-minute cache counters plus a few
 * event rows. It is a scoped instance, so each request or job starts with an empty buffer.
 *
 * Recording must never break the host application, so flush failures are swallowed.
 */
class ApplicationRecorder
{
    public const array COUNTERS = [
        'requests', 'request_errors', 'request_ms', 'slow_requests', 'queries', 'slow_queries',
        'jobs_processed', 'jobs_failed', 'job_ms', 'exceptions',
    ];

    /**
     * Event rows written per request or job, so an error storm cannot flood the database.
     */
    private const int MAX_EVENTS = 20;

    /** @var array<string, float> */
    private array $counters = [];

    /** @var list<array{type: string, fingerprint: string, label: string, location: string|null, duration_ms: float|null, occurred_at: CarbonInterface}> */
    private array $events = [];

    /** @var array<string, float> */
    private array $jobStarts = [];

    private bool $paused = false;

    private bool $flushing = false;

    public function __construct(
        private readonly MetricsStore $store,
        private readonly Config $config,
    ) {}

    /**
     * Stop recording in this process, e.g. for Server Pulse's own collect command.
     */
    public function pause(): void
    {
        $this->paused = true;
        $this->counters = [];
        $this->events = [];
    }

    public function request(Request $request, Response $response): void
    {
        if (! $this->recording('requests') || Str::is($this->ignoredPaths(), $request->path())) {
            return;
        }

        $started = $request->server('REQUEST_TIME_FLOAT');
        $duration = is_numeric($started) ? max(0, (microtime(true) - (float) $started) * 1000) : null;

        $this->add('requests');

        if ($response->getStatusCode() >= 500) {
            $this->add('request_errors');
        }

        if ($duration === null) {
            return;
        }

        $this->add('request_ms', $duration);

        if ($duration >= $this->config->integer('server-pulse.application.slow_request_ms', 1000)) {
            $route = $request->route();
            $uri = $route instanceof Route ? '/'.ltrim($route->uri(), '/') : '(unmatched route)';

            $this->add('slow_requests');
            $this->event(Event::SLOW_REQUEST, $request->getMethod().' '.$uri, null, $duration);
        }
    }

    public function query(QueryExecuted $query): void
    {
        if ($this->flushing || ! $this->recording('queries')) {
            return;
        }

        $this->add('queries');

        if ($query->time >= $this->config->integer('server-pulse.application.slow_query_ms', 500)) {
            $this->add('slow_queries');
            // The SQL keeps its "?" placeholders; bindings are never stored.
            $this->event(Event::SLOW_QUERY, Str::limit($query->sql, 1000), $this->callerLocation(), (float) $query->time);
        }
    }

    public function jobStarted(Job $job): void
    {
        if ($this->recording('jobs')) {
            $this->jobStarts[$this->jobKey($job)] = microtime(true);
        }
    }

    public function jobFinished(Job $job, bool $failed, ?Throwable $exception = null): void
    {
        $started = $this->jobStarts[$this->jobKey($job)] ?? null;
        unset($this->jobStarts[$this->jobKey($job)]);

        if ($this->recording('jobs')) {
            $this->add($failed ? 'jobs_failed' : 'jobs_processed');

            if ($started !== null) {
                $this->add('job_ms', (microtime(true) - $started) * 1000);
            }

            if ($failed) {
                $this->event(Event::FAILED_JOB, $job->resolveName(), $exception === null ? null : $exception::class, null);
            }
        }

        // Queue workers are long-lived; write each job's metrics as soon as it finishes.
        $this->flush();
    }

    /**
     * A job attempt threw but will be retried: drop its timer and write what it recorded.
     */
    public function jobReleased(Job $job): void
    {
        unset($this->jobStarts[$this->jobKey($job)]);

        $this->flush();
    }

    public function exception(Throwable $exception): void
    {
        if ($this->flushing || ! $this->recording('exceptions')) {
            return;
        }

        $this->add('exceptions');

        $label = $exception::class;

        if ($this->config->boolean('server-pulse.application.exception_messages', true)) {
            // A QueryException's message embeds the bindings; keep only the placeholder SQL.
            $message = $exception instanceof QueryException
                ? 'SQLSTATE['.$exception->getCode().'] in: '.$exception->getSql()
                : $exception->getMessage();

            $label .= $message === '' ? '' : ': '.Str::limit($message, 500);
        }

        $location = $this->relativePath($exception->getFile()).':'.$exception->getLine();

        $this->event(Event::EXCEPTION, $label, $location, null, $exception::class.'@'.$location);

        // Queue workers report a job's exception after its events, and reset scoped
        // instances before the next job, so exceptions are written straight away.
        $this->flush();
    }

    /**
     * Write the buffered counters and events, then clear the buffer.
     */
    public function flush(): void
    {
        if ($this->counters === [] && $this->events === []) {
            return;
        }

        $this->flushing = true;

        try {
            $period = max(1, $this->config->integer('server-pulse.database.aggregate_seconds', 60));
            $window = intdiv(Date::now()->getTimestamp(), $period) * $period;
            $rate = min(1.0, max(0.0, $this->config->float('server-pulse.application.sample_rate', 1.0)));

            // Sampling applies to counters only; every slow query, exception and failed job is kept.
            if ($rate > 0 && Lottery::odds($rate)->choose()) {
                foreach ($this->counters as $name => $value) {
                    $this->store->increment($window, $name, (int) round($value / $rate));
                }
            }

            if ($this->events !== [] && $this->config->boolean('server-pulse.database.enabled')) {
                $serverId = $this->config->string('server-pulse.server_id', 'default');

                Event::query()->insert(array_map(fn (array $event): array => ['server_id' => $serverId] + $event, $this->events));
            }
        } catch (Throwable) {
            // Never let monitoring take the application down, e.g. when Redis or the database is unavailable.
        } finally {
            $this->counters = [];
            $this->events = [];
            $this->flushing = false;
        }
    }

    private function recording(string $feature): bool
    {
        return ! $this->paused
            && $this->config->boolean('server-pulse.enabled')
            && $this->config->boolean('server-pulse.application.enabled')
            && $this->config->boolean("server-pulse.application.{$feature}", true);
    }

    private function add(string $counter, float $by = 1): void
    {
        $this->counters[$counter] = ($this->counters[$counter] ?? 0) + $by;
    }

    private function event(string $type, string $label, ?string $location, ?float $durationMs, ?string $identity = null): void
    {
        if (count($this->events) >= self::MAX_EVENTS) {
            return;
        }

        $this->events[] = [
            'type' => $type,
            'fingerprint' => hash('xxh128', $type.'|'.($identity ?? $label)),
            'label' => $label,
            'location' => $location === null ? null : Str::limit($location, 250),
            'duration_ms' => $durationMs === null ? null : round($durationMs, 2),
            'occurred_at' => Date::now(),
        ];
    }

    /**
     * @return list<string>
     */
    private function ignoredPaths(): array
    {
        /** @var list<string> $paths */
        $paths = $this->config->array('server-pulse.application.ignore_paths', []);

        $dashboard = trim($this->config->string('server-pulse.dashboard.path', 'server-pulse'), '/');

        return [...$paths, $dashboard, $dashboard.'/*'];
    }

    /**
     * The first application frame that led to a query, e.g. "app/Http/Controllers/UserController.php:42".
     */
    private function callerLocation(): ?string
    {
        // Composer's own location, so a custom "vendor-dir" is handled too.
        $vendor = dirname((string) (new ReflectionClass(ClassLoader::class))->getFileName(), 2).DIRECTORY_SEPARATOR;

        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 50) as $frame) {
            $file = $frame['file'] ?? null;

            if ($file !== null && ! str_starts_with($file, $vendor) && ! str_starts_with($file, dirname(__DIR__))) {
                return $this->relativePath($file).':'.($frame['line'] ?? 0);
            }
        }

        return null;
    }

    private function relativePath(string $file): string
    {
        $base = base_path().DIRECTORY_SEPARATOR;

        return str_starts_with($file, $base) ? substr($file, strlen($base)) : $file;
    }

    private function jobKey(Job $job): string
    {
        return $job->getJobId() ?: (string) spl_object_id($job);
    }
}
