<?php

declare(strict_types=1);

namespace ServerPulse\ServerPulse\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Config;

/**
 * Averaged metrics for one aggregation period (one minute by default).
 *
 * @property int $id
 * @property string $server_id
 * @property CarbonImmutable $collected_at
 * @property int $period_seconds
 * @property int $samples
 * @property float|null $cpu
 * @property float|null $cpu_max
 * @property float|null $memory
 * @property float|null $disk
 * @property float|null $network_rx
 * @property float|null $network_tx
 * @property float|null $load
 * @property int|null $queue
 * @property int|null $requests
 * @property int|null $request_errors
 * @property int|null $slow_requests
 * @property float|null $response_ms
 * @property int|null $queries
 * @property int|null $slow_queries
 * @property int|null $jobs_processed
 * @property int|null $jobs_failed
 * @property float|null $job_ms
 * @property int|null $exceptions
 */
class Snapshot extends Model
{
    public $timestamps = false;

    protected $table = 'server_pulse_snapshots';

    protected $guarded = ['id'];

    public function getConnectionName(): ?string
    {
        $connection = Config::get('server-pulse.database.connection');

        return is_string($connection) ? $connection : parent::getConnectionName();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'collected_at' => 'immutable_datetime',
            'period_seconds' => 'integer',
            'samples' => 'integer',
            'cpu' => 'float',
            'cpu_max' => 'float',
            'memory' => 'float',
            'disk' => 'float',
            'network_rx' => 'float',
            'network_tx' => 'float',
            'load' => 'float',
            'queue' => 'integer',
            'requests' => 'integer',
            'request_errors' => 'integer',
            'slow_requests' => 'integer',
            'response_ms' => 'float',
            'queries' => 'integer',
            'slow_queries' => 'integer',
            'jobs_processed' => 'integer',
            'jobs_failed' => 'integer',
            'job_ms' => 'float',
            'exceptions' => 'integer',
        ];
    }

    /**
     * Application metrics for the minute, for the dashboard's application charts.
     *
     * @return array{t: int, requests: int|null, errors: int|null, error_rate: float|null, response_ms: float|null, slow_requests: int|null, queries: int|null, slow_queries: int|null, jobs_processed: int|null, jobs_failed: int|null, job_ms: float|null, exceptions: int|null, queue: int|null}
     */
    public function toApplicationPoint(): array
    {
        return [
            't' => $this->collected_at->getTimestampMs(),
            'requests' => $this->requests,
            'errors' => $this->request_errors,
            'error_rate' => $this->requests ? round(($this->request_errors ?? 0) / $this->requests * 100, 2) : null,
            'response_ms' => $this->response_ms,
            'slow_requests' => $this->slow_requests,
            'queries' => $this->queries,
            'slow_queries' => $this->slow_queries,
            'jobs_processed' => $this->jobs_processed,
            'jobs_failed' => $this->jobs_failed,
            'job_ms' => $this->job_ms,
            'exceptions' => $this->exceptions,
            'queue' => $this->queue,
        ];
    }

    /**
     * The row in the same shape as the dashboard's live chart points.
     *
     * @return array{t: int, cpu: float|null, memory: float|null, disk: float|null, rx: float|null, tx: float|null, load: float|null}
     */
    public function toHistoryPoint(): array
    {
        return [
            't' => $this->collected_at->getTimestampMs(),
            'cpu' => $this->cpu,
            'memory' => $this->memory,
            'disk' => $this->disk,
            'rx' => $this->network_rx,
            'tx' => $this->network_tx,
            'load' => $this->load,
        ];
    }
}
