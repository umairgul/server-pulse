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
